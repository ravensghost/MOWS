@extends('errors.minimal')

@section('title', 'Service Unavailable')
@section('code', '503')
@section('message', 'The site is temporarily undergoing maintenance or updates. Please check back in a few moments.')

@section('actions')
    <a href="{{ url()->current() }}" class="flex flex-row items-center justify-center gap-xs font-bold border-rounded cursor-pointer p-btn text-sm shadow-btn bg-primary text-h border-accent no-underline">
        <i class="bi bi-arrow-clockwise"></i>
        <span>Check Again</span>
    </a>
@endsection