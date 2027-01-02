{{-- resources/views/components/display/certificate.blade.php --}}
@props([
    'title' => '',
    'recipient' => '',
    'issuer' => null,
    'issuedAt' => null,
    'verificationCode' => null,
])

<div {{ $attributes->merge(['class' => 'bg-panel-body border-panel border-rounded shadow-panel p-6 stack-md text-center w-full']) }}>
    <div class="stack-xs">
        <span class="text-xs font-bold uppercase text-wider text-accent">
            {{ $issuer ?? config('app.name', 'MOWS Engine') }}
        </span>
        <h3 class="text-xl font-bold text-h m-0">{{ $title }}</h3>
    </div>

    @if($recipient !== '')
        <p class="text-base font-bold text-p m-0">{{ $recipient }}</p>
    @endif

    @if($slot->isNotEmpty())
        <div class="text-sm text-muted">{{ $slot }}</div>
    @endif

    <div class="bar-between border-t-actions pt-3">
        <span class="text-xs text-muted">{{ $issuedAt ?? '' }}</span>
        @if($verificationCode)
            <x-badge type="pill" variant="info" icon="bi-patch-check">
                {{ $verificationCode }}
            </x-badge>
        @endif
    </div>
</div>