<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StarkAuthRequest;
use App\Http\Requests\StarkChallengeRequest;
use App\Models\License;
use App\Services\LicenseAuthService;
use App\Services\LicenseResetService;
use Illuminate\Http\Request;
use RuntimeException;

class StarkLicenseController extends Controller
{
    public function __construct(
        private readonly LicenseAuthService $authService,
        private readonly LicenseResetService $resetService
    ) {
    }

    public function challenge(StarkChallengeRequest $request)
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

        $payload = $this->authService->issueChallenge(
            $appResolution['application'],
            $validated,
            $request->ip()
        );

        return response()->json($payload, 200);
    }

    public function activate(StarkAuthRequest $request)
    {
        return $this->handleSignedAuth($request, 'activate');
    }

    public function verify(StarkAuthRequest $request)
    {
        return $this->handleSignedAuth($request, 'verify');
    }

    public function auth(StarkAuthRequest $request)
    {
        return $this->handleSignedAuth($request, 'auth');
    }

    public function status(Request $request)
    {
        $validated = $request->validate([
            'owner_id' => 'required|string|max:64',
            'secret' => 'required|string|max:128',
            'name' => 'required|string|max:191',
            'license_key' => 'required|string|max:191',
            'installation_uuid' => 'nullable|string|max:128',
        ]);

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

        $result = $this->authService->getReadOnlyStatus(
            $appResolution['application'],
            (string) $validated['license_key'],
            $validated['installation_uuid'] ?? null
        );

        return response()->json($result['body'], $result['http_status']);
    }

    public function requestReset(Request $request)
    {
        $validated = $request->validate([
            'owner_id' => 'required|string|max:64',
            'secret' => 'required|string|max:128',
            'name' => 'required|string|max:191',
            'license_key' => 'required|string|max:191',
            'reason' => 'nullable|string|max:500',
            'target_installation_uuid' => 'nullable|string|min:8|max:128',
        ]);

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

        try {
            $resetRequest = $this->resetService->createResetRequest($license, [
                'source' => 'API',
                'reason' => $validated['reason'] ?? 'Requested from client application',
                'target_installation_uuid' => $validated['target_installation_uuid'] ?? null,
                'ip_address' => $request->ip(),
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Reset request submitted and pending administrator approval.',
                'reset_request_id' => $resetRequest->id,
            ], 200);
        } catch (RuntimeException $e) {
            return response()->json([
                'status' => 'error',
                'code' => 'RESET_REQUEST_DENIED',
                'message' => $e->getMessage(),
            ], 403);
        }
    }

    private function handleSignedAuth(StarkAuthRequest $request, string $mode)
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

        $result = $this->authService->authenticateDevice(
            $appResolution['application'],
            $validated,
            $request->ip(),
            $mode
        );

        return response()->json($result['body'], $result['http_status']);
    }
}
