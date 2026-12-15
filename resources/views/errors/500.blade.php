@extends('errors.minimal')

@section('title', 'Server Error')
@section('code', '500')
@section('message', 'An unexpected server error occurred. Please try again shortly or quote the Error Reference ID below to site staff.')

@section('actions')
    <a href="{{ url()->current() }}" class="flex flex-row items-center justify-center gap-xs font-bold border-rounded cursor-pointer p-btn text-sm shadow-btn bg-secondary text-btn-secondary border-secondary no-underline">
        <i class="bi bi-arrow-clockwise"></i>
        <span>Retry</span>
    </a>
    <a href="/" class="flex flex-row items-center justify-center gap-xs font-bold border-rounded cursor-pointer p-btn text-sm shadow-btn bg-primary text-h border-accent no-underline">
        <i class="bi bi-house-door"></i>
        <span>Return Home</span>
    </a>
@endsection