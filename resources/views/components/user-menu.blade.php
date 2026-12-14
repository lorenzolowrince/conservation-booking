{{--
    The signed-in person's account menu, top right of every page: the public
    navigation bar (dark) and the admin top bar (light).

    <x-user-menu theme="dark" />    public site: links to the Admin Portal
    <x-user-menu theme="light" />   admin panel: links to the public site
--}}
@props(['theme' => 'dark'])

@php
    $user = auth()->user();
    $inAdmin = request()->routeIs('admin.*');
    $dark = $theme === 'dark';
    $firstName = \Illuminate\Support\Str::of($user->name)->before(' ')->limit(14, '…');
    $item = 'flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-forest-50 hover:text-forest-800';
@endphp

<div x-data="{ open: false }" class="relative" @keydown.escape="open = false; $refs.button.focus()" @click.outside="open = false">
    <button type="button" x-ref="button" @click="open = !open" :aria-expanded="open.toString()" aria-haspopup="menu"
            class="flex items-center gap-2 h-10 pl-1 pr-2 rounded-lg text-sm font-medium transition-colors
                   {{ $dark ? 'text-white/85 hover:text-white hover:bg-white/5' : 'text-gray-700 hover:text-gray-900 hover:bg-gray-100' }}">
        <span class="w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold shrink-0 {{ $dark ? 'bg-forest-600 text-white' : 'bg-forest-700 text-white' }}" aria-hidden="true">
            {{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}
        </span>
        <span class="hidden {{ $dark ? '2xl:block' : 'sm:block' }} max-w-[8rem] truncate">{{ $firstName }}</span>
        <span class="sr-only">Account menu for {{ $user->name }}</span>
        <x-icon name="chevron-down" class="w-4 h-4 opacity-70" />
    </button>

    <div x-show="open" x-cloak x-transition.origin.top.right role="menu"
         class="absolute right-0 mt-2 w-64 bg-white rounded-xl shadow-xl ring-1 ring-black/5 py-1.5 z-[60]">
        <div class="px-4 py-2.5 border-b border-gray-100 mb-1.5">
            <p class="text-sm font-semibold text-gray-900 truncate">{{ $user->name }}</p>
            <p class="text-xs text-gray-500 truncate">{{ $user->email }}</p>
            @if($user->canAccessAdminPanel())
                <p class="text-[11px] font-semibold uppercase tracking-wide text-forest-700 mt-1">{{ $user->roleLabel() }}</p>
            @endif
        </div>

        @if($user->canAccessAdminPanel())
            @if($inAdmin)
                <a href="{{ route('home') }}" role="menuitem" class="{{ $item }}">
                    <x-icon name="globe" class="w-4 h-4" /> View Public Site
                </a>
            @else
                <a href="{{ route('admin.dashboard') }}" role="menuitem" class="{{ $item }} font-semibold text-earth-800">
                    <x-icon name="shield" class="w-4 h-4" /> Admin Portal
                </a>
            @endif
        @endif
        <a href="{{ route('booking.my-bookings') }}" role="menuitem" class="{{ $item }}">
            <x-icon name="clipboard" class="w-4 h-4" /> My Bookings
        </a>
        <a href="{{ route('profile.edit') }}" role="menuitem" class="{{ $item }}">
            <x-icon name="user" class="w-4 h-4" /> Profile
        </a>
        <div class="border-t border-gray-100 my-1.5"></div>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" role="menuitem" class="flex items-center gap-2.5 w-full px-4 py-2.5 text-sm text-red-700 hover:bg-red-50">
                <x-icon name="arrow-right" class="w-4 h-4" /> Log Out
            </button>
        </form>
    </div>
</div>
