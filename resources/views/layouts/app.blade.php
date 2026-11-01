<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Yayasan Sabah Conservation') — Booking Portal</title>
    <meta name="description" content="@yield('meta_description', 'Book your conservation experience at Yayasan Sabah\'s pristine conservation areas in Sabah, Borneo.')">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Playfair+Display:wght@400;600;700;800&display=swap" rel="stylesheet">

    <script>document.documentElement.classList.add('js')</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body class="bg-gray-50 min-h-screen flex flex-col" x-data>

    @include('partials.navbar')

    <main class="flex-1">
        @if(session('success'))
            <div x-data="{ show: true }" x-show="show" x-transition
                 class="fixed top-20 right-4 z-50 max-w-sm bg-green-600 text-white px-5 py-3 rounded-xl shadow-xl flex items-center gap-3">
                <svg class="w-5 h-5 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                <span class="text-sm font-medium">{{ session('success') }}</span>
                <button @click="show = false" class="ml-auto text-white/70 hover:text-white">
                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd"/></svg>
                </button>
            </div>
        @endif

        @yield('content')

        {{-- Component usage (<x-app-layout>) from Breeze views such as profile --}}
        @isset($slot)
            @isset($header)
            <div class="bg-forest-950 pt-28 pb-10">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-white [&_h2]:text-white [&_h2]:text-3xl [&_h2]:font-display">
                    {{ $header }}
                </div>
            </div>
            @endisset
            {{ $slot }}
        @endisset
    </main>

    @include('partials.footer')

    @stack('scripts')
</body>
</html>
