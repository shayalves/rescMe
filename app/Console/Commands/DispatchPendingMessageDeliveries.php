<?php

namespace App\Console\Commands;

use App\Jobs\SendMessageNotification;
use App\Models\MessageDelivery;
use App\Services\MessageDeliveryService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

#[Signature('messages:dispatch-pending-deliveries')]
#[Description('Queue pending message deliveries and flag interrupted sends')]
class DispatchPendingMessageDeliveries extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(MessageDeliveryService $deliveries): int
    {
        MessageDelivery::query()
            ->where('status', MessageDelivery::Processing)
            ->where('processing_at', '<', now()->subMinutes(3))
            ->eachById(function (MessageDelivery $delivery) use ($deliveries): void {
                if ($deliveries->transition($delivery->id, [MessageDelivery::Processing], MessageDelivery::Unknown, 'Worker interrupted during provider request')) {
                    Log::error('Message delivery outcome is unknown', ['delivery_id' => $delivery->id]);
                }
            }, column: 'id');

        MessageDelivery::query()
            ->where('status', MessageDelivery::Pending)
            ->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('queued_at')->orWhere('queued_at', '<', now()->subMinutes(2)))
            ->eachById(function (MessageDelivery $delivery): void {
                $claimed = MessageDelivery::query()
                    ->whereKey($delivery->id)
                    ->where('status', MessageDelivery::Pending)
                    ->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
                    ->where(fn ($query) => $query->whereNull('queued_at')->orWhere('queued_at', '<', now()->subMinutes(2)))
                    ->update(['queued_at' => now()]);

                if ($claimed) {
                    SendMessageNotification::dispatch($delivery->id)->onQueue('messages-'.$delivery->channel);
                }
            }, column: 'id');

        return self::SUCCESS;
    }
}
