{{-- resources/views/components/tab/volume.blade.php --}}
@props([
    'volume' => null,
    'isOpen' => false,
    'isLoose' => false,
    'tooltip' => null,
])

@php
    $toggleTooltip = $tooltip ?? lexicon('tooltip_common_TogglePanel', 'Click to expand or collapse panel');
@endphp

<div {{ $attributes->merge(['class' => 'bg-panel-body ' . ($isLoose ? 'border-danger' : 'border-panel') . ' border-rounded shadow-panel flex flex-col overflow-hidden w-full']) }}
     data-id="{{ $volume->id }}"
     x-data="{ volumeExpanded: @js($isOpen) }"
     x-show="typeof matchesVolume === 'function' ? matchesVolume({{ json_encode($volume->volume_title) }}, {{ json_encode($volume->volume_synopsis ?? '') }}) : true">

    <div @click="if (!$event.target.closest('button')) volumeExpanded = !volumeExpanded"
         class="bg-panel-header text-h border-b-panel p-panel-header flex flex-row flex-wrap justify-between items-center gap-md cursor-pointer select-none transition-colors hover-bg-panel-hover"
         x-tooltip="'{{ addslashes($toggleTooltip) }}'"
         title="{{ $toggleTooltip }}"
         aria-label="{{ $toggleTooltip }}">

        <div class="flex flex-row flex-wrap items-center gap-sm">
            <i class="bi bi-grip-vertical text-muted cursor-pointer"
               x-tooltip="'{{ addslashes(lexicon('tooltip_Publication_DragReorderVolume', 'Drag to reorder volume')) }}'"
               title="{{ lexicon('tooltip_Publication_DragReorderVolume', 'Drag to reorder volume') }}"
               aria-label="{{ lexicon('tooltip_Publication_DragReorderVolume', 'Drag to reorder volume') }}"></i>
            <span class="text-xs text-muted" x-text="volumeExpanded ? '▼' : '▶'"></span>
            <i class="bi bi-journal-bookmark text-accent" aria-hidden="true"></i>
            <span class="text-lg font-bold text-p">{{ $volume->volume_title }}</span>

            @if($isLoose)
                <x-badge variant="warning">
                    {{ lexicon('label_Publication_NeedsShelf', 'Needs Shelf') }}
                </x-badge>
            @endif

            @if($volume->publicationState)
                <x-badge :variant="$volume->publicationState->state_token ?? 'primary'">
                    {{ $volume->publicationState->state_title }}
                </x-badge>
            @endif

            <span class="text-xs text-muted">
                ({{ count($volume->folios) }} {{ lexicon('label_Publication_FoliosCount', 'Folios') }})
            </span>
        </div>

        <div class="flex flex-row flex-wrap gap-sm items-center" @click.stop>
            <x-button type="button"
                      variant="ghost"
                      size="sm"
                      icon="bi-pencil"
                      :tooltip="lexicon('tooltip_Publication_EditVolume', 'Edit volume details')"
                      @click="$dispatch('open-volume-modal', {{ json_encode([
                          'mode' => 'edit',
                          'id' => $volume->id,
                          'volume_title' => $volume->volume_title,
                          'volume_synopsis' => $volume->volume_synopsis ?? '',
                          'publication_state_id' => $volume->publication_state_id,
                          'ic_day' => $volume->ic_day,
                          'ic_time' => $volume->ic_time,
                          'shelf_id' => $volume->shelf_id ?? ''
                      ]) }})">
                {{ lexicon('btn_Publication_EditVolume', 'Edit Volume') }}
            </x-button>

            <x-button type="button"
                      variant="danger"
                      size="sm"
                      icon="bi-trash"
                      :tooltip="lexicon('tooltip_Publication_DeleteVolume', 'Delete this volume')"
                      delete-url="/admin/volumes/{{ $volume->id }}"
                      :delete-name="$volume->volume_title">
                {{ lexicon('btn_common_Delete', 'Delete') }}
            </x-button>
        </div>
    </div>

    <div x-show="volumeExpanded" x-collapse x-cloak class="p-panel-body flex flex-col gap-md">
        @if(!empty($volume->volume_synopsis))
            <p class="text-sm text-muted font-italic m-0 pb-2 border-b-panel">
                {{ $volume->volume_synopsis }}
            </p>
        @endif

        <div class="flex flex-col gap-xs sortable-folios"
             id="sortable-folios-{{ $volume->id }}"
             data-volume-id="{{ $volume->id }}"
             x-data="sortableHelper('/admin/folios/reorder', 'folio_sort_order')">
            @forelse($volume->folios as $folio)
                <div class="bg-panel-sub border-panel border-rounded p-2 flex flex-row flex-wrap items-center justify-between gap-sm"
                     data-id="{{ $folio->id }}">
                    <div class="flex flex-row flex-wrap items-center gap-sm text-sm">
                        <i class="bi bi-grip-vertical text-muted cursor-pointer" aria-hidden="true"></i>
                        <span class="font-bold text-p">#{{ $folio->id }}</span>
                        @if(!empty($folio->scene_location))
                            <span class="text-p">{{ $folio->scene_location }}</span>
                        @endif
                        <span class="text-xs text-muted">
                            (Day {{ $folio->ic_day ?? 1 }} @ {{ $folio->ic_time ?? '0800' }})
                        </span>
                    </div>

                    <div class="flex flex-row flex-wrap items-center gap-sm">
                        <x-button type="button"
                                  variant="ghost"
                                  size="sm"
                                  icon="bi-arrow-left-right"
                                  :tooltip="lexicon('tooltip_Publication_MoveFolio', 'Move this folio to another volume')"
                                  @click="$dispatch('open-move-folio-modal', {{ json_encode([
                                      'id' => $folio->id,
                                      'volume_id' => $volume->id
                                  ]) }})">
                            {{ lexicon('btn_Publication_MoveFolio', 'Relocate') }}
                        </x-button>
                    </div>
                </div>
            @empty
                <x-empty type="collection"
                         :message="lexicon('msg_Publication_NoFoliosInVolume', 'No folios recorded in this volume yet.')" />
            @endforelse
        </div>
    </div>
</div>