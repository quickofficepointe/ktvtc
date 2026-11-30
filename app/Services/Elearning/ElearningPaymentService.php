<?php

namespace App\Services\Elearning;

use App\Models\ElearningOrder;
use App\Models\KcbBuniTransaction;
use App\Models\KcbIpn;
use App\Services\KcbService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * M-Pesa (KCB Buni STK) payment for online courses.
 *
 *   prompt sent      -> order pending
 *   STK callback OK  -> order paid       (shown to the buyer at once; NOT yet trusted for access,
 *                                          because the callback URL is public and could be forged)
 *   bank IPN linked  -> order confirmed  -> portal access set up (ElearningProvisioner)
 *
 * The IPN is checked by KcbIpnRouter (source IP / signature) and matched to the prompt by
 * invoice number. If it never comes, staff are alerted and can confirm the order by hand.
 */
class ElearningPaymentService
{
    public const TYPE = 'elearning_course';

    public function __construct(private KcbService $kcb, private ElearningProvisioner $provisioner) {}

    /** @return array{success?:bool, error?:string, checkout_request_id?:string, message?:string} */
    public function initiate(ElearningOrder $order, string $phone): array
    {
        if ($order->isPaid()) {
            return ['error' => 'This order is already paid.'];
        }

        // A prompt sent moments ago may still be on the phone: don't send a second one
        $recent = KcbBuniTransaction::where('application_id', $order->id)->where('transaction_type', self::TYPE)
            ->where('status', 'initiated')->where('created_at', '>=', now()->subSeconds(90))->latest('id')->first();
        if ($recent) {
            return ['success' => true, 'checkout_request_id' => $recent->checkout_request_id,
                'message' => 'A payment request was just sent to ' . $recent->phone_number . '. Please check your phone.'];
        }

        $formatted = $this->kcb->validatePhoneNumber($phone);
        if (!$formatted) {
            return ['error' => 'Invalid phone number. Use the format 0712 345 678.'];
        }

        try {
            $invoice = $this->newInvoiceNumber($order);
            $stk = $this->kcb->initiateStkPush($formatted, (float) $order->amount, $invoice,
                route('elearning.payment.callback'), 'Online course ' . $order->reference);

            if (isset($stk['error'])) {
                Log::warning('eLearning STK push failed', ['order' => $order->reference, 'error' => $stk['error']]);
                return ['error' => $stk['error']];
            }

            KcbBuniTransaction::create([
                'application_id' => $order->id, // = elearning_orders.id for this transaction type
                'merchant_request_id' => $stk['MerchantRequestID'] ?? null,
                'checkout_request_id' => $stk['CheckoutRequestID'] ?? null,
                'phone_number' => $formatted,
                'amount' => $order->amount,
                'invoice_number' => $invoice,
                'transaction_type' => self::TYPE,
                'status' => 'initiated',
                'request_data' => [
                    'order_reference' => $order->reference,
                    'course_id' => $order->elearning_course_id,
                    'name' => $order->full_name,
                    'email' => $order->email,
                ],
            ]);

            return ['success' => true, 'checkout_request_id' => $stk['CheckoutRequestID'] ?? null,
                'message' => 'Payment request sent. Check your phone and enter your M-Pesa PIN.'];
        } catch (\Throwable $e) {
            Log::error('eLearning payment initiation exception', ['order' => $order->reference, 'error' => $e->getMessage()]);
            return ['error' => 'Payment service temporarily unavailable. Please try again.'];
        }
    }

    /** Never repeated, so the bank's IPN finds exactly the prompt it paid. Same till as applications. */
    private function newInvoiceNumber(ElearningOrder $order): string
    {
        do {
            $invoice = '7664166-ELC-' . $order->id . '-' . time() . random_int(10, 99);
        } while (KcbBuniTransaction::where('invoice_number', $invoice)->exists());
        return $invoice;
    }

    /** STK callback from KCB. Returns false only for malformed or unknown callbacks. */
    public function handleCallback(array $data): bool
    {
        $stk = $data['Body']['stkCallback'] ?? null;
        $checkoutId = $stk['CheckoutRequestID'] ?? null;
        $resultCode = $stk['ResultCode'] ?? null;
        if (!$checkoutId || $resultCode === null) {
            Log::warning('eLearning callback missing fields', ['data' => $data]);
            return false;
        }

        $tx = KcbBuniTransaction::where('checkout_request_id', $checkoutId)->where('transaction_type', self::TYPE)->first();
        if (!$tx) {
            Log::warning('eLearning callback for unknown prompt', ['checkout_request_id' => $checkoutId]);
            return false;
        }
        if ($tx->status === 'completed') {
            return true; // repeated callback, or the bank's IPN came first
        }

        if (KcbBuniTransaction::isSuccess($resultCode)) {
            $meta = [];
            foreach ($stk['CallbackMetadata']['Item'] ?? [] as $item) {
                if (isset($item['Name'], $item['Value'])) {
                    $meta[$item['Name']] = $item['Value'];
                }
            }
            $this->markPaid($tx, isset($meta['MpesaReceiptNumber']) ? (string) $meta['MpesaReceiptNumber'] : null, now(),
                ['result_code' => $resultCode, 'result_description' => $stk['ResultDesc'] ?? '', 'callback_data' => $data]);
            return true;
        }

        DB::transaction(function () use ($tx, $resultCode, $stk, $data) {
            $tx->update(['status' => 'failed', 'result_code' => $resultCode,
                'result_description' => $stk['ResultDesc'] ?? '', 'callback_data' => $data]);
            ElearningOrder::whereKey($tx->application_id)->where('status', ElearningOrder::STATUS_PENDING)
                ->update(['status' => ElearningOrder::STATUS_FAILED]);
        });
        return true;
    }

