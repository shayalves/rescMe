<?php

namespace App\Services;

use App\Models\Message;
use App\Models\MessageDelivery;
use Illuminate\Support\Facades\DB;

class MessageDeliveryService
{
    /**
     * @param  list<string>  $from
     */
    public function transition(string $id, array $from, string $to, ?string $error = null, ?string $providerId = null, ?int $eventAt = null): bool
    {
        return DB::transaction(function () use ($id, $from, $to, $error, $providerId, $eventAt): bool {
            $delivery = MessageDelivery::query()->lockForUpdate()->find($id);

            if (! $delivery || ! in_array($delivery->status, $from, true)) {
                return false;
            }

            if ($providerId && $delivery->provider_id && $delivery->provider_id !== $providerId) {
                return false;
            }

            if ($eventAt !== null && $delivery->provider_event_at !== null && $eventAt < $delivery->provider_event_at) {
                return false;
            }
            if ($eventAt !== null && $eventAt === $delivery->provider_event_at && $delivery->status === MessageDelivery::Delivered) {
                return false;
            }

            $delivery->update([
                'status' => $to,
                'last_error' => $error,
                'provider_id' => $providerId ?? $delivery->provider_id,
                'provider_event_at' => $eventAt ?? $delivery->provider_event_at,
            ]);

            $message = Message::withTrashed()->lockForUpdate()->find($delivery->message_id);
            if (! $message || ! in_array($message->status, [Message::STATUS_SENDING, Message::STATUS_SENT, Message::STATUS_FAILED, Message::STATUS_PARTIAL], true)) {
                return true;
            }

            $statuses = $message->deliveries()->pluck('status');
            if ($statuses->contains(fn (string $status) => ! in_array($status, [MessageDelivery::Delivered, MessageDelivery::Failed], true))) {
                return true;
            }

            $message->update(['status' => match (true) {
                $statuses->every(fn (string $status) => $status === MessageDelivery::Delivered) => Message::STATUS_SENT,
                $statuses->contains(MessageDelivery::Delivered) => Message::STATUS_PARTIAL,
                default => Message::STATUS_FAILED,
            }]);

            return true;
        });
    }
}
