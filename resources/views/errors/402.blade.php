@extends('errors.minimal')

@section('title', function_exists('lexicon') ? lexicon('label_common_Error402Title', 'Payment Required') : 'Payment Required')
@section('code', '402')
@section('message', function_exists('lexicon') ? lexicon('msg_common_Error402Message', 'Payment Required') : 'Payment Required')

@section('actions')
    <a href="/" class="flex flex-row items-center justify-center gap-xs font-bold border-rounded cursor-pointer p-btn text-sm shadow-btn bg-primary text-h border-accent no-underline">
        <i class="bi bi-house-door"></i>
        <span>{{ function_exists('lexicon') ? lexicon('btn_common_ReturnHome', 'Return Home') : 'Return Home' }}</span>
    </a>
@endsection