<?php

namespace App\Services;

use App\Models\DeviceLocation;
use App\Models\MessageDelivery;
use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

class MessageDeliveryProvider
{
    public function send(MessageDelivery $delivery): Response
    {
        $message = $delivery->message;

        if ($delivery->channel === 'email') {
            $key = config('services.sendgrid.key');
            $from = config('services.sendgrid.from_address');
            if (! $key || ! $from) {
                throw new RuntimeException('SendGrid credentials or sender are not configured');
            }
            if (! filter_var($delivery->destination, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Invalid email destination');
            }

            $delivery->loadMissing(['contact', 'message.user']);
            $email = $this->renderEmail($delivery);

            return Http::withToken($key)->connectTimeout(5)->timeout(20)
                ->post('https://api.sendgrid.com/v3/mail/send', [
                    'personalizations' => [[
                        'to' => [[
                            'email' => $delivery->destination,
                            'name' => $delivery->contact->name,
                        ]],
                        'custom_args' => ['delivery_id' => $delivery->id],
                    ]],
                    'from' => ['email' => $from, 'name' => config('services.sendgrid.from_name')],
                    'subject' => $email['subject'],
                    'content' => [
                        ['type' => 'text/html', 'value' => $email['html']],
                        ['type' => 'text/plain', 'value' => $email['text']],
                    ],
                ]);
        }

        if (! in_array($delivery->channel, ['sms', 'whatsapp'], true)) {
            throw new InvalidArgumentException('Unsupported delivery channel');
        }

        $sid = config('services.twilio.account_sid');
        $token = config('services.twilio.auth_token');
        $sender = config('services.twilio.'.$delivery->channel.'_from');
        $template = config('services.twilio.whatsapp_template_sid');
        if (! $sid || ! $token || ! $sender || ($delivery->channel === 'whatsapp' && ! $template)) {
            throw new RuntimeException('Twilio credentials, sender or WhatsApp template are not configured');
        }

        [$countryCode, $phone] = array_pad(explode('|', $delivery->destination, 2), 2, '');
        if (! preg_match('/^\+?[0-9]{1,3}$/', $countryCode) || ! preg_match('/^[0-9 ()-]+$/', $phone)) {
            throw new InvalidArgumentException('Invalid phone destination');
        }
        $number = '+'.ltrim($countryCode, '+').preg_replace('/[ ()-]/', '', $phone);
        if (! preg_match('/^\+[1-9][0-9]{7,14}$/', $number)) {
            throw new InvalidArgumentException('Phone destination must be in E.164 format');
        }

        $data = [
            'From' => $delivery->channel === 'whatsapp' ? 'whatsapp:'.$sender : $sender,
            'To' => $delivery->channel === 'whatsapp' ? 'whatsapp:'.$number : $number,
            'StatusCallback' => route('webhooks.twilio', ['delivery' => $delivery->id]),
        ];
        if ($delivery->channel === 'whatsapp') {
            $data['ContentSid'] = $template;
            $data['ContentVariables'] = json_encode(['1' => $message->content], JSON_THROW_ON_ERROR);
        } else {
            $data['Body'] = $message->content;
        }

        return Http::withBasicAuth($sid, $token)->asForm()->connectTimeout(5)->timeout(20)
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", $data);
    }

    /**
     * @return array{subject: string, html: string, text: string}
     */
    private function renderEmail(MessageDelivery $delivery): array
    {
        $message = $delivery->message;
        $sender = $message->user;
        $location = $this->latestSharedLocation($sender);
        $locale = $this->emailLocale($sender);
        $previousLocale = app()->getLocale();

        try {
            app()->setLocale($locale);

            $data = [
                'contactName' => $delivery->contact->name,
                'senderName' => $sender->name,
                'body' => $message->content,
                'location' => $location,
            ];

            return [
                'subject' => __('emails.contact_message.subject', ['sender' => $sender->name]),
                'html' => view('emails.contact-message', $data)->render(),
                'text' => implode(PHP_EOL, array_filter([
                    __('emails.contact_message.greeting', ['contact' => $delivery->contact->name]),
                    __('emails.contact_message.danger', ['sender' => $sender->name]),
                    __('emails.contact_message.message_label'),
                    $message->content,
                    $location ? __('emails.contact_message.location_label') : null,
                    $location ? $location['latitude'].', '.$location['longitude'].' '.__('emails.contact_message.location_time', [
                        'date' => $location['recorded_at']->locale($locale)->isoFormat('LLL'),
                    ]) : null,
                ], fn (?string $line): bool => $line !== null)),
            ];
        } finally {
            app()->setLocale($previousLocale);
        }
    }

    /**
     * @return array{latitude: string, longitude: string, recorded_at: Carbon}|null
     */
    private function latestSharedLocation(User $user): ?array
    {
        $emergency = $user->emergencies()
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->latest()
            ->first();

        $deviceLocation = DeviceLocation::query()
            ->whereHas('device', fn ($query) => $query->where('user_id', $user->getKey()))
            ->latest('recorded_at')
            ->first();

        $location = collect([
            $emergency ? [
                'latitude' => $emergency->latitude,
                'longitude' => $emergency->longitude,
                'recorded_at' => $emergency->created_at,
            ] : null,
            $deviceLocation ? [
                'latitude' => $deviceLocation->latitude,
                'longitude' => $deviceLocation->longitude,
                'recorded_at' => $deviceLocation->recorded_at,
            ] : null,
        ])->filter()
            ->sortByDesc('recorded_at')
            ->first();

        return $location;
    }

    private function emailLocale(User $user): string
    {
        $locale = str_replace('-', '_', (string) ($user->getAttribute('locale') ?: config('app.locale')));

        return match (true) {
            str_starts_with($locale, 'pt') => 'pt_BR',
            str_starts_with($locale, 'es') => 'es',
            default => 'en',
        };
    }
}
