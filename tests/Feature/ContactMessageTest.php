<?php

namespace Tests\Feature;

use App\Mail\ContactMessageMail;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ContactMessageTest extends TestCase
{
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Jane',
            'email' => 'jane@example.com',
            'subject' => 'Hello',
            'message' => 'Hi team',
            'recaptcha_token' => 'token',
        ], $overrides);
    }

    public function test_sends_email_to_contact_address(): void
    {
        Mail::fake();
        config([
            'mail.contact_email' => 'team@example.com',
            'services.recaptcha.enabled' => true,
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'https://www.google.com/recaptcha/api/siteverify' => Http::response(['success' => true]),
        ]);

        $this->postJson(route('contact.store'), $this->payload())->assertOk();

        Mail::assertSent(ContactMessageMail::class, fn ($mail) => $mail->hasTo('team@example.com'));
    }

    public function test_sends_email_without_recaptcha_when_validation_is_disabled(): void
    {
        Mail::fake();
        config(['services.recaptcha.enabled' => false]);
        Http::preventStrayRequests();
        $payload = $this->payload();
        unset($payload['recaptcha_token']);

        $this->postJson(route('contact.store'), $payload)->assertOk();

        Http::assertNothingSent();
        Mail::assertSent(ContactMessageMail::class);
    }

    public function test_contact_form_email_uses_html_and_the_shared_localized_layout(): void
    {
        $mail = (new ContactMessageMail('Jane', 'jane@example.com', 'Help', 'Hello team'))->locale('es');

        $mail->assertSeeInHtml('Nuevo mensaje recibido');
        $mail->assertSeeInHtml('jane@example.com');
        $mail->assertSeeInHtml('Visita el sitio web de RescMe');
    }

    public function test_rejects_failed_recaptcha(): void
    {
        Mail::fake();
        config(['services.recaptcha.enabled' => true]);
        Http::preventStrayRequests();
        Http::fake([
            'https://www.google.com/recaptcha/api/siteverify' => Http::response(['success' => false]),
        ]);

        $this->postJson(route('contact.store'), $this->payload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('recaptcha_token');

        Mail::assertNothingSent();
    }

    public function test_validates_required_fields(): void
    {
        config(['services.recaptcha.enabled' => true]);
        Http::preventStrayRequests();

        $this->postJson(route('contact.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'subject', 'message', 'recaptcha_token']);
    }
}
