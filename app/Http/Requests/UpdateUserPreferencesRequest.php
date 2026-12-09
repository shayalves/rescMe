<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateUserPreferencesRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'language' => ['sometimes', 'required', 'string'],
            'theme' => ['sometimes', 'required', Rule::in(['dark', 'light', 'auto'])],
            'notification' => ['sometimes', 'required', 'boolean:strict'],
            'push_notification' => ['sometimes', 'required', 'boolean:strict'],
            'share_location_with_messages' => ['sometimes', 'required', 'boolean:strict'],
            'geolocation' => ['sometimes', 'required', 'boolean:strict'],
        ];
    }

    /**
     * Reject preference keys outside the public settings contract.
     *
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $allowedKeys = array_keys($this->rules());

                foreach (array_diff(array_keys($this->all()), $allowedKeys) as $unknownKey) {
                    $validator->errors()->add((string) $unknownKey, 'This preference is not supported.');
                }
            },
        ];
    }
}
