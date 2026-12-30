<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StarkChallengeRequest extends FormRequest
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
            'license_key' => 'nullable|string|max:191',
            'installation_uuid' => 'nullable|string|min:8|max:128',
            'ip_address' => 'nullable|string|max:45',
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
