<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StarkAuthRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'owner_id' => 'required|string|max:64',
            'secret' => 'required|string|max:128',
            'name' => 'required|string|max:191',
            'license_key' => 'required|string|max:191',
            'challenge_id' => 'required|string|max:64',
            'installation_uuid' => 'required|string|min:8|max:128',
            'signature' => 'required|string|max:4096',
            'public_key' => 'nullable|string|max:4096',
            'key_algorithm' => 'nullable|string|in:ECDSA_P256,RSA_SHA256,ED25519,ecdsa_p256,rsa_sha256,ed25519',
            'enrollment_id' => 'nullable|string|max:64',
            'reset_token' => 'nullable|string|max:128',
            'timestamp' => 'nullable|string|max:32',
            'is_hardware_backed' => 'nullable|boolean',
            'is_virtual_env' => 'nullable|boolean',
            'android_id' => 'nullable|string|max:128',
            'device_model' => 'nullable|string|max:128',
            'android_version' => 'nullable|string|max:64',
            'app_version' => 'nullable|string|max:64',
            'ip_address' => 'nullable|string|max:45',
            'country' => 'nullable|string|max:100',
            'isp' => 'nullable|string|max:150',
        ];
    }

    public function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'status' => 'error',
            'code' => 'VALIDATION_ERROR',
            'message' => $validator->errors(),
        ], 422));
    }
}
