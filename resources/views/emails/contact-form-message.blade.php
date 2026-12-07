@extends('emails.layout')

@section('title', __('emails.contact_form.heading'))

@section('content')
    <h1 style="margin: 0 0 24px; color: #242a32; font-size: 24px; line-height: 1.3;">{{ __('emails.contact_form.heading') }}</h1>
    <p style="margin: 0 0 8px;"><strong>{{ __('emails.contact_form.name') }}:</strong> {{ $senderName }}</p>
    <p style="margin: 0 0 8px;"><strong>{{ __('emails.contact_form.email') }}:</strong> {{ $senderEmail }}</p>
    <p style="margin: 0 0 24px;"><strong>{{ __('emails.contact_form.subject_label') }}:</strong> {{ $messageSubject }}</p>
    <p style="margin: 0 0 8px;"><strong>{{ __('emails.contact_form.message') }}:</strong></p>
    <div style="padding: 18px; background-color: #f8fafc; border-left: 4px solid #ff5155; white-space: pre-line;">{{ $body }}</div>
@endsection
