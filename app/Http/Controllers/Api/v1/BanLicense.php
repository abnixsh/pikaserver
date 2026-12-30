<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Http\Requests\BanLicenseRequest;
use App\Models\License;
use App\Services\LicenseAuthService;
use App\Services\LicenseResetService;

class BanLicense extends Controller
{
    public function __construct(
        private readonly LicenseAuthService $authService,
        private readonly LicenseResetService $resetService
    ) {
    }

    public function banLicense(BanLicenseRequest $request)
    {
        $validated = $request->validated();

        $appResolution = $this->authService->resolveApplication(
            (string) $validated['owner_id'],
            (string) $validated['name'],
            (string) $validated['secret']
        );

        if (!$appResolution['ok']) {
            return response()->json([
                'status' => 'error',
                'code' => $appResolution['code'],
                'message' => $appResolution['message'],
            ], $appResolution['http_status']);
        }

        $license = License::where('application_id', $appResolution['application']->id)
            ->where('license_key', trim((string) $validated['license_key']))
            ->first();

        if (!$license) {
            return response()->json([
                'status' => 'error',
                'code' => 'LICENSE_NOT_FOUND',
                'message' => 'License not found',
            ], 404);
        }

        if ($license->is_banned || $license->effectiveStatus() === License::STATUS_BANNED) {
            return response()->json([
                'status' => 'error',
                'code' => 'ALREADY_BANNED',
                'message' => 'License is banned already',
                'ban_reason' => $license->ban_reason,
            ], 403);
        }

        $this->resetService->permanentlyBanLicense(
            $license->id,
            'API:' . ($request->ip() ?? 'unknown'),
            $validated['ban_reason'] ?? 'Banned via API'
        );

        return response()->json([
            'status' => 'success',
            'message' => 'License has been banned',
        ], 200);
    }
}
