<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KcbBuniTransaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'application_id', // Added this
        'merchant_request_id',
        'checkout_request_id',
        'phone_number',
        'amount',
        'invoice_number',
        'transaction_type',
        'status',
        'result_code',
        'result_description',
        'mpesa_receipt_number',
        'transaction_date',
        'callback_data',
        'request_data',
        'response_data'
    ];

    /**
     * Did M-Pesa accept the payment? Only an explicit "0" counts: a missing code (null == 0 in PHP)
     * or a text code such as "E3008" ((int) "E3008" === 0) must never read as paid.
     */
    public static function isSuccess($code): bool
    {
        return $code !== null && $code !== '' && trim((string) $code) === '0';
    }

    protected $casts = [
        'amount' => 'decimal:2',
        'callback_data' => 'array',
        'request_data' => 'array',
        'response_data' => 'array',
        'transaction_date' => 'datetime'
    ];

    /**
     * The event application paid by an 'event_registration' transaction.
     * application_id is shared: for 'application_fee' rows use courseApplication().
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(EventApplication::class, 'application_id');
    }

    /** The online course application paid by an 'application_fee' transaction. */
    public function courseApplication(): BelongsTo
    {
        return $this->belongsTo(Application::class, 'application_id');
    }

    /** For transaction_type 'elearning_course', application_id holds the elearning_orders id. */
    public function elearningOrder(): BelongsTo
    {
        return $this->belongsTo(ElearningOrder::class, 'application_id');
    }

      public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }
}
