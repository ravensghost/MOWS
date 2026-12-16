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
        <td class="font-bold text-p">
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
        <td class="text-sm text-p">
            {{ $slot }}
        </td>
        <td class="text-right">
            <div class="row-actions">
                @if(isset($actions))
                    {{ $actions }}
                @elseif($editClick)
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
        @if(isset($actions))
            <td class="text-right">
                <div class="row-actions">
                    {{ $actions }}
                </div>
            </td>
        @endif
    @endif
</tr>