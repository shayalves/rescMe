<?php

namespace Tests\Feature;

use App\Jobs\SendMessageNotification;
use App\Models\Contact;
use App\Models\Device;
use App\Models\DeviceLocation;
use App\Models\Message;
use App\Models\MessageDelivery;
use App\Services\MessageDeliveryProvider;
use App\Services\MessageDeliveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MessageDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private function delivery(string $channel, string $destination): MessageDelivery
    {
        $message = Message::factory()->create([
            'title' => 'Emergency',
            'content' => 'Help needed',
            'status' => Message::STATUS_SENDING,
        ]);
        $contact = Contact::factory()->create(['user_id' => $message->user_id]);

        return $message->deliveries()->create([
            'contact_id' => $contact->id,
            'channel' => $channel,
            'destination' => $destination,
        ]);
    }

    public function test_worker_sends_sms_with_e164_destination_and_callback(): void
    {
        config(['services.twilio.account_sid' => 'AC123', 'services.twilio.auth_token' => 'token', 'services.twilio.sms_from' => '+15550000000']);
        Http::preventStrayRequests();
        Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM123'], 201)]);
        $delivery = $this->delivery('sms', '55|11 99999-9999');

        (new SendMessageNotification($delivery->id))->handle(new MessageDeliveryProvider, new MessageDeliveryService);
        (new SendMessageNotification($delivery->id))->handle(new MessageDeliveryProvider, new MessageDeliveryService);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request['To'] === '+5511999999999'
            && $request['Body'] === 'Help needed'
            && str_contains($request['StatusCallback'], $delivery->id));
        $this->assertSame(MessageDelivery::Accepted, $delivery->fresh()->status);
        $this->assertSame('SM123', $delivery->fresh()->provider_id);
    }

    public function test_worker_sends_whatsapp_using_approved_template(): void
    {
        config(['services.twilio.account_sid' => 'AC123', 'services.twilio.auth_token' => 'token', 'services.twilio.whatsapp_from' => '+15550000000', 'services.twilio.whatsapp_template_sid' => 'HX123']);
        Http::preventStrayRequests();
        Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM123'], 201)]);
        $delivery = $this->delivery('whatsapp', '55|11999999999');

        (new SendMessageNotification($delivery->id))->handle(new MessageDeliveryProvider, new MessageDeliveryService);

        Http::assertSent(fn (Request $request) => $request['To'] === 'whatsapp:+5511999999999'
            && $request['From'] === 'whatsapp:+15550000000'
            && $request['ContentSid'] === 'HX123'
            && json_decode($request['ContentVariables'], true) === ['1' => 'Help needed']);
        $this->assertSame(MessageDelivery::Accepted, $delivery->fresh()->status);
    }

    public function test_worker_sends_email_via_sendgrid(): void
    {
        config(['services.sendgrid.key' => 'test-key', 'services.sendgrid.from_address' => 'sender@example.com', 'services.sendgrid.from_name' => 'RescMe']);
        Http::preventStrayRequests();
        Http::fake(['api.sendgrid.com/*' => Http::response('', 202, ['X-Message-Id' => 'mail-123'])]);
        $delivery = $this->delivery('email', 'recipient@example.com');

        (new SendMessageNotification($delivery->id))->handle(new MessageDeliveryProvider, new MessageDeliveryService);

        Http::assertSent(fn (Request $request) => $request['personalizations'][0]['to'][0]['email'] === 'recipient@example.com'
            && $request['personalizations'][0]['custom_args']['delivery_id'] === $delivery->id
            && $request['content'][0]['type'] === 'text/html'
            && str_contains($request['content'][0]['value'], 'Hello,')
            && str_contains($request['content'][0]['value'], 'Help needed')
            && ! str_contains($request['content'][0]['value'], 'Last known location:'));
        $this->assertSame(MessageDelivery::Accepted, $delivery->fresh()->status);
    }

    public function test_email_includes_the_latest_location_in_the_selected_language(): void
    {
        config([
            'app.locale' => 'pt_BR',
            'services.sendgrid.key' => 'test-key',
            'services.sendgrid.from_address' => 'sender@example.com',
        ]);
        Http::preventStrayRequests();
        Http::fake(['api.sendgrid.com/*' => Http::response('', 202)]);
        $delivery = $this->delivery('email', 'recipient@example.com');
        $delivery->message->user->update(['name' => 'Carlos']);
        $delivery->contact->update(['name' => 'Mariana']);
        $device = Device::factory()->create(['user_id' => $delivery->message->user_id]);
        DeviceLocation::factory()->create([
            'device_id' => $device->id,
            'latitude' => '-23.5505200',
            'longitude' => '-46.6333080',
            'recorded_at' => '2026-12-07 18:30:00',
        ]);

        (new SendMessageNotification($delivery->id))->handle(new MessageDeliveryProvider, new MessageDeliveryService);

        Http::assertSent(fn (Request $request) => $request['subject'] === 'Mensagem de emergência de Carlos'
            && str_contains($request['content'][0]['value'], 'Olá, Mariana!')
            && str_contains($request['content'][0]['value'], 'Carlos pode estar em perigo')
            && str_contains($request['content'][0]['value'], 'Última localização conhecida:')
            && str_contains($request['content'][0]['value'], '-23.5505200, -46.6333080'));
    }

    public function test_connection_failure_is_not_retried_automatically(): void
    {
        config(['services.sendgrid.key' => 'test-key', 'services.sendgrid.from_address' => 'sender@example.com']);
        Http::preventStrayRequests();
        Http::fake(['api.sendgrid.com/*' => Http::failedConnection()]);
        $delivery = $this->delivery('email', 'recipient@example.com');

        (new SendMessageNotification($delivery->id))->handle(new MessageDeliveryProvider, new MessageDeliveryService);
        $this->artisan('messages:dispatch-pending-deliveries')->assertSuccessful();

        Http::assertSentCount(1);
        $this->assertSame(MessageDelivery::Unknown, $delivery->fresh()->status);
        $this->assertSame(Message::STATUS_SENDING, $delivery->message->fresh()->status);
    }

    public function test_invalid_destination_fails_without_contacting_provider(): void
    {
        config(['services.twilio.account_sid' => 'AC123', 'services.twilio.auth_token' => 'token', 'services.twilio.sms_from' => '+15550000000']);
        Http::fake();
        $delivery = $this->delivery('sms', '55|123');

        (new SendMessageNotification($delivery->id))->handle(new MessageDeliveryProvider, new MessageDeliveryService);

        Http::assertNothingSent();
        $this->assertSame(MessageDelivery::Failed, $delivery->fresh()->status);
        $this->assertSame(Message::STATUS_FAILED, $delivery->message->fresh()->status);
    }

    public function test_interrupted_worker_becomes_unknown(): void
    {
        $delivery = $this->delivery('email', 'recipient@example.com');
        $delivery->update(['status' => MessageDelivery::Processing, 'processing_at' => now()->subMinutes(4)]);

        $this->artisan('messages:dispatch-pending-deliveries')->assertSuccessful();

        $this->assertSame(MessageDelivery::Unknown, $delivery->fresh()->status);
    }

    public function test_rate_limit_is_retried_after_backoff(): void
    {
        $this->freezeTime();
        config(['services.sendgrid.key' => 'test-key', 'services.sendgrid.from_address' => 'sender@example.com']);
        Http::preventStrayRequests();
        Http::fake(['api.sendgrid.com/*' => Http::response('', 429)]);
        Queue::fake([SendMessageNotification::class]);
        $delivery = $this->delivery('email', 'recipient@example.com');

        (new SendMessageNotification($delivery->id))->handle(new MessageDeliveryProvider, new MessageDeliveryService);
        $this->artisan('messages:dispatch-pending-deliveries')->assertSuccessful();
        (new SendMessageNotification($delivery->id))->handle(new MessageDeliveryProvider, new MessageDeliveryService);
        Queue::assertNothingPushed();
        Http::assertSentCount(1);

        $this->travel(2)->minutes();
        $this->artisan('messages:dispatch-pending-deliveries')->assertSuccessful();

        Queue::assertPushed(SendMessageNotification::class, 1);
        $this->assertSame(MessageDelivery::Pending, $delivery->fresh()->status);
    }

    public function test_provider_server_error_is_unknown_but_client_error_is_failed(): void
    {
        config(['services.sendgrid.key' => 'test-key', 'services.sendgrid.from_address' => 'sender@example.com']);
        Http::preventStrayRequests();
        Http::fake(['api.sendgrid.com/*' => Http::sequence()->push('', 500)->push('', 400)]);
        $uncertain = $this->delivery('email', 'first@example.com');
        $rejected = $this->delivery('email', 'second@example.com');

        (new SendMessageNotification($uncertain->id))->handle(new MessageDeliveryProvider, new MessageDeliveryService);
        (new SendMessageNotification($rejected->id))->handle(new MessageDeliveryProvider, new MessageDeliveryService);

        $this->assertSame(MessageDelivery::Unknown, $uncertain->fresh()->status);
        $this->assertSame(MessageDelivery::Failed, $rejected->fresh()->status);
        $this->assertSame(Message::STATUS_FAILED, $rejected->message->fresh()->status);
    }

    public function test_message_becomes_partial_when_some_deliveries_fail(): void
    {
        $first = $this->delivery('sms', '55|11999999999');
        $second = $first->message->deliveries()->create([
            'contact_id' => $first->contact_id,
            'channel' => 'email',
            'destination' => 'recipient@example.com',
        ]);
        $service = new MessageDeliveryService;

        $service->transition($first->id, [MessageDelivery::Pending], MessageDelivery::Delivered);
        $service->transition($second->id, [MessageDelivery::Pending], MessageDelivery::Failed);

        $this->assertSame(Message::STATUS_PARTIAL, $first->message->fresh()->status);
    }

    public function test_unknown_outcome_can_be_reconciled_without_resending(): void
    {
        $delivery = $this->delivery('email', 'recipient@example.com');
        $delivery->update(['status' => MessageDelivery::Unknown]);

        $this->artisan('messages:resolve-delivery', ['delivery' => $delivery->id, 'status' => 'delivered'])->assertSuccessful();

        $this->assertSame(MessageDelivery::Delivered, $delivery->fresh()->status);
        $this->assertSame(Message::STATUS_SENT, $delivery->message->fresh()->status);
    }

    public function test_stale_dispatch_reservation_is_queued_again(): void
    {
        Queue::fake([SendMessageNotification::class]);
        $delivery = $this->delivery('email', 'recipient@example.com');
        $delivery->update(['queued_at' => now()->subMinutes(3)]);

        $this->artisan('messages:dispatch-pending-deliveries')->assertSuccessful();

        Queue::assertPushed(fn (SendMessageNotification $job) => $job->deliveryId === $delivery->id);
    }

    public function test_repeated_rate_limits_eventually_fail(): void
    {
        config(['services.sendgrid.key' => 'test-key', 'services.sendgrid.from_address' => 'sender@example.com']);
        Http::preventStrayRequests();
        Http::fake(['api.sendgrid.com/*' => Http::response('', 429)]);
        $delivery = $this->delivery('email', 'recipient@example.com');
        $delivery->update(['attempts' => 3]);

        (new SendMessageNotification($delivery->id))->handle(new MessageDeliveryProvider, new MessageDeliveryService);

        Http::assertSentCount(1);
        $this->assertSame(MessageDelivery::Failed, $delivery->fresh()->status);
        $this->assertSame(Message::STATUS_FAILED, $delivery->message->fresh()->status);
    }
}
