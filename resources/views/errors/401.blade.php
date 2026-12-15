@extends('errors.minimal')

@section('title', function_exists('lexicon') ? lexicon('label_common_Error401Title', 'Unauthorised') : 'Unauthorised')
@section('code', '401')
@section('message', function_exists('lexicon') ? lexicon('msg_common_Error401Message', 'Please sign in to access this page.') : 'Please sign in to access this page.')

@section('actions')
    <a href="/login" class="flex flex-row items-center justify-center gap-xs font-bold border-rounded cursor-pointer p-btn text-sm shadow-btn bg-primary text-h border-accent no-underline">
        <i class="bi bi-box-arrow-in-right"></i>
        <span>{{ function_exists('lexicon') ? lexicon('btn_auth_SignIn', 'Sign In') : 'Sign In' }}</span>
    </a>
    <a href="/" class="flex flex-row items-center justify-center gap-xs font-bold border-rounded cursor-pointer p-btn text-sm shadow-btn bg-secondary text-btn-secondary border-secondary no-underline">
        <i class="bi bi-house-door"></i>
        <span>{{ function_exists('lexicon') ? lexicon('btn_common_ReturnHome', 'Return Home') : 'Return Home' }}</span>
    </a>
@endsection