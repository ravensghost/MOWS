{{-- resources/views/components/meta/modal.blade.php --}}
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
      {{ $attributes->merge(['class' => 'flex flex-col flex-grow overflow-hidden w-full']) }}>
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

    <div class="p-panel-body overflow-y-auto flex flex-col gap-md flex-grow">
        {{ $slot }}
    </div>

    @if(isset($bottom))
        <div class="{{ $footerClass ?? 'bg-panel-sub border-t-actions p-4 flex flex-row flex-wrap justify-end items-center gap-sm' }}">
            {{ $bottom }}
        </div>
    @endif
</form>