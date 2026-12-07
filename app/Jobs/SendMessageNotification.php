<?php

namespace App\Jobs;

use App\Models\MessageDelivery;
use App\Services\MessageDeliveryProvider;
use App\Services\MessageDeliveryService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;

class SendMessageNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 45;

    public function __construct(public string $deliveryId) {}

    public function handle(MessageDeliveryProvider $provider, MessageDeliveryService $deliveries): void
    {
        $claimed = MessageDelivery::query()
            ->whereKey($this->deliveryId)
            ->where('status', MessageDelivery::Pending)
            ->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->update([
                'status' => MessageDelivery::Processing,
                'processing_at' => now(),
                'attempts' => DB::raw('attempts + 1'),
            ]);

        if (! $claimed) {
            return;
        }

        $delivery = MessageDelivery::query()->with('message')->findOrFail($this->deliveryId);

        try {
            $response = $provider->send($delivery);
        } catch (ConnectionException) {
            $deliveries->transition($delivery->id, [MessageDelivery::Processing], MessageDelivery::Unknown, 'Provider connection failed; outcome uncertain');
            Log::error('Message delivery outcome is unknown', ['delivery_id' => $delivery->id]);

            return;
        } catch (InvalidArgumentException|RuntimeException $exception) {
            $deliveries->transition($delivery->id, [MessageDelivery::Processing], MessageDelivery::Failed, $exception->getMessage());
            Log::error('Message delivery configuration or destination is invalid', ['delivery_id' => $delivery->id, 'error' => $exception->getMessage()]);

            return;
        }

        if ($response->status() === 429 && $delivery->attempts < 4) {
            MessageDelivery::query()->whereKey($delivery->id)->where('status', MessageDelivery::Processing)
                ->update([
                    'status' => MessageDelivery::Pending,
                    'queued_at' => null,
                    'next_attempt_at' => now()->addMinutes(2 ** $delivery->attempts),
                    'last_error' => 'Provider rate limit',
                ]);

            return;
        }

        if ($response->serverError()) {
            $deliveries->transition($delivery->id, [MessageDelivery::Processing], MessageDelivery::Unknown, 'Provider server error; outcome uncertain');
            Log::error('Message delivery outcome is unknown', ['delivery_id' => $delivery->id, 'http_status' => $response->status()]);

            return;
        }

        if (! $response->successful()) {
            $deliveries->transition($delivery->id, [MessageDelivery::Processing], MessageDelivery::Failed, 'Provider rejected request (HTTP '.$response->status().')');
            Log::error('Message delivery was rejected', ['delivery_id' => $delivery->id, 'http_status' => $response->status()]);

            return;
        }

        $providerId = $delivery->channel === 'email' ? $response->header('X-Message-Id') : $response->json('sid');
        if ($delivery->channel !== 'email' && (! is_string($providerId) || $providerId === '')) {
            $deliveries->transition($delivery->id, [MessageDelivery::Processing], MessageDelivery::Unknown, 'Provider response did not contain a message SID');
            Log::error('Message delivery outcome is unknown', ['delivery_id' => $delivery->id]);

            return;
        }

        $deliveries->transition($delivery->id, [MessageDelivery::Processing], MessageDelivery::Accepted, providerId: $providerId ?: null);
    }
}
