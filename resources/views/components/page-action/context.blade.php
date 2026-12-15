{{-- resources/views/components/page-action/context.blade.php --}}
<div {{ $attributes->merge(['class' => 'bg-panel-header border-b-panel p-3 flex flex-row flex-wrap items-center justify-between gap-md']) }}>
    <div class="flex flex-row flex-wrap items-center gap-sm flex-grow md-w-64">
        @if(isset($filters))
            {{ $filters }}
        @endif
    </div>

    @if($slot->isNotEmpty())
        <div class="flex flex-row flex-wrap items-center justify-end gap-sm">
            {{ $slot }}
        </div>
    @endif
</div>