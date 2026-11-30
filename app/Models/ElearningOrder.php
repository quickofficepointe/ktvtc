<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * One purchase of an online course. See the migration for the status flow.
 */
class ElearningOrder extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_PAID = 'paid';           // M-Pesa says paid; waiting for the bank to confirm
    public const STATUS_CONFIRMED = 'confirmed'; // bank confirmed; portal access being set up
    public const STATUS_ACTIVE = 'active';       // enrolled, login details sent
    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'reference', 'elearning_course_id', 'first_name', 'last_name', 'email', 'phone', 'amount', 'status',
        'kcb_buni_transaction_id', 'mpesa_receipt_number', 'paid_at', 'confirmed_by', 'confirmed_at',
        'moodle_user_id', 'moodle_username', 'moodle_account_created', 'initial_password_encrypted', 'login_sent_at',
        'access_until', 'activated_at',
        'provision_attempts', 'provision_error', 'unconfirmed_alert_sent_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'paid_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'access_until' => 'datetime',
        'activated_at' => 'datetime',
        'unconfirmed_alert_sent_at' => 'datetime',
        'login_sent_at' => 'datetime',
        'initial_password_encrypted' => 'encrypted',
        'moodle_account_created' => 'boolean',
        'moodle_user_id' => 'integer',
        'provision_attempts' => 'integer',
    ];

    protected $hidden = ['initial_password_encrypted'];

    public static function newReference(): string
    {
        do {
            $ref = 'EL-' . now()->format('ym') . '-' . Str::upper(Str::random(5));
        } while (static::where('reference', $ref)->exists());
        return $ref;
    }

    public function elearningCourse(): BelongsTo
    {
        return $this->belongsTo(ElearningCourse::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(KcbBuniTransaction::class, 'kcb_buni_transaction_id');
    }

    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function isPaid(): bool
    {
        return in_array($this->status, [self::STATUS_PAID, self::STATUS_CONFIRMED, self::STATUS_ACTIVE], true);
    }

    /** Short status text for the buyer and for staff. */
    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'Waiting for payment',
            self::STATUS_PAID => 'Paid, confirming with the bank',
            self::STATUS_CONFIRMED => 'Paid, setting up portal access',
            self::STATUS_ACTIVE => 'Active',
            self::STATUS_FAILED => 'Payment failed',
            default => ucfirst($this->status),
        };
    }
}
