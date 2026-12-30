<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SecurityLog extends Model
{
    use HasFactory;

    public const SEVERITY_INFO = 'INFO';
    public const SEVERITY_WARNING = 'WARNING';
    public const SEVERITY_CRITICAL = 'CRITICAL';

    protected $fillable = [
        'application_id',
        'license_id',
        'enrollment_id',
        'event_type',
        'severity',
        'actor',
        'installation_uuid',
        'android_id',
        'device_model',
        'android_version',
        'ip_address',
        'message',
        'context',
    ];

    protected $casts = [
        'context' => 'array',
    ];

    public function license()
    {
        return $this->belongsTo(License::class);
    }

    public function application()
    {
        return $this->belongsTo(Application::class);
    }
}
