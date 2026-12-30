<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CheckLicenseRequest;
use App\Services\LicenseAuthService;

class CheckLicense extends Controller
{
    public function __construct(
        private readonly LicenseAuthService $authService
    ) {
    }

    public function checkLicense(CheckLicenseRequest $request)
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

        $result = $this->authService->checkLegacyLicense(
            $appResolution['application'],
            $validated,
            $request->ip()
        );

        return response()->json($result['body'], $result['http_status']);
    }
}
