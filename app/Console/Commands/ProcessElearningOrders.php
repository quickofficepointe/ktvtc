<?php

namespace App\Console\Commands;

use App\Models\ElearningOrder;
use App\Services\Elearning\ElearningProvisioner;
use Illuminate\Console\Command;

/**
 * Housekeeping for online course orders (scheduled every 5 minutes):
 *  - retries portal access for confirmed orders the portal could not take yet
 *  - alerts staff when M-Pesa said "paid" but the bank has not confirmed it in time
 */
class ProcessElearningOrders extends Command
{
    protected $signature = 'elearning:process';

    protected $description = 'Retry online-course portal access and flag payments the bank has not confirmed';

    public function handle(ElearningProvisioner $provisioner): int
    {
        // Retry with back-off: wait longer between attempts as they add up (max ~1 day of retries)
        $retried = 0;
        ElearningOrder::where('status', ElearningOrder::STATUS_CONFIRMED)
            ->where('provision_attempts', '<', 40)
            ->orderBy('id')
            ->get()
            ->filter(fn (ElearningOrder $o) => $o->updated_at->lte(now()->subMinutes(min(60, 2 * max(1, $o->provision_attempts)))))
            ->each(function (ElearningOrder $order) use ($provisioner, &$retried) {
                $retried++;
                $provisioner->provision($order);
            });

        // Active but the login SMS/email never went out (e.g. SMS gateway down): try again
        ElearningOrder::where('status', ElearningOrder::STATUS_ACTIVE)->whereNull('login_sent_at')
            ->where('updated_at', '<=', now()->subMinutes(5))->get()
            ->each(fn (ElearningOrder $order) => $provisioner->sendLoginDetails($order));

        $minutes = (int) config('elearning.unconfirmed_alert_minutes', 10);
        $alerted = 0;
        ElearningOrder::where('status', ElearningOrder::STATUS_PAID)
            ->whereNull('unconfirmed_alert_sent_at')
            ->where('paid_at', '<=', now()->subMinutes($minutes))
            ->get()
            ->each(function (ElearningOrder $order) use ($provisioner, $minutes, &$alerted) {
                $alerted++;
                $provisioner->alertStaff($order, 'ONLINE COURSE PAYMENT NOT CONFIRMED',
                    "M-Pesa reported it paid over {$minutes} min ago, but no bank confirmation yet. Check the statement, then Admin > Online courses > Orders > Confirm.");
                $order->update(['unconfirmed_alert_sent_at' => now()]);
            });

        $this->info("Access retried: {$retried}. Unconfirmed payments flagged: {$alerted}.");
        return self::SUCCESS;
    }
}
