<?php

namespace App\Http\Requests;

use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class StoreCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // No authentication required per the brief.
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'service_required' => ['required', 'string', 'max:255'],
            // Optional - defaults to "now" in the controller if omitted, so
            // the scenario in the brief can still be seeded with exact
            // historical timestamps.
            'arrival_at' => ['nullable', 'date'],
            'original_priority' => ['required', Rule::in(Customer::PRIORITIES)],
        ];
    }

    protected function failedValidation(ValidatorContract $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Validation failed.',
            'errors' => $validator->errors(),
        ], 422));
    }
}
