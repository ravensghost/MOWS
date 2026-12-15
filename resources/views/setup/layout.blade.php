{{-- resources/views/setup/layout.blade.php --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'MOWS Engine — Setup Wizard')</title>

    @php
        $themeDir = basename((string) ($selectedTheme ?? 'default'));
    @endphp

<link id="setup-skin-stylesheet" rel="stylesheet" href="{{ asset('skins/' . $themeDir . '/css/theme.css') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-body text-p min-h-screen">
    <main class="w-full max-w-container mx-auto px-container pt-6 pb-4">
        @yield('content')
    </main>
</body>
</html>