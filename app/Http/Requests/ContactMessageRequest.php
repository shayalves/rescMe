<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Http;

class ContactMessageRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
            'recaptcha_token' => config('services.recaptcha.enabled')
                ? ['required', 'string']
                : ['exclude'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! config('services.recaptcha.enabled')) {
                    return;
                }

                if ($validator->errors()->has('recaptcha_token')) {
                    return;
                }

                $response = Http::asForm()->post('https://www.google.com/recaptcha/api/siteverify', [
                    'secret' => config('services.recaptcha.secret_key'),
                    'response' => $this->input('recaptcha_token'),
                    'remoteip' => $this->ip(),
                ]);

                if (! $response->json('success')) {
                    $validator->errors()->add('recaptcha_token', 'reCAPTCHA verification failed. Please try again.');
                }
            },
        ];
    }
}
