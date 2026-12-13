<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <link rel="icon" href="/favicon.ico?v=2" sizes="any">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png?v=2">
        <title>{{ config('app.name', 'Yayasan Sabah Conservation') }} — Account</title>
        <meta name="description" content="Sign in or create an account to manage your Yayasan Sabah conservation area bookings.">
        <meta name="theme-color" content="#0e1c13">
        <script>document.documentElement.classList.add('js')</script>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-gray-900 antialiased bg-forest-950">
        <div class="relative isolate min-h-svh flex flex-col items-center justify-center overflow-hidden px-5 pt-10 pb-32 sm:pb-40">
            <div class="absolute inset-0 -z-10 bg-[radial-gradient(60%_60%_at_85%_5%,rgb(192_117_57/0.22),transparent_62%),radial-gradient(55%_55%_at_5%_15%,rgb(75_119_85/0.28),transparent_65%)]" aria-hidden="true"></div>
            <x-ridges to="#1a2f21" class="absolute -z-10 inset-x-0 bottom-0 w-full h-32 sm:h-44" />

            <a href="{{ route('home') }}" class="inline-flex items-center gap-3 mb-8 rounded-xl">
                <x-brand-mark class="w-11 h-11" />
                <span class="text-left leading-tight">
                    <span class="block text-white font-display font-semibold text-xl">Borneo Refugia Adventure</span>
                    <span class="block text-forest-300 text-sm">Conservation Booking Portal</span>
                </span>
            </a>

            <main class="w-full max-w-md bg-white rounded-3xl shadow-lift ring-1 ring-black/5 px-5 py-7 sm:px-9 sm:py-9">
                {{ $slot }}
            </main>

            <p class="mt-6 text-forest-200 text-sm">
                <a href="{{ route('home') }}" class="inline-flex items-center gap-1.5 min-h-11 px-2 hover:text-white transition-colors">
                    <x-icon name="arrow-left" class="w-4 h-4" /> Back to main site
                </a>
            </p>
        </div>
    </body>
</html>
