{{-- resources/views/book.blade.php --}}
@extends('layouts.app')

@php
    $resolvedBookTitle = isset($bookKey) && trans()->has($bookKey)
        ? __($bookKey)
        : (string) $book->book_title;
@endphp

@section('title', $resolvedBookTitle)

@section('content')
    <div class="w-full">
        <x-grid-wrapper
            :book="$book"
            :newsItems="$bulletins ?? null"
            :storyPosts="$folios ?? null">
            @if($book->book_url !== '/')
                <x-slot:page_header>
                    <x-page-header :title="$resolvedBookTitle" />
                </x-slot:page_header>
            @endif
        </x-grid-wrapper>
    </div>
@endsection