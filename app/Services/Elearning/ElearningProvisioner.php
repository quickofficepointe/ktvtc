<?php

namespace App\Services\Elearning;

use App\Models\ElearningOrder;
use App\Services\SmsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Gives a confirmed order its portal access: finds or creates the learner's Moodle account,
 * enrols them in the course and sends the login details by SMS and email.
 *
 * Safe to run again at any time (retries, admin "Retry access"): each step is recorded on the
 * order as it completes, so a retry continues where the last attempt stopped and never creates
 * a second account or sends a second password.
 */
class ElearningProvisioner
{
    public function __construct(private MoodleClient $moodle, private SmsService $sms) {}

    /** @return bool true when the order is active (now or already) */
    public function provision(ElearningOrder $order): bool
    {
        $lock = Cache::lock('elearning-provision-' . $order->id, 120);
        if (!$lock->get()) {
            return false; // another attempt is running right now
        }

        try {
            $order->refresh();
            if ($order->status === ElearningOrder::STATUS_ACTIVE) {
                return true;
            }
            if ($order->status !== ElearningOrder::STATUS_CONFIRMED) {
                return false; // access only after the bank (or an admin) confirmed the payment
            }

            $order->increment('provision_attempts');
            $course = $order->elearningCourse()->withTrashed()->firstOrFail();

            // 1. Account (once).
            if (!$order->moodle_user_id) {
                $this->attachAccount($order);
            }

            // 2. Enrolment (repeatable).
            $until = $course->access_days ? now()->addDays($course->access_days) : null;
            $this->moodle->enrol($order->moodle_user_id, $course->moodle_course_id, $until?->timestamp ?? 0);

            $order->update([
                'status' => ElearningOrder::STATUS_ACTIVE,
                'activated_at' => now(),
                'access_until' => $until,
                'provision_error' => null,
            ]);

            // 3. Login details (once).
            $this->sendLoginDetails($order);

            Log::info('eLearning order activated', ['order' => $order->reference, 'moodle_user_id' => $order->moodle_user_id]);
            return true;
        } catch (\Throwable $e) {
            $order->update(['provision_error' => Str::limit($e->getMessage(), 1000)]);
            Log::error('eLearning access could not be set up', ['order' => $order->reference, 'error' => $e->getMessage()]);
            // First failure, then every 6th retry: tell staff (the money is safe; only access is waiting)
            if ($order->provision_attempts === 1 || $order->provision_attempts % 6 === 0) {
                $this->alertStaff($order, 'ONLINE COURSE ACCESS PENDING', 'Paid, but portal access failed: ' . Str::limit($e->getMessage(), 80)
                    . PHP_EOL . 'Retrying automatically. Admin > Online courses > Orders.');
            }
            return false;
        } finally {
            $lock->release();
        }
    }

    /** Use the learner's existing portal account (same email), or create one. */
    private function attachAccount(ElearningOrder $order): void
    {
        $email = Str::lower(trim($order->email));

        if ($existing = $this->moodle->userByEmail($email)) {
            $order->update([
                'moodle_user_id' => (int) $existing['id'],
                'moodle_username' => $existing['username'],
                'moodle_account_created' => false,
            ]);
            return;
        }

        $username = $this->freeUsername($email);
        $password = $this->newPassword();
        $userId = $this->moodle->createUser($username, $password, $order->first_name, $order->last_name, $email, $order->phone);

        // Saved straight away so a retry never creates a second account or loses the password
        $order->update([
            'moodle_user_id' => $userId,
            'moodle_username' => $username,
            'moodle_account_created' => true,
            'initial_password_encrypted' => $password,
        ]);
    }

    /** The email as username (Moodle's allowed characters), with a number added if taken. */
    private function freeUsername(string $email): string
    {
        $base = preg_replace('/[^a-z0-9_\-@.]/', '', Str::lower($email)) ?: 'learner';
        $candidate = $base;
        for ($n = 2; $this->moodle->usernameExists($candidate); $n++) {
            if ($n > 20) {
                throw new MoodleException("No free username found for {$email}.");
            }
            $candidate = $base . $n;
        }
        return $candidate;
    }

    /**
     * Meets Moodle's default password policy (8+ chars, upper, lower, digit, symbol) and avoids
     * look-alike characters so it can be typed from an SMS. Changed at first login.
     */
    private function newPassword(): string
    {
        $pick = fn (string $chars, int $n) => implode('', array_map(fn () => $chars[random_int(0, strlen($chars) - 1)], range(1, $n)));
        return $pick('ABCDEFGHJKMNPQRSTUVWXYZ', 2) . $pick('abcdefghjkmnpqrstuvwxyz', 3) . $pick('23456789', 3) . $pick('!@#*', 1);
    }

    public function sendLoginDetails(ElearningOrder $order, bool $force = false): void
    {
        if ($order->login_sent_at && !$force) {
            return;
        }

        $course = $order->elearningCourse()->withTrashed()->first();
        $portal = config('elearning.moodle_url');
        $password = $order->initial_password_encrypted;
        $until = $order->access_until ? ' Access until ' . $order->access_until->format('d/m/Y') . '.' : '';

        if ($password) {
            $sms = "Kenswed eLearning: payment received for {$course->title}.{$until}" . PHP_EOL
                . "Log in: {$portal}" . PHP_EOL
                . "Username: {$order->moodle_username}" . PHP_EOL
                . "Password: {$password}" . PHP_EOL
                . "You will be asked to set your own password. Ref {$order->reference}";
        } else {
            $sms = "Kenswed eLearning: payment received for {$course->title}.{$until}" . PHP_EOL
                . "The course is now on your eLearning account. Log in: {$portal}" . PHP_EOL
                . "Username: {$order->moodle_username}" . PHP_EOL
                . "Forgot your password? Use 'Lost password?' on the login page. Ref {$order->reference}";
        }

        $smsOk = (bool) rescue(fn () => $this->sms->sendSingleSms($order->phone, $sms)['success'] ?? false, false, false);
        $mailOk = (bool) rescue(function () use ($order, $sms, $course) {
            Mail::raw($sms . PHP_EOL . PHP_EOL . 'Kenswed Technical & Vocational Training College' . PHP_EOL . 'www.ktvtc.ac.ke', function ($m) use ($order, $course) {
                $m->to($order->email, $order->full_name)->subject('Your Kenswed eLearning access: ' . $course->title);
            });
            return true;
        }, false, false);

        if ($smsOk || $mailOk) {
            // The password is no longer needed once it reached the learner
            $order->update(['login_sent_at' => now(), 'initial_password_encrypted' => null]);
        } else {
            $this->alertStaff($order, 'ONLINE COURSE LOGIN NOT DELIVERED', 'Access is active but the SMS and email both failed. Use "Resend login" in Admin > Online courses > Orders.');
        }
    }

    public function alertStaff(ElearningOrder $order, string $title, string $detail): void
    {
        rescue(function () use ($order, $title, $detail) {
            $course = $order->elearningCourse()->withTrashed()->first();
            $this->sms->alert('elearning', implode(PHP_EOL, [
                $title,
                'Order: ' . $order->reference,
                'Course: ' . ($course->title ?? '-'),
                'Learner: ' . $order->full_name . ' (' . $order->phone . ')',
                'Amount: KES ' . number_format((float) $order->amount, 2) . ($order->mpesa_receipt_number ? ' · ' . $order->mpesa_receipt_number : ''),
                $detail,
            ]));
        }, null, false);
    }
}
