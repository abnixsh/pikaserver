<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class License extends Model
{
    use HasFactory;

    public const STATUS_UNBOUND = 'UNBOUND';
    public const STATUS_ACTIVE = 'ACTIVE';
    public const STATUS_RESET_PENDING = 'RESET_PENDING';
    public const STATUS_SECURITY_LOCKED = 'SECURITY_LOCKED';
    public const STATUS_BANNED = 'BANNED';

    public const SECURITY_LOCKED_MESSAGE = "NEW DEVICE FOUND!\nYour key is banned due to suspicious device activity.\nPlease contact admin: @ImSergioMoreio";

    protected $fillable = [
        'license_key',
        'status',
        'is_used',
        'is_banned',
        'ban_reason',
        'application_id',
        'active_enrollment_id',
        'reset_count',
        'max_resets',
        'pending_reset_token_hash',
        'hwid_hash',
        'ip_address',
        'mac_address',
        'country',
        'isp',
        'expires_at',
        'banned_at',
        'last_login_at',
        'security_locked_at',
        'security_lock_reason',
        'unlocked_at',
        'unlocked_by',
    ];

    protected $casts = [
        'is_used' => 'boolean',
        'is_banned' => 'boolean',
        'reset_count' => 'integer',
        'max_resets' => 'integer',
        'expires_at' => 'datetime',
        'banned_at' => 'datetime',
        'last_login_at' => 'datetime',
        'security_locked_at' => 'datetime',
        'unlocked_at' => 'datetime',
    ];

    public function application()
    {
        return $this->belongsTo(Application::class);
    }

    public function activeEnrollment()
    {
        return $this->belongsTo(DeviceEnrollment::class, 'active_enrollment_id');
    }

    public function deviceEnrollments()
    {
        return $this->hasMany(DeviceEnrollment::class)->latest('id');
    }

    public function resetRequests()
    {
        return $this->hasMany(ResetRequest::class)->latest('id');
    }

    public function transfers()
    {
        return $this->hasMany(LicenseTransfer::class)->latest('id');
    }

    public function securityLogs()
    {
        return $this->hasMany(SecurityLog::class)->latest('id');
    }

    public function effectiveMaxResets(): int
    {
        if ($this->max_resets !== null) {
            return (int) $this->max_resets;
        }

        return (int) ($this->application?->default_max_resets ?? config('services.stark.default_max_resets', 3));
    }

    public function remainingResets(): int
    {
        return max(0, $this->effectiveMaxResets() - (int) $this->reset_count);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function effectiveStatus(): string
    {
        if ($this->status) {
            return $this->status;
        }

        if ($this->is_banned) {
            return self::STATUS_BANNED;
        }

        return $this->is_used ? self::STATUS_ACTIVE : self::STATUS_UNBOUND;
    }
}
