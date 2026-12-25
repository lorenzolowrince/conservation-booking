<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" href="/favicon.ico?v=3" sizes="any">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png?v=3">
    <title>@yield('title', 'Borneo Refugia Adventure') — Booking Portal</title>
    @php
        $metaDescription = trim($__env->yieldContent('meta_description'))
            ?: "Book your conservation experience at Yayasan Sabah's pristine conservation areas in Sabah, Borneo.";
    @endphp
    <meta name="description" content="{{ $metaDescription }}">
    <meta name="theme-color" content="#052e16">
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Borneo Refugia Adventure">
    <meta property="og:title" content="@yield('title', 'Borneo Refugia Adventure')">
    <meta property="og:description" content="{{ $metaDescription }}">
    <meta property="og:url" content="{{ url()->current() }}">
    @hasSection('og_image')
        <meta property="og:image" content="@yield('og_image')">
        <meta name="twitter:card" content="summary_large_image">
    @else
        <meta name="twitter:card" content="summary">
    @endif

    <script>document.documentElement.classList.add('js')</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
    @if(config('visits.enabled') && ! auth()->user()?->canAccessAdminPanel())
    <script defer src="/v.js?v=1"></script>
    @endif
</head>
<body class="bg-canvas min-h-screen flex flex-col" x-data>

    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[60] focus:bg-white focus:text-forest-900 focus:px-4 focus:py-2.5 focus:rounded-xl focus:shadow-lift focus:font-semibold">Skip to content</a>

    @include('partials.navbar')

    <main id="main" class="flex-1" tabindex="-1" data-busy-forms>
        @if(session('success'))
            <div x-data="{ show: true }" x-show="show" x-transition
                 role="status" class="fixed top-20 left-4 right-4 sm:left-auto z-50 sm:max-w-sm bg-forest-700 text-white px-5 py-3 rounded-xl shadow-xl flex items-center gap-3">
                <svg class="w-5 h-5 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                <span class="text-sm font-medium">{{ session('success') }}</span>
                <button type="button" @click="show = false" aria-label="Dismiss message" class="ml-auto -mr-2 p-2 rounded-lg text-white/80 hover:text-white hover:bg-white/10">
                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd"/></svg>
                </button>
            </div>
        @endif

        @yield('content')

        {{-- Component usage (<x-app-layout>) from Breeze views such as profile --}}
        @isset($slot)
            @isset($header)
            <div class="bg-forest-950 pt-28 pb-10" data-nav-over>
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-white [&_h2]:text-white [&_h2]:text-3xl [&_h2]:font-display">
                    {{ $header }}
                </div>
            </div>
            @endisset
            {{ $slot }}
        @endisset
    </main>

    @include('partials.footer')

    @include('partials.system-status-banner', ['audience' => 'public'])
    @include('partials.prelaunch-banner')
    @include('partials.back-to-top')

    @stack('scripts')
</body>
</html>
