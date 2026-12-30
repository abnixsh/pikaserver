<?php

namespace App\Services;

use App\Models\SecurityLog;

class SecurityLoggerService
{
    public function log(
        string $eventType,
        string $message,
        array $attributes = [],
        string $severity = SecurityLog::SEVERITY_INFO
    ): SecurityLog {
        return SecurityLog::create([
            'application_id' => $attributes['application_id'] ?? null,
            'license_id' => $attributes['license_id'] ?? null,
            'enrollment_id' => $attributes['enrollment_id'] ?? null,
            'event_type' => $eventType,
            'severity' => $severity,
            'actor' => $attributes['actor'] ?? null,
            'installation_uuid' => $attributes['installation_uuid'] ?? null,
            'android_id' => $attributes['android_id'] ?? null,
            'device_model' => $attributes['device_model'] ?? null,
            'android_version' => $attributes['android_version'] ?? null,
            'ip_address' => $attributes['ip_address'] ?? null,
            'message' => $message,
            'context' => $attributes['context'] ?? null,
        ]);
    }
}
