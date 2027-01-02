{{-- resources/views/emails/folio_lock_ping.blade.php --}}
@extends('emails.layout')

@php
    $target = $lockable ?? $folio ?? null;
    $requesterName = $requester->name ?? lexicon('label_common_AnotherWriter', 'Another writer');
    $resolvedType = $resourceType ?? ($target && method_exists($target, 'editLockResourceType') ? $target->editLockResourceType() : 'Folio');
    $resolvedLabel = $resourceLabel ?? ($target && method_exists($target, 'editLockDisplayLabel') ? $target->editLockDisplayLabel() : 'Draft');
    $isFolio = $target instanceof \App\Models\Folio;
    $location = $isFolio ? ($target->scene_location ?? lexicon('label_common_UnknownLocation', 'Unknown Location')) : null;
    $category = (! $isFolio && $target) ? ($target->article_category ?? null) : null;
    $dashboardUrl = function_exists('helper_url') ? helper_url('/dashboard') : url('/dashboard');
@endphp

@section('title', lexicon('email_EditLockPing_Subject', 'Collaborative Edit Lock Request'))
@section('heading', lexicon('email_EditLockPing_Heading', 'Collaborative Edit Lock Ping'))

@section('content')
    <p style="margin: 0 0 16px 0; font-size: 14px; line-height: 1.6; color: #F3F4F6;">
        <strong style="color: #FFFFFF;">{{ $requesterName }}</strong>
        {{ lexicon('email_EditLockPing_Body', 'is requesting access to edit a record that is currently locked under your session.') }}
    </p>

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width: 100%; border-collapse: collapse; background-color: #162032; border: 1px solid #374151; border-radius: 6px; margin-bottom: 16px;">
        <tr>
            <td style="padding: 12px 14px; font-size: 13px; color: #F3F4F6;">
                <div style="margin-bottom: 6px;">
                    <strong style="color: #FFFFFF;">{{ lexicon('label_EditLock_Resource', 'Locked Item') }}:</strong>
                    <span style="color: #9CA3AF;">{{ $resolvedLabel }} ({{ $resolvedType }})</span>
                </div>
                @if($isFolio && $location)
                    <div style="margin-bottom: 6px;">
                        <strong style="color: #FFFFFF;">{{ lexicon('label_Folio_Location', 'Scene Location') }}:</strong>
                        <span style="color: #9CA3AF;">{{ $location }}</span>
                    </div>
                @elseif($category)
                    <div style="margin-bottom: 6px;">
                        <strong style="color: #FFFFFF;">{{ lexicon('label_EncyclopediaCodex_Category', 'Category') }}:</strong>
                        <span style="color: #9CA3AF;">{{ $category }}</span>
                    </div>
                @endif
                @if(! empty($target?->locked_at))
                    <div>
                        <strong style="color: #FFFFFF;">{{ lexicon('label_Folio_LockedSince', 'Locked Since') }}:</strong>
                        <span style="color: #9CA3AF;">{{ $target->locked_at->diffForHumans() }}</span>
                    </div>
                @endif
            </td>
        </tr>
    </table>

    <p style="margin: 0; font-size: 12px; line-height: 1.5; color: #9CA3AF;">
        {{ lexicon('email_EditLockPing_FooterNote', 'If you have finished your current edits, please save or close the editor so the editing lock is released for your collaborators.') }}
    </p>
@endsection

@section('action')
    <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="border-collapse: collapse;">
        <tr>
            <td align="center" style="border-radius: 6px; background-color: #3B82F6;">
                <a href="{{ $dashboardUrl }}"
                   style="display: inline-block; padding: 10px 18px; font-size: 14px; font-weight: 700; color: #FFFFFF; text-decoration: none; border-radius: 6px;">
                    {{ lexicon('btn_common_ReturnToDashboard', 'Return to Dashboard') }} &rarr;
                </a>
            </td>
        </tr>
    </table>
@endsection