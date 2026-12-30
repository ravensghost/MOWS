{{-- resources/views/components/page-action.blade.php --}}
@props([
    'type' => 'bar',
    'search' => false,
    'searchId' => 'page-search-input',
    'searchPlaceholder' => null,
    'exportUrl' => null,
    'templateUrl' => null,
    'importClick' => null,
    'paginator' => null,
    'helpSlug' => null,
])

@switch($type)
    @case('pagination')
        <x-page-action.pagination :paginator="$paginator" {{ $attributes }} />
        @break

    @case('context')
        <x-page-action.context {{ $attributes }}>
            @if(isset($filters))
                <x-slot:filters>{{ $filters }}</x-slot:filters>
            @endif
            {{ $slot }}
        </x-page-action.context>
        @break

    @case('bar')
    @default
        <x-page-action.bar
            :search="$search"
            :search-id="$searchId"
            :search-placeholder="$searchPlaceholder"
            :export-url="$exportUrl"
            :template-url="$templateUrl"
            :import-click="$importClick"
            :help-slug="$helpSlug"
            {{ $attributes }}>
            @if(isset($filters))
                <x-slot:filters>{{ $filters }}</x-slot:filters>
            @endif
            {{ $slot }}
        </x-page-action.bar>
@endswitch