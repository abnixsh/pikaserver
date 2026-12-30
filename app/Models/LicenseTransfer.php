<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LicenseTransfer extends Model
{
    use HasFactory;

    public const STATUS_AWAITING_ACTIVATION = 'AWAITING_ACTIVATION';
    public const STATUS_COMPLETED = 'COMPLETED';
    public const STATUS_SECURITY_LOCKED = 'SECURITY_LOCKED';
    public const STATUS_CANCELLED = 'CANCELLED';

    protected $fillable = [
        'license_id',
        'application_id',
        'reset_request_id',
        'from_enrollment_id',
        'to_enrollment_id',
        'from_device_snapshot',
        'to_device_snapshot',
        'approved_by',
        'reset_number',
        'status',
        'approved_at',
        'completed_at',
    ];

    protected $casts = [
        'from_device_snapshot' => 'array',
        'to_device_snapshot' => 'array',
        'reset_number' => 'integer',
        'approved_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function license()
    {
        return $this->belongsTo(License::class);
    }

    public function application()
    {
        return $this->belongsTo(Application::class);
    }

    public function resetRequest()
    {
        return $this->belongsTo(ResetRequest::class);
    }
}
