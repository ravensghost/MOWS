{{-- resources/views/dashboard.blade.php --}}
@extends('layouts.app')

@section('title', lexicon('public_label_dashboard', 'Dashboard & Profile'))

@php
    $assignedModuleTokens = ($systemBook->modules ?? collect())
        ->filter(static fn ($module): bool => (bool) ($module->pivot->is_visible ?? true))
        ->pluck('module_token')
        ->map(static fn ($token): string => strtolower((string) $token))
        ->all();

    $hasGridManagedAccountModules = in_array('user_profile', $assignedModuleTokens, true)
        || in_array('user_configurations', $assignedModuleTokens, true);
@endphp

@section('content')
<div x-data="{}"
    x-ref="dashboardContent"
    @ajax-success.window="if (window.updateDOM) { window.updateDOM($refs, ['dashboardContent'], null, false); }">
    <x-grid-wrapper
        :book="$systemBook"
        :storyPosts="$draftChapters ?? null">
        <x-slot:page_header>
            <x-page-header
                :title="lexicon('public_label_dashboard', 'Dashboard & Profile')"
                :subtitle="lexicon('desc_public_Dashboard', 'Manage your account profile, security, display accessibility, and personal preferences.')"
                icon="bi-person-lines-fill" />
        </x-slot:page_header>

        @unless($hasGridManagedAccountModules)
            <x-slot:content>
                <div class="cols-2 w-full">
                    @include('modules.core.user_profile', [
                        'book' => $systemBook,
                        'module' => null,
                        'moduleSettings' => [],
                        'hydratedData' => [],
                    ])

                    @include('modules.core.user_configurations', [
                        'book' => $systemBook,
                        'module' => null,
                        'moduleSettings' => [],
                        'hydratedData' => [],
                    ])
                </div>
            </x-slot:content>
        @endunless
    </x-grid-wrapper>
</div>
@endsection