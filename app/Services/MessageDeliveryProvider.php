<?php

namespace App\Services;

use App\Models\MessageDelivery;
use Illuminate\Http\Client\Response;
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

            return Http::withToken($key)->connectTimeout(5)->timeout(20)
                ->post('https://api.sendgrid.com/v3/mail/send', [
                    'personalizations' => [[
                        'to' => [['email' => $delivery->destination]],
                        'custom_args' => ['delivery_id' => $delivery->id],
                    ]],
                    'from' => ['email' => $from, 'name' => config('services.sendgrid.from_name')],
                    'subject' => $message->title,
                    'content' => [['type' => 'text/plain', 'value' => $message->content]],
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
}
