@extends('errors.minimal')

@section('title', function_exists('lexicon') ? lexicon('label_common_Error419Title', 'Page Expired') : 'Page Expired')
@section('code', '419')
@section('message', function_exists('lexicon') ? lexicon('msg_common_Error419Message', 'Your session security token has expired. Refresh the page and try again.') : 'Your session security token has expired. Refresh the page and try again.')

@section('actions')
    <a href="{{ url()->current() }}" class="flex flex-row items-center justify-center gap-xs font-bold border-rounded cursor-pointer p-btn text-sm shadow-btn bg-primary text-h border-accent no-underline">
        <i class="bi bi-arrow-clockwise"></i>
        <span>{{ function_exists('lexicon') ? lexicon('btn_common_RefreshPage', 'Refresh Page') : 'Refresh Page' }}</span>
    </a>
    <a href="/" class="flex flex-row items-center justify-center gap-xs font-bold border-rounded cursor-pointer p-btn text-sm shadow-btn bg-secondary text-btn-secondary border-secondary no-underline">
        <i class="bi bi-house-door"></i>
        <span>{{ function_exists('lexicon') ? lexicon('btn_common_ReturnHome', 'Return Home') : 'Return Home' }}</span>
    </a>
@endsection