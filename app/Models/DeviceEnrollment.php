<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DeviceEnrollment extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'ACTIVE';
    public const STATUS_REVOKED = 'REVOKED';

    protected $fillable = [
        'enrollment_id',
        'license_id',
        'application_id',
        'installation_uuid',
        'public_key',
        'public_key_fingerprint',
        'key_algorithm',
        'is_hardware_backed',
        'is_virtual_env',
        'android_id',
        'device_model',
        'android_version',
        'app_version',
        'ip_address',
        'country',
        'isp',
        'status',
        'enrolled_at',
        'last_verified_at',
        'revoked_at',
        'revoke_reason',
    ];

    protected $casts = [
        'is_hardware_backed' => 'boolean',
        'is_virtual_env' => 'boolean',
        'enrolled_at' => 'datetime',
        'last_verified_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    public function license()
    {
        return $this->belongsTo(License::class);
    }

    public function application()
    {
        return $this->belongsTo(Application::class);
    }

    /**
     * Build a safe diagnostic snapshot for transfer logs and audit history.
     */
    public function toSnapshot(): array
    {
        return [
            'enrollment_id' => $this->enrollment_id,
            'installation_uuid' => $this->installation_uuid,
            'public_key_fingerprint' => $this->public_key_fingerprint,
            'key_algorithm' => $this->key_algorithm,
            'is_hardware_backed' => $this->is_hardware_backed,
            'is_virtual_env' => $this->is_virtual_env,
            'android_id' => $this->android_id,
            'device_model' => $this->device_model,
            'android_version' => $this->android_version,
            'app_version' => $this->app_version,
            'ip_address' => $this->ip_address,
            'enrolled_at' => $this->enrolled_at?->toIso8601String(),
            'last_verified_at' => $this->last_verified_at?->toIso8601String(),
        ];
    }
}
