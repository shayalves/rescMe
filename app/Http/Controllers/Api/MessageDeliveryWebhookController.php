<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MessageDelivery;
use App\Services\MessageDeliveryService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Twilio\Security\RequestValidator;

class MessageDeliveryWebhookController extends Controller
{
    public function twilio(Request $request, string $delivery, MessageDeliveryService $deliveries): Response
    {
        $token = config('services.twilio.auth_token');
        abort_unless(is_string($token) && $token !== '', 503);

        $validator = new RequestValidator($token);
        abort_unless($validator->validate(
            (string) $request->header('X-Twilio-Signature'),
            $request->fullUrl(),
            $request->post(),
        ), 403);

        $data = $request->validate([
            'MessageSid' => ['required', 'string'],
            'MessageStatus' => ['required', 'string'],
        ]);
        $record = MessageDelivery::query()->find($delivery);
        if (! $record || ! in_array($record->channel, ['sms', 'whatsapp'], true)) {
            return response()->noContent();
        }

        $status = match ($data['MessageStatus']) {
            'delivered', 'read' => MessageDelivery::Delivered,
            'failed', 'undelivered' => MessageDelivery::Failed,
            default => null,
        };
        if ($status) {
            $from = [MessageDelivery::Processing, MessageDelivery::Accepted, MessageDelivery::Unknown];
            if ($status === MessageDelivery::Delivered) {
                $from[] = MessageDelivery::Failed;
            }
            $deliveries->transition($delivery, $from, $status, providerId: $data['MessageSid']);
        }

        return response()->noContent();
    }

    public function sendgrid(Request $request, MessageDeliveryService $deliveries): Response
    {
        $key = config('services.sendgrid.webhook_public_key');
        abort_unless(is_string($key) && $key !== '', 503);

        $signature = base64_decode((string) $request->header('X-Twilio-Email-Event-Webhook-Signature'), true);
        $timestamp = (string) $request->header('X-Twilio-Email-Event-Webhook-Timestamp');
        $publicKey = "-----BEGIN PUBLIC KEY-----\n".chunk_split($key, 64, "\n")."-----END PUBLIC KEY-----\n";
        abort_unless($signature !== false && $timestamp !== '' && openssl_verify($timestamp.$request->getContent(), $signature, $publicKey, OPENSSL_ALGO_SHA256) === 1, 403);

        abort_unless(json_validate($request->getContent()), 422);
        $events = $request->json()->all();
        abort_unless(array_is_list($events), 422);

        foreach ($events as $event) {
            abort_unless(is_array($event), 422);
            if (! array_key_exists('delivery_id', $event)) {
                continue;
            }
            abort_unless(is_string($event['delivery_id']) && $event['delivery_id'] !== '', 422);
            $status = match ($event['event'] ?? null) {
                'delivered' => MessageDelivery::Delivered,
                'bounce' => ($event['type'] ?? null) === 'bounce' ? MessageDelivery::Failed : null,
                'dropped' => MessageDelivery::Failed,
                default => null,
            };
            if ($status) {
                abort_unless(is_int($event['timestamp'] ?? null) && $event['timestamp'] >= 0, 422);
            }
            if ($status && MessageDelivery::query()->whereKey($event['delivery_id'])->where('channel', 'email')->exists()) {
                $deliveries->transition($event['delivery_id'], [
                    MessageDelivery::Processing,
                    MessageDelivery::Accepted,
                    MessageDelivery::Unknown,
                    MessageDelivery::Delivered,
                    MessageDelivery::Failed,
                ], $status, eventAt: $event['timestamp']);
            }
        }

        return response()->noContent();
    }
}
