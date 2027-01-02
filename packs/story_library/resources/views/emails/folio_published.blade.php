{{-- resources/views/emails/folio_published.blade.php --}}
@extends('emails.layout')

@php
    $personaName = $folio->activePersona->persona_name ?? lexicon('label_common_UnknownPersona', 'Unknown Persona');
    $volumeTitle = $folio->volume->volume_title ?? lexicon('label_common_UnknownVolume', 'Unknown Volume');
    $location = $folio->scene_location ?? lexicon('label_common_UnknownLocation', 'Unknown Location');
    $folioUrl = function_exists('helper_url') ? helper_url('/folio/'.($folio->id ?? '')) : url('/folio/'.($folio->id ?? ''));
@endphp

@section('title', lexicon('email_FolioPublished_Subject', 'New Story Folio Published'))
@section('heading', lexicon('email_FolioPublished_Heading', 'New Story Folio Published'))

@section('content')
    <p style="margin: 0 0 16px 0; font-size: 14px; line-height: 1.6; color: #F3F4F6;">
        {{ lexicon('email_FolioPublished_Intro', 'A new story folio has been published and is now live.') }}
    </p>

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width: 100%; border-collapse: collapse; background-color: #162032; border: 1px solid #374151; border-radius: 6px; margin-bottom: 16px;">
        <tr>
            <td style="padding: 12px 14px; font-size: 13px; color: #F3F4F6;">
                <div style="margin-bottom: 6px;">
                    <strong style="color: #FFFFFF;">{{ lexicon('label_Folio_Volume', 'Volume') }}:</strong>
                    <span style="color: #9CA3AF;">{{ $volumeTitle }}</span>
                </div>
                <div style="margin-bottom: 6px;">
                    <strong style="color: #FFFFFF;">{{ lexicon('label_Folio_AuthorPersona', 'Posting As') }}:</strong>
                    <span style="color: #9CA3AF;">{{ $personaName }}</span>
                </div>
                <div style="margin-bottom: 6px;">
                    <strong style="color: #FFFFFF;">{{ lexicon('label_Folio_Timeline', 'In-Universe Timeline') }}:</strong>
                    <span style="color: #9CA3AF;">Day {{ $folio->ic_day ?? 1 }}, {{ $folio->ic_time ?? '0800' }}</span>
                </div>
                <div style="margin-bottom: 6px;">
                    <strong style="color: #FFFFFF;">{{ lexicon('label_Folio_Location', 'Scene Location') }}:</strong>
                    <span style="color: #9CA3AF;">{{ $location }}</span>
                </div>
                <div>
                    <strong style="color: #FFFFFF;">{{ lexicon('label_Folio_ContentTiers', 'Content Tiers (L-S-V)') }}:</strong>
                    <span style="color: #9CA3AF;">{{ $folio->content_tier_l ?? 0 }}-{{ $folio->content_tier_s ?? 0 }}-{{ $folio->content_tier_v ?? 0 }}</span>
                </div>
            </td>
        </tr>
    </table>

    @if(! empty($folio->folio_text))
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width: 100%; border-collapse: collapse; background-color: #162032; border-left: 3px solid #3B82F6; border-top: 1px solid #374151; border-right: 1px solid #374151; border-bottom: 1px solid #374151;">
            <tr>
                <td style="padding: 12px 14px; font-size: 13px; font-style: italic; color: #9CA3AF; line-height: 1.6;">
                    {{ \Illuminate\Support\Str::limit(strip_tags($folio->folio_text), 350) }}
                </td>
            </tr>
        </table>
    @endif
@endsection

@section('action')
    <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="border-collapse: collapse;">
        <tr>
            <td align="center" style="border-radius: 6px; background-color: #3B82F6;">
                <a href="{{ $folioUrl }}"
                   style="display: inline-block; padding: 10px 18px; font-size: 14px; font-weight: 700; color: #FFFFFF; text-decoration: none; border-radius: 6px;">
                    {{ lexicon('btn_Folio_ReadFull', 'Read Full Folio') }} &rarr;
                </a>
            </td>
        </tr>
    </table>
@endsection