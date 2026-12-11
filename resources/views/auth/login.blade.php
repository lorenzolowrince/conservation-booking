<x-guest-layout>
    <div class="mb-7">
        <h1 class="text-3xl font-display font-semibold text-gray-900">Welcome back</h1>
        <p class="text-gray-600 mt-1.5">Log in to manage your bookings.</p>
    </div>

    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}">
        @csrf

        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Password -->
        <div class="mt-4">
            <x-input-label for="password" :value="__('Password')" />

            <x-text-input id="password" class="block mt-1 w-full"
                            type="password"
                            name="password"
                            required autocomplete="current-password" />

            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Remember Me -->
        <div class="block mt-4">
            <label for="remember_me" class="inline-flex items-center">
                <input id="remember_me" type="checkbox" class="w-5 h-5 rounded border-gray-300 text-forest-700 shadow-sm focus:ring-forest-600" name="remember">
                <span class="ms-2 text-sm text-gray-600">{{ __('Remember me') }}</span>
            </label>
        </div>

        <x-primary-button class="w-full mt-6 py-3.5">
            {{ __('Log in') }}
        </x-primary-button>

        <div class="flex flex-wrap items-center justify-between gap-3 mt-5">
            @if (Route::has('password.request'))
                <a class="underline underline-offset-4 text-sm text-gray-600 hover:text-forest-800 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-forest-600" href="{{ route('password.request') }}">
                    {{ __('Forgot your password?') }}
                </a>
            @endif

            @if (Route::has('register'))
                <a href="{{ route('register') }}" class="btn-tertiary text-sm">Create an account <x-icon name="arrow-right" class="w-4 h-4" /></a>
            @endif
        </div>
    </form>
</x-guest-layout>
