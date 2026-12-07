<?php

namespace App\Console\Commands;

use App\Models\MessageDelivery;
use App\Services\MessageDeliveryService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

#[Signature('messages:resolve-delivery {delivery : Delivery UUID} {status : delivered or failed}')]
#[Description('Record a provider-verified outcome for an uncertain or accepted delivery')]
class ResolveMessageDelivery extends Command
{
    public function handle(MessageDeliveryService $deliveries): int
    {
        $id = $this->argument('delivery');
        $status = $this->argument('status');
        if (! in_array($status, [MessageDelivery::Delivered, MessageDelivery::Failed], true)) {
            $this->error('Status must be delivered or failed.');

            return self::FAILURE;
        }

        if (! $deliveries->transition($id, [MessageDelivery::Unknown, MessageDelivery::Accepted], $status, 'Outcome manually verified with provider')) {
            $this->error('Delivery not found or not in unknown/accepted status.');

            return self::FAILURE;
        }

        Log::notice('Message delivery manually reconciled', ['delivery_id' => $id, 'status' => $status]);
        $this->info('Delivery outcome recorded.');

        return self::SUCCESS;
    }
}
