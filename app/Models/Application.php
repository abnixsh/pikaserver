<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Application extends Model
{
    use HasFactory;

    protected $fillable = [ 
        'name',
        'secret',
        'is_active',
        'user_id',
        'license_count',
        'default_max_resets',
        'reset_token_ttl_hours',
        'lock_on_device_mismatch',
        'offline_grace_hours',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'lock_on_device_mismatch' => 'boolean',
        'default_max_resets' => 'integer',
        'reset_token_ttl_hours' => 'integer',
        'offline_grace_hours' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function licenses()
    {
        return $this->hasMany(License::class);
    }

    public function deviceEnrollments()
    {
        return $this->hasMany(DeviceEnrollment::class);
    }

    public function resetRequests()
    {
        return $this->hasMany(ResetRequest::class);
    }

    public function transfers()
    {
        return $this->hasMany(LicenseTransfer::class);
    }

    public function securityLogs()
    {
        return $this->hasMany(SecurityLog::class);
    }
}
