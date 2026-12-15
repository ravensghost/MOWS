{{-- resources/views/components/meta/default.blade.php --}}
@props([
    'action' => '',
    'xAction' => null,
    'method' => 'POST',
    'xMethod' => null,
    'ajax' => true,
    'loadingTitle' => null,
    'loadingMsg' => null,
    'footerClass' => null,
])

@php
    $upperMethod = strtoupper((string) $method);
    $needsSpoofing = !$xMethod && !in_array($upperMethod, ['GET', 'POST'], true);
    $htmlMethod = $upperMethod === 'GET' ? 'GET' : 'POST';
@endphp

<form method="{{ $htmlMethod }}"
      @if($xAction) :action="{{ $xAction }}" @elseif($action) action="{{ $action }}" @endif
      @if($ajax)
          x-data="ajaxForm"
          @submit.prevent="submit"
      @endif
      @if($loadingTitle) data-loading-title="{{ $loadingTitle }}" @endif
      @if($loadingMsg) data-loading-msg="{{ $loadingMsg }}" @endif
      {{ $attributes->merge(['class' => 'flex flex-col gap-md w-full']) }}>
    @if($htmlMethod !== 'GET')
        @csrf
    @endif

    @if($xMethod)
        <template x-if="{{ $xMethod }} && {{ $xMethod }} !== 'POST'">
            <input type="hidden" name="_method" :value="{{ $xMethod }}">
        </template>
    @elseif($needsSpoofing)
        @method($upperMethod)
    @endif

    {{-- [FUTURE: 5.3A.2 | VerifyAntiBotGuard] Render optional anti-bot honeypot & timer fields here when enabled --}}

    {{ $slot }}

    @if(isset($bottom))
        <div class="{{ $footerClass ?? 'border-t-actions pt-4 mt-2 flex flex-row flex-wrap items-center justify-end gap-sm' }}">
            {{ $bottom }}
        </div>
    @endif
</form>