<?php

namespace App\Http\Controllers;

use App\Models\ElearningCourse;
use App\Models\ElearningOrder;
use App\Services\Elearning\ElearningPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Public online-course shop: browse, pay by M-Pesa, get access to the eLearning portal.
 */
class ElearningController extends Controller
{
    public function __construct(private ElearningPaymentService $payments) {}

    public function index()
    {
        $courses = ElearningCourse::active()->orderBy('sort_order')->orderBy('title')->get();
        return view('ktvtc.website.elearning.index', compact('courses'));
    }

    public function show(ElearningCourse $elearningCourse)
    {
        abort_unless($elearningCourse->is_active, 404);
        return view('ktvtc.website.elearning.show', ['course' => $elearningCourse]);
    }

    /** Create the order and send the M-Pesa prompt. */
    public function order(Request $request, ElearningCourse $elearningCourse): JsonResponse
    {
        abort_unless($elearningCourse->is_active, 404);

        $data = $request->validate([
            'first_name' => 'required|string|max:60',
            'last_name' => 'required|string|max:60',
            'email' => 'required|email:rfc|max:120',
            'phone' => ['required', 'string', 'max:20', 'regex:/^[0-9+\s-]{9,20}$/'],
        ]);
        $email = Str::lower(trim($data['email']));

        // Already has access to this course: don't take their money twice
        $hasAccess = ElearningOrder::where('elearning_course_id', $elearningCourse->id)->where('email', $email)
            ->whereIn('status', [ElearningOrder::STATUS_PAID, ElearningOrder::STATUS_CONFIRMED, ElearningOrder::STATUS_ACTIVE])
            ->where(fn ($q) => $q->whereNull('access_until')->orWhere('access_until', '>', now()))
            ->latest('id')->first();
        if ($hasAccess) {
            return response()->json([
                'success' => false,
                'message' => 'You have already paid for this course with this email (order ' . $hasAccess->reference . '). '
                    . 'Log in at ' . config('elearning.moodle_url') . ', or use "Lost password?" there.',
            ]);
        }

        // Re-use their unpaid order from the last hour instead of piling up new ones
        $order = ElearningOrder::where('elearning_course_id', $elearningCourse->id)->where('email', $email)
            ->whereIn('status', [ElearningOrder::STATUS_PENDING, ElearningOrder::STATUS_FAILED])
            ->where('created_at', '>=', now()->subHour())->latest('id')->first();

        $details = [
            'first_name' => trim($data['first_name']),
            'last_name' => trim($data['last_name']),
            'email' => $email,
            'phone' => trim($data['phone']),
            'amount' => $elearningCourse->price, // always the current price, never from the browser
        ];
        if ($order) {
            $order->update($details + ['status' => ElearningOrder::STATUS_PENDING]);
        } else {
            $order = ElearningOrder::create($details + [
                'reference' => ElearningOrder::newReference(),
                'elearning_course_id' => $elearningCourse->id,
                'status' => ElearningOrder::STATUS_PENDING,
            ]);
        }

        return $this->sendPrompt($order, $order->phone);
    }

    /** Try the payment again (e.g. cancelled prompt, other phone). */
    public function pay(Request $request, string $reference): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:20', 'regex:/^[0-9+\s-]{9,20}$/']]);
        $order = ElearningOrder::where('reference', $reference)->firstOrFail();
        if ($order->isPaid()) {
            return response()->json(['success' => true, 'reference' => $order->reference, 'message' => 'Already paid.']);
        }
        $order->update(['status' => ElearningOrder::STATUS_PENDING]);
        return $this->sendPrompt($order, $data['phone']);
    }

    private function sendPrompt(ElearningOrder $order, string $phone): JsonResponse
    {
        $result = $this->payments->initiate($order, $phone);
        if (isset($result['error'])) {
            return response()->json(['success' => false, 'reference' => $order->reference, 'message' => $result['error']]);
        }
        return response()->json([
            'success' => true,
            'reference' => $order->reference,
            'message' => $result['message'],
            'order_url' => route('elearning.order.show', $order->reference),
        ]);
    }

    /** Polled by the page while waiting. */
    public function status(Request $request): JsonResponse
    {
        $request->validate(['reference' => 'required|string|max:20']);
        $order = ElearningOrder::where('reference', $request->input('reference'))->first();
        if (!$order) {
            return response()->json(['success' => false, 'message' => 'Order not found.'], 404);
        }
        return response()->json($this->payments->statusFor($order));
    }

    public function showOrder(string $reference)
    {
        $order = ElearningOrder::with(['elearningCourse' => fn ($q) => $q->withTrashed()])->where('reference', $reference)->firstOrFail();
        return view('ktvtc.website.elearning.order', [
            'order' => $order,
            'course' => $order->elearningCourse,
            'status' => $this->payments->statusFor($order),
        ]);
    }

    /** KCB STK callback (public: KCB's server cannot log in). Never gives access by itself. */
    public function callback(Request $request): JsonResponse
    {
        Log::info('eLearning payment callback received', $request->all());
        try {
            $ok = $this->payments->handleCallback($request->all());
            return response()->json($ok ? ['ResultCode' => 0, 'ResultDesc' => 'Success'] : ['ResultCode' => 1, 'ResultDesc' => 'Not processed']);
        } catch (\Throwable $e) {
            Log::error('eLearning payment callback error: ' . $e->getMessage());
            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Server error']);
        }
    }
}
