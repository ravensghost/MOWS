{{-- resources/views/emails/notification.blade.php --}}
@extends('emails.layout')

@php
    $resolvedSubject = (string) ($subject ?? $title ?? lexicon('email_Notification_DefaultSubject', 'System Notification'));

    if (isset($bodyLines) && is_array($bodyLines)) {
        $resolvedLines = $bodyLines;
    } elseif (! empty($body)) {
        $resolvedLines = [(string) $body];
    } elseif (! empty($content)) {
        $resolvedLines = [(string) $content];
    } elseif (! empty($messageText)) {
        $resolvedLines = [(string) $messageText];
    } else {
        $resolvedLines = [];
    }

    $resolvedActionUrl = $actionUrl ?? $url ?? null;
    $resolvedActionText = (string) ($actionText ?? lexicon('btn_common_ViewDetails', 'View Details'));
@endphp

@section('title', $resolvedSubject)
@section('heading', $resolvedSubject)

@section('content')
    @foreach($resolvedLines as $line)
        <p style="margin: 0 0 12px 0; font-size: 14px; line-height: 1.6; color: #F3F4F6;">
            {!! nl2br(e((string) $line)) !!}
        </p>
    @endforeach
@endsection

@if(! empty($resolvedActionUrl))
    @section('action')
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="border-collapse: collapse;">
            <tr>
                <td align="center" style="border-radius: 6px; background-color: #3B82F6;">
                    <a href="{{ $resolvedActionUrl }}"
                       style="display: inline-block; padding: 10px 18px; font-size: 14px; font-weight: 700; color: #FFFFFF; text-decoration: none; border-radius: 6px;">
                        {{ $resolvedActionText }} &rarr;
                    </a>
                </td>
            </tr>
        </table>
    @endsection
@endif