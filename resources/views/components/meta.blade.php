{{-- resources/views/components/meta.blade.php --}}
@props([
    'type' => null,
    'action' => '',
    'xAction' => null,
    'method' => 'POST',
    'xMethod' => null,
    'ajax' => true,
    'loadingTitle' => null,
    'loadingMsg' => null,
    'form' => null,
    'fields' => null,
    'activeMode' => null,
    'request' => null,
    'footerClass' => null,
])

@php
    if ($type === null) {
        if ($form !== null || $fields !== null || $activeMode !== null) {
            $type = 'dynamic';
        } else {
            $type = 'default';
        }
    }
@endphp

@switch($type)
    @case('auth')
        <x-meta.auth {{ $attributes }} />
        @break

    @case('confirm-password')
        <x-meta.confirm-password {{ $attributes }} />
        @break

    @case('reset-password')
        <x-meta.reset-password :request="$request" {{ $attributes }} />
        @break

    @case('verify-email')
        <x-meta.verify-email {{ $attributes }} />
        @break

    @case('dynamic')
        <x-meta.dynamic
            :action="$action"
            :loading-title="$loadingTitle"
            :form="$form"
            :fields="$fields"
            :active-mode="$activeMode"
            {{ $attributes }}>
            @if(isset($bottom))
                <x-slot:bottom>{{ $bottom }}</x-slot:bottom>
            @endif
        </x-meta.dynamic>
        @break

    @case('modal')
        <x-meta.modal
            :action="$action"
            :x-action="$xAction"
            :method="$method"
            :x-method="$xMethod"
            :ajax="$ajax"
            :loading-title="$loadingTitle"
            :loading-msg="$loadingMsg"
            :footer-class="$footerClass"
            {{ $attributes }}>
            {{ $slot }}
            @if(isset($bottom))
                <x-slot:bottom>{{ $bottom }}</x-slot:bottom>
            @endif
        </x-meta.modal>
        @break

    @case('default')
    @default
        <x-meta.default
            :action="$action"
            :x-action="$xAction"
            :method="$method"
            :x-method="$xMethod"
            :ajax="$ajax"
            :loading-title="$loadingTitle"
            :loading-msg="$loadingMsg"
            :footer-class="$footerClass"
            {{ $attributes }}>
            {{ $slot }}
            @if(isset($bottom))
                <x-slot:bottom>{{ $bottom }}</x-slot:bottom>
            @endif
        </x-meta.default>
@endswitch