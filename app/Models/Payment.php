<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use HasFactory, HasUuids;

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_DECLINED = 'declined';
    public const STATUS_FAILED = 'failed';
    public const STATUS_REFUNDED = 'refunded';

    public const ALLOWED_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
        self::STATUS_DECLINED,
        self::STATUS_FAILED,
        self::STATUS_REFUNDED,
    ];

    protected $fillable = [
        'gateway_id',
        'reference',
        'amount',
        'currency',
        'method',
        'status',
        'description',
        'customer_name',
        'customer_email',
        'pix_code',
        'environment',
        'simulated',
        'metadata',
        'gateway_response',
        'error_code',
        'error_message',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'simulated' => 'boolean',
            'metadata' => 'array',
            'gateway_response' => 'array',
            'paid_at' => 'datetime',
        ];
    }
}