    /** Record that M-Pesa reports the prompt as paid (once). Does not give access by itself. */
    public function markPaid(KcbBuniTransaction $tx, ?string $receipt, $paidAt = null, array $extra = []): void
    {
        DB::transaction(function () use ($tx, $receipt, $paidAt, $extra) {
            $locked = KcbBuniTransaction::whereKey($tx->id)->lockForUpdate()->first();
            if ($locked && $locked->status !== 'completed') {
                $locked->update($extra + ['status' => 'completed',
                    'mpesa_receipt_number' => $receipt ?: $locked->mpesa_receipt_number, 'transaction_date' => $paidAt ?: now()]);
            }

            $order = ElearningOrder::whereKey($tx->application_id)->lockForUpdate()->first();
            if ($order && in_array($order->status, [ElearningOrder::STATUS_PENDING, ElearningOrder::STATUS_FAILED], true)) {
                $order->update(['status' => ElearningOrder::STATUS_PAID, 'kcb_buni_transaction_id' => $tx->id,
                    'mpesa_receipt_number' => $receipt ?: $order->mpesa_receipt_number, 'paid_at' => $paidAt ?: now()]);
            }
        });
    }

    /**
     * Called by KcbIpnRouter when a bank IPN is linked to one of our prompts: the trusted
     * confirmation. Runs inside the router's DB transaction; access is set up after commit.
     */
    public function confirmFromIpn(KcbBuniTransaction $tx, KcbIpn $ipn): void
    {
        $order = ElearningOrder::find($tx->application_id);
        if (!$order) {
            return;
        }
        if ((float) $ipn->transaction_amount + 0.009 < (float) $order->amount) {
            Log::warning('eLearning IPN amount lower than price', ['order' => $order->reference, 'paid' => $ipn->transaction_amount]);
            $this->provisioner->alertStaff($order, 'ONLINE COURSE UNDERPAID',
                'Bank received KES ' . number_format((float) $ipn->transaction_amount, 2) . ' (' . $ipn->transaction_id . '). Not enrolled; check and confirm by hand.');
            return;
        }

        $this->markPaid($tx, $ipn->transaction_id, $ipn->transaction_date);
        // Portal calls happen after KCB has its reply, so a slow portal never delays the IPN
        $this->confirm($order, 'ipn', null, deferProvisioning: true);
    }

    /**
     * Payment is trusted: set up portal access (after the surrounding transaction commits).
     * $by = 'ipn' or the admin's name. An admin may also confirm a pending/failed order when
     * the money is on the bank statement but neither the callback nor the IPN arrived.
     */
    public function confirm(ElearningOrder $order, string $by, ?string $receipt = null, bool $deferProvisioning = false): bool
    {
        $confirmed = DB::transaction(function () use ($order, $by, $receipt) {
            $locked = ElearningOrder::whereKey($order->id)->lockForUpdate()->first();
            if (!$locked || in_array($locked->status, [ElearningOrder::STATUS_CONFIRMED, ElearningOrder::STATUS_ACTIVE], true)) {
                return false;
            }
            $locked->update([
                'status' => ElearningOrder::STATUS_CONFIRMED,
                'confirmed_by' => $by,
                'confirmed_at' => now(),
                'mpesa_receipt_number' => $receipt ?: $locked->mpesa_receipt_number,
                'paid_at' => $locked->paid_at ?: now(),
            ]);
            return true;
        });

        if ($confirmed) {
            // If this fails or is cut short, `elearning:process` retries confirmed orders
            $provision = fn () => $this->provisioner->provision($order->fresh());
            DB::afterCommit($deferProvisioning ? fn () => app()->terminating($provision) : $provision);
        }
        return $confirmed;
    }

    /** What the buyer's page shows while waiting. No personal data. */
    public function statusFor(ElearningOrder $order): array
    {
        $failed = $order->status === ElearningOrder::STATUS_FAILED
            ? KcbBuniTransaction::where('application_id', $order->id)->where('transaction_type', self::TYPE)
                ->latest('id')->value('result_description')
            : null;

        return [
            'success' => true,
            'reference' => $order->reference,
            'status' => $order->status,
            'label' => $order->statusLabel(),
            'paid' => $order->isPaid(),
            'active' => $order->status === ElearningOrder::STATUS_ACTIVE,
            'receipt' => $order->isPaid() ? $order->mpesa_receipt_number : null,
            'message' => $failed ? 'Payment was not completed: ' . $failed : null,
        ];
    }
}
