@extends('errors.minimal')

@section('title', function_exists('lexicon') ? lexicon('label_common_Error404Title', 'Not Found') : 'Not Found')
@section('code', '404')
@section('message', function_exists('lexicon') ? lexicon('msg_common_Error404Message', 'The page or archive record you requested could not be found.') : 'The page or archive record you requested could not be found.')

@section('actions')
    <a href="/" class="flex flex-row items-center justify-center gap-xs font-bold border-rounded cursor-pointer p-btn text-sm shadow-btn bg-primary text-h border-accent no-underline">
        <i class="bi bi-house-door"></i>
        <span>{{ function_exists('lexicon') ? lexicon('btn_common_ReturnHome', 'Return Home') : 'Return Home' }}</span>
    </a>
@endsection