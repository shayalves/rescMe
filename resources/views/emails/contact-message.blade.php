@extends('emails.layout')

@section('title', __('emails.contact_message.subject', ['sender' => $senderName]))

@section('content')
    <h1 style="margin: 0 0 18px; color: #242a32; font-size: 26px; line-height: 1.3;">{{ __('emails.contact_message.greeting', ['contact' => $contactName]) }}</h1>
    <p style="margin: 0 0 24px; color: #b42318; font-weight: bold;">{{ __('emails.contact_message.danger', ['sender' => $senderName]) }}</p>

    <p style="margin: 0 0 8px;"><strong>{{ __('emails.contact_message.message_label') }}</strong></p>
    <div style="padding: 18px; background-color: #f8fafc; border-left: 4px solid #ff5155; white-space: pre-line;">{{ $body }}</div>

    @if ($location)
        <div style="margin-top: 28px; padding: 18px; background-color: #fff7ed; border: 1px solid #fed7aa; border-radius: 8px;">
            <p style="margin: 0 0 8px;"><strong>{{ __('emails.contact_message.location_label') }}</strong></p>
            <p style="margin: 0;">
                <a href="https://www.google.com/maps?q={{ $location['latitude'] }},{{ $location['longitude'] }}" style="color: #b42318; text-decoration: underline;">{{ $location['latitude'] }}, {{ $location['longitude'] }}</a>
                {{ __('emails.contact_message.location_time', ['date' => $location['recorded_at']->locale(app()->getLocale())->isoFormat('LLL')]) }}
            </p>
        </div>
    @endif
@endsection
