@extends('emails.layout')

@section('title', __('emails.recovery.subject'))

@section('content')
    <p style="margin: 0 0 24px;">{{ __('emails.recovery.intro') }}</p>
    <div style="margin: 0 0 24px; padding: 20px; background-color: #f8fafc; border-radius: 8px; text-align: center;">
        <span style="color: #ff5155; font-size: 32px; font-weight: bold; letter-spacing: 8px;">{{ $code }}</span>
    </div>
    <p style="margin: 0 0 18px;">{{ __('emails.recovery.expiration', ['minutes' => $expiresInMinutes]) }}</p>
    <p style="margin: 0 0 10px;">{{ __('emails.recovery.requested') }}</p>
    <p style="margin: 0; color: #64748b;">{{ __('emails.recovery.not_requested') }}</p>
@endsection
