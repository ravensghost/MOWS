@extends('errors.minimal')

@section('title', function_exists('lexicon') ? lexicon('label_common_Error403Title', 'Forbidden') : 'Forbidden')
@section('code', '403')
@section('message', !empty($exception?->getMessage()) ? $exception->getMessage() : (function_exists('lexicon') ? lexicon('msg_common_Error403Message', 'You do not have clearance to view this page.') : 'You do not have clearance to view this page.'))

@section('actions')
    <a href="/" class="flex flex-row items-center justify-center gap-xs font-bold border-rounded cursor-pointer p-btn text-sm shadow-btn bg-primary text-h border-accent no-underline">
        <i class="bi bi-house-door"></i>
        <span>{{ function_exists('lexicon') ? lexicon('btn_common_ReturnHome', 'Return Home') : 'Return Home' }}</span>
    </a>
@endsection