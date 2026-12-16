{{-- resources/views/components/table/row.blade.php --}}
@props([
    'label' => null,
    'hint' => null,
    'tooltip' => null,
    'editClick' => null,
    'editTooltip' => null,
])

@php
    $tooltipText = $editTooltip ?? lexicon('tooltip_setting_EditSetting', 'Modify this setting');
@endphp

<tr {{ $attributes->merge(['class' => 'border-b-table-row hover-bg-panel-hover transition-colors']) }}>
    @if($label !== null)
        <td class="p-4 font-bold text-p">
            <span class="block"
                  @if($tooltip)
                      x-tooltip="'{{ addslashes($tooltip) }}'"
                      title="{{ $tooltip }}"
                      aria-label="{{ $tooltip }}"
                  @endif>{{ $label }}</span>
            @if($hint)
                <span class="block text-xs text-muted">{{ $hint }}</span>
            @endif
        </td>
        <td class="p-4 text-sm text-p">
            {{ $slot }}
        </td>
        <td class="p-4 text-right">
            <div class="flex flex-row flex-wrap items-center justify-end gap-sm">
                @if($editClick)
                    <x-button type="button"
                              variant="ghost"
                              size="sm"
                              icon="bi-pencil"
                              :tooltip="$tooltipText"
                              @click="{!! $editClick !!}">
                        {{ lexicon('btn_common_Edit', 'Edit') }}
                    </x-button>
                @endif
            </div>
        </td>
    @else
        {{ $slot }}
    @endif
</tr>