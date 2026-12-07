<?php

namespace App\Listeners;

use App\Events\QueueMessage;
use App\Models\Message;
use Illuminate\Support\Facades\DB;

class QueueMessageListener
{
    public function handle(QueueMessage $event): void
    {
        DB::transaction(function () use ($event): void {
            $message = Message::query()->lockForUpdate()->find($event->message->getKey());

            if (! $message || $message->status !== Message::STATUS_ACTIVE || ! $message->expires_at || $message->expires_at->isFuture()) {
                return;
            }

            $message->load('contacts.phones', 'contacts.emails');

            foreach ($message->contacts as $contact) {
                foreach ($contact->phones as $phone) {
                    $destination = $phone->international_code.'|'.$phone->phone_number;

                    foreach (['sms', 'whatsapp'] as $channel) {
                        $message->deliveries()->firstOrCreate([
                            'contact_id' => $contact->id,
                            'channel' => $channel,
                            'destination' => $destination,
                        ]);
                    }
                }

                foreach ($contact->emails as $email) {
                    $message->deliveries()->firstOrCreate([
                        'contact_id' => $contact->id,
                        'channel' => 'email',
                        'destination' => $email->email,
                    ]);
                }
            }

            $message->update([
                'status' => $message->deliveries()->exists() ? Message::STATUS_SENDING : Message::STATUS_FAILED,
            ]);
        });
    }
}
