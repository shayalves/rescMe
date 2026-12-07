<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Message;
use App\Models\MessageDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Twilio\Security\RequestValidator;

class MessageDeliveryWebhookTest extends TestCase
{
    use RefreshDatabase;

    private function delivery(string $channel, string $providerId): MessageDelivery
    {
        $message = Message::factory()->create(['status' => Message::STATUS_SENDING]);
        $contact = Contact::factory()->create(['user_id' => $message->user_id]);

        return $message->deliveries()->create([
            'contact_id' => $contact->id,
            'channel' => $channel,
            'destination' => 'recipient',
            'status' => MessageDelivery::Accepted,
            'provider_id' => $providerId,
        ]);
    }

    public function test_twilio_callback_requires_a_valid_signature_and_updates_delivery(): void
    {
        config(['services.twilio.auth_token' => 'test-token']);
        $delivery = $this->delivery('sms', 'SM123');
        $url = route('webhooks.twilio', ['delivery' => $delivery->id]);
        $data = ['MessageSid' => 'SM123', 'MessageStatus' => 'delivered'];
        $signature = (new RequestValidator('test-token'))->computeSignature($url, $data);

        $this->post($url, $data, ['X-Twilio-Signature' => 'invalid'])->assertForbidden();
        $this->assertSame(MessageDelivery::Accepted, $delivery->fresh()->status);
        $this->post($url, $data, ['X-Twilio-Signature' => $signature])->assertNoContent();
        $this->post($url, $data, ['X-Twilio-Signature' => $signature])->assertNoContent();

        $this->assertSame(MessageDelivery::Delivered, $delivery->fresh()->status);
        $this->assertSame(Message::STATUS_SENT, $delivery->message->fresh()->status);
    }

    public function test_twilio_callback_cannot_replace_a_different_provider_id(): void
    {
        config(['services.twilio.auth_token' => 'test-token']);
        $delivery = $this->delivery('sms', 'SM123');
        $url = route('webhooks.twilio', ['delivery' => $delivery->id]);
        $data = ['MessageSid' => 'SM-other', 'MessageStatus' => 'delivered'];
        $signature = (new RequestValidator('test-token'))->computeSignature($url, $data);

        $this->post($url, $data, ['X-Twilio-Signature' => $signature])->assertNoContent();

        $this->assertSame(MessageDelivery::Accepted, $delivery->fresh()->status);
    }

    public function test_signed_sendgrid_event_updates_email_delivery(): void
    {
        $private = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $key = openssl_pkey_get_details($private)['key'];
        config(['services.sendgrid.webhook_public_key' => preg_replace('/-----[^-]+-----|\s/', '', $key)]);
        $delivery = $this->delivery('email', 'mail-123');
        $body = json_encode([['delivery_id' => $delivery->id, 'event' => 'delivered', 'timestamp' => 1700000000]], JSON_THROW_ON_ERROR);
        $timestamp = '1700000000';
        openssl_sign($timestamp.$body, $signature, $private, OPENSSL_ALGO_SHA256);
        $headers = [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_TWILIO_EMAIL_EVENT_WEBHOOK_TIMESTAMP' => $timestamp,
            'HTTP_X_TWILIO_EMAIL_EVENT_WEBHOOK_SIGNATURE' => base64_encode($signature),
        ];

        $this->call('POST', '/api/webhooks/sendgrid', server: array_merge($headers, ['HTTP_X_TWILIO_EMAIL_EVENT_WEBHOOK_SIGNATURE' => base64_encode('invalid')]), content: $body)->assertForbidden();
        $this->assertSame(MessageDelivery::Accepted, $delivery->fresh()->status);
        $this->call('POST', '/api/webhooks/sendgrid', server: $headers, content: $body)->assertNoContent();

        $this->assertSame(MessageDelivery::Delivered, $delivery->fresh()->status);
        $this->assertSame(Message::STATUS_SENT, $delivery->message->fresh()->status);
    }

    public function test_sendgrid_blocked_event_is_not_a_terminal_bounce(): void
    {
        $private = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $key = openssl_pkey_get_details($private)['key'];
        config(['services.sendgrid.webhook_public_key' => preg_replace('/-----[^-]+-----|\s/', '', $key)]);
        $delivery = $this->delivery('email', 'mail-123');
        $body = json_encode([['delivery_id' => $delivery->id, 'event' => 'bounce', 'type' => 'blocked', 'timestamp' => 1700000000]], JSON_THROW_ON_ERROR);
        $timestamp = '1700000000';
        openssl_sign($timestamp.$body, $signature, $private, OPENSSL_ALGO_SHA256);

        $this->call('POST', '/api/webhooks/sendgrid', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_TWILIO_EMAIL_EVENT_WEBHOOK_TIMESTAMP' => $timestamp,
            'HTTP_X_TWILIO_EMAIL_EVENT_WEBHOOK_SIGNATURE' => base64_encode($signature),
        ], content: $body)->assertNoContent();

        $this->assertSame(MessageDelivery::Accepted, $delivery->fresh()->status);
        $this->assertSame(Message::STATUS_SENDING, $delivery->message->fresh()->status);
    }

    public function test_sendgrid_events_are_applied_in_provider_timestamp_order(): void
    {
        $private = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $key = openssl_pkey_get_details($private)['key'];
        config(['services.sendgrid.webhook_public_key' => preg_replace('/-----[^-]+-----|\s/', '', $key)]);
        $delivery = $this->delivery('email', 'mail-123');
        $body = json_encode([
            ['delivery_id' => $delivery->id, 'event' => 'delivered', 'timestamp' => 100],
            ['delivery_id' => $delivery->id, 'event' => 'dropped', 'timestamp' => 99],
        ], JSON_THROW_ON_ERROR);
        openssl_sign('1700000000'.$body, $signature, $private, OPENSSL_ALGO_SHA256);

        $this->call('POST', '/api/webhooks/sendgrid', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_TWILIO_EMAIL_EVENT_WEBHOOK_TIMESTAMP' => '1700000000',
            'HTTP_X_TWILIO_EMAIL_EVENT_WEBHOOK_SIGNATURE' => base64_encode($signature),
        ], content: $body)->assertNoContent();

        $this->assertSame(MessageDelivery::Delivered, $delivery->fresh()->status);
        $this->assertSame(Message::STATUS_SENT, $delivery->message->fresh()->status);
    }
}
