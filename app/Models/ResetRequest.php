<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ResetRequest extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'PENDING';
    public const STATUS_APPROVED = 'APPROVED';
    public const STATUS_CONSUMED = 'CONSUMED';
    public const STATUS_REJECTED = 'REJECTED';
    public const STATUS_EXPIRED = 'EXPIRED';
    public const STATUS_LOCKED = 'LOCKED';

    protected $fillable = [
        'license_id',
        'application_id',
        'old_enrollment_id',
        'consumed_enrollment_id',
        'status',
        'source',
        'requester_telegram_id',
        'requester_telegram_username',
        'requester_chat_id',
        'reason',
        'target_installation_uuid',
        'reset_token_hash',
        'reset_token_encrypted',
        'old_device_snapshot',
        'reviewed_by_user_id',
        'reviewed_by_telegram_id',
        'reviewed_by_label',
        'review_note',
        'approved_at',
        'expires_at',
        'consumed_at',
    ];

    protected $casts = [
        'old_device_snapshot' => 'array',
        'approved_at' => 'datetime',
        'expires_at' => 'datetime',
        'consumed_at' => 'datetime',
    ];

    public function license()
    {
        return $this->belongsTo(License::class);
    }

    public function application()
    {
        return $this->belongsTo(Application::class);
    }

    public function oldEnrollment()
    {
        return $this->belongsTo(DeviceEnrollment::class, 'old_enrollment_id');
    }

    public function consumedEnrollment()
    {
        return $this->belongsTo(DeviceEnrollment::class, 'consumed_enrollment_id');
    }
}
