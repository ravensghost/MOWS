{{-- resources/views/components/table.blade.php --}}
@props([
    'type' => null,
    'headers' => null,
    'rows' => [],
    'tbodyAttributes' => null,
    'bareBody' => false,
    'label' => null,
    'hint' => null,
    'tooltip' => null,
    'editClick' => null,
    'editTooltip' => null,
    'emptyText' => null,
])

@php
    $resolvedType = $type ?? (($label !== null || $editClick !== null) ? 'config' : 'admin');
@endphp

@switch($resolvedType)
    @case('config')
    @case('configuration-item')
    @case('item')
    @case('row')
        <x-table.config
            :label="$label"
            :hint="$hint"
            :tooltip="$tooltip"
            :edit-click="$editClick"
            :edit-tooltip="$editTooltip"
            {{ $attributes }}>
            {{ $slot }}
        </x-table.config>
        @break

    @case('public')
        <x-table.public
            :headers="$headers"
            :rows="$rows"
            :tbody-attributes="$tbodyAttributes"
            :bare-body="$bareBody"
            :empty-text="$emptyText"
            {{ $attributes }}>
            @if(!is_array($headers) && isset($headers))
                <x-slot:headers>{{ $headers }}</x-slot:headers>
            @endif
            {{ $slot }}
        </x-table.public>
        @break

    @case('admin')
    @case('table')
    @default
        <x-table.admin
            :headers="$headers"
            :rows="$rows"
            :tbody-attributes="$tbodyAttributes"
            :bare-body="$bareBody"
            :empty-text="$emptyText"
            {{ $attributes }}>
            @if(!is_array($headers) && isset($headers))
                <x-slot:headers>{{ $headers }}</x-slot:headers>
            @endif
            {{ $slot }}
        </x-table.admin>
@endswitch