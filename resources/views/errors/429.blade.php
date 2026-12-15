@extends('errors.minimal')

@section('title', function_exists('lexicon') ? lexicon('label_common_Error429Title', 'Too Many Requests') : 'Too Many Requests')
@section('code', '429')
@section('message', function_exists('lexicon') ? lexicon('msg_common_Error429Message', 'You have sent too many requests in a short period. Please wait a minute and try again.') : 'You have sent too many requests in a short period. Please wait a minute and try again.')

@section('actions')
    <a href="/" class="flex flex-row items-center justify-center gap-xs font-bold border-rounded cursor-pointer p-btn text-sm shadow-btn bg-primary text-h border-accent no-underline">
        <i class="bi bi-house-door"></i>
        <span>{{ function_exists('lexicon') ? lexicon('btn_common_ReturnHome', 'Return Home') : 'Return Home' }}</span>
    </a>
@endsection