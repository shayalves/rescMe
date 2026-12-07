<?php

namespace App\Http\Controllers;

use App\Http\Requests\ContactMessageRequest;
use App\Mail\ContactMessageMail;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Mail;

class ContactMessageController extends Controller
{
    public function store(ContactMessageRequest $request): JsonResponse
    {
        Mail::to(config('mail.contact_email'))->locale($this->preferredLocale($request))->send(new ContactMessageMail(
            $request->string('name')->toString(),
            $request->string('email')->toString(),
            $request->string('subject')->toString(),
            $request->string('message')->toString(),
        ));

        return response()->json(['message' => 'Your message has been sent to our team.']);
    }

    private function preferredLocale(ContactMessageRequest $request): string
    {
        $locale = $request->getPreferredLanguage(['pt-BR', 'pt', 'es', 'en']) ?? 'en';

        return str_starts_with($locale, 'pt') ? 'pt_BR' : $locale;
    }
}
