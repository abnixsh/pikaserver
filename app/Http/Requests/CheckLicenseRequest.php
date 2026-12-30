<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

class CheckLicenseRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'owner_id' => 'required|string|max:64',
            'secret' => 'required|string|max:128',
            'name' => 'required|string|max:191',
            'license_key' => 'required|string|max:191',
            'hwid' => 'required_without:installation_uuid|nullable|string|min:4|max:191',
            'installation_uuid' => 'required_without:hwid|nullable|string|min:4|max:128',
            'reset_token' => 'nullable|string|max:128',
            'ip_address' => 'nullable|string|max:45',
            'mac_address' => 'nullable|string|max:64',
            'country' => 'nullable|string|max:100',
            'isp' => 'nullable|string|max:150',
            'device_model' => 'nullable|string|max:128',
            'android_version' => 'nullable|string|max:64',
            'android_id' => 'nullable|string|max:128',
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
