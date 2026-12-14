@php
    $navItems = [
        ['route' => 'destinations.index', 'label' => 'Destinations', 'active' => 'destinations.*'],
        ['route' => 'areas.index', 'label' => 'Conservation Areas', 'active' => 'areas.*'],
        ['route' => 'services', 'label' => 'Services', 'active' => 'services'],
        ['route' => 'booking.create', 'label' => 'Book Now', 'active' => 'booking.create'],
        ['route' => 'booking.track', 'label' => 'Track Booking', 'active' => 'booking.track'],
        ['route' => 'booking.payment', 'label' => 'Upload Receipt', 'active' => 'booking.payment*'],
        ['route' => 'grievance.create', 'label' => 'Grievance / Complaints', 'active' => 'grievance.*', 'wide' => true],
        ['route' => 'about', 'label' => 'About', 'active' => 'about', 'wide' => true],
    ];
@endphp
<nav x-data="{ open: false, scrolled: window.scrollY > 24 }"
     x-init="window.addEventListener('scroll', () => { scrolled = window.scrollY > 24 }, { passive: true })"
     @keydown.escape.window="open = false"
     :class="scrolled || open ? 'bg-forest-950/95 backdrop-blur-md shadow-lg shadow-black/10' : 'bg-forest-950'"
     class="fixed inset-x-0 top-0 z-50 transition-[background-color,box-shadow] duration-300"
     aria-label="Main">
    <div class="max-w-7xl 2xl:max-w-[90rem] mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between h-16">

            {{-- Logo --}}
            <a href="{{ route('home') }}" class="flex items-center gap-3 group -ml-1 p-1 rounded-xl shrink-0">
                <x-brand-mark class="w-9 h-9" />
                <span class="leading-tight">
                    <span class="block text-white font-display font-bold text-sm">Borneo Refugia Adventure</span>
                    <span class="block text-forest-300 text-xs">by Yayasan Sabah</span>
                </span>
            </a>

            {{-- Desktop nav --}}
            <ul class="hidden xl:flex items-center gap-0 2xl:gap-1">
                @foreach($navItems as $item)
                    @php($isActive = request()->routeIs($item['active']))
                    <li class="{{ ($item['wide'] ?? false) ? 'hidden 2xl:block' : '' }}">
                        <a href="{{ route($item['route']) }}" @if($isActive) aria-current="page" @endif
                           class="relative inline-flex items-center h-10 px-2 2xl:px-3 rounded-lg text-sm font-medium whitespace-nowrap transition-colors
                                  {{ $isActive ? 'text-white bg-white/10' : 'text-white/75 hover:text-white hover:bg-white/5' }}">
                            {{ $item['label'] }}
                        </a>
                    </li>
                @endforeach
            </ul>

            {{-- Desktop auth --}}
            <div class="hidden xl:flex items-center gap-1.5 2xl:gap-2">
                <a href="{{ route('enquiry.create') }}" @if(request()->routeIs('enquiry.*')) aria-current="page" @endif
                   class="inline-flex items-center gap-1.5 h-10 px-3 2xl:px-4 rounded-lg bg-sand-200 hover:bg-white text-forest-950 text-sm font-semibold whitespace-nowrap transition-colors">
                    <x-icon name="calendar" class="w-4 h-4" /> Plan Your Journey
                </a>
                @auth
                    @if(auth()->user()->canAccessAdminPanel())
                        <a href="{{ route('admin.dashboard') }}" class="inline-flex items-center h-10 px-3.5 bg-earth-700 hover:bg-earth-800 rounded-lg text-white text-sm font-semibold transition-colors">
                            Admin Portal
                        </a>
                    @endif
                    <div x-data="{ userMenu: false }" class="relative" @keydown.escape="userMenu = false">
                        <button type="button" @click="userMenu = !userMenu" :aria-expanded="userMenu" aria-haspopup="menu"
                                class="flex items-center gap-2 h-10 pl-1 pr-2 rounded-lg text-white/80 hover:text-white hover:bg-white/5 text-sm font-medium">
                            <span class="w-8 h-8 bg-forest-600 rounded-full flex items-center justify-center text-white text-xs font-bold" aria-hidden="true">
                                {{ mb_substr(auth()->user()->name, 0, 1) }}
                            </span>
                            <span class="hidden 2xl:block max-w-[10rem] truncate">{{ auth()->user()->name }}</span>
                            <span class="sr-only 2xl:hidden">Account menu</span>
                            <x-icon name="chevron-down" class="w-4 h-4" />
                        </button>
                        <div x-show="userMenu" x-cloak @click.outside="userMenu = false" x-transition.origin.top.right role="menu"
                             class="absolute right-0 mt-2 w-52 bg-white rounded-xl shadow-xl ring-1 ring-black/5 py-1.5 z-50">
                            <a href="{{ route('booking.my-bookings') }}" role="menuitem" class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-forest-50 hover:text-forest-800">
                                <x-icon name="clipboard" class="w-4 h-4" /> My Bookings
                            </a>
                            <a href="{{ route('profile.edit') }}" role="menuitem" class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-forest-50 hover:text-forest-800">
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
                @else
                    <a href="{{ route('login') }}" class="inline-flex items-center h-10 px-3 whitespace-nowrap rounded-lg text-white/80 hover:text-white hover:bg-white/5 text-sm font-medium">Log in</a>
                    <a href="{{ route('register') }}" class="inline-flex items-center h-10 px-4 bg-earth-700 hover:bg-earth-800 text-white text-sm font-semibold rounded-lg transition-colors">
                        Register
                    </a>
                @endauth
            </div>

            {{-- Mobile: book shortcut + menu toggle --}}
            <div class="flex items-center gap-1 xl:hidden">
                @unless(request()->routeIs('enquiry.*'))
                    <a href="{{ route('enquiry.create') }}" class="hidden sm:inline-flex items-center gap-1.5 h-10 px-3.5 rounded-lg bg-sand-200 hover:bg-white text-forest-950 text-sm font-semibold">
                        <x-icon name="calendar" class="w-4 h-4" /> Plan Your Journey
                    </a>
                @endunless
                @unless(request()->routeIs('booking.create'))
                    <a href="{{ route('booking.create') }}" class="inline-flex items-center h-10 px-3.5 rounded-lg bg-earth-700 hover:bg-earth-800 text-white text-sm font-semibold">Book</a>
                @endunless
                <button type="button" @click="open = !open" :aria-expanded="open" aria-controls="mobile-menu"
                        class="-mr-2 w-11 h-11 inline-flex items-center justify-center rounded-lg text-white/85 hover:text-white hover:bg-white/10">
                    <span class="sr-only" x-text="open ? 'Close menu' : 'Open menu'">Open menu</span>
                    <svg aria-hidden="true" class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24">
                        <path x-show="!open" d="M4 7h16M4 12h16M4 17h16"/>
                        <path x-show="open" x-cloak d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
        </div>
    </div>

    {{-- Mobile menu --}}
    <div id="mobile-menu" x-show="open" x-cloak x-collapse class="xl:hidden border-t border-white/10">
        <div class="px-4 pt-3 pb-[max(1.25rem,env(safe-area-inset-bottom))] max-h-[calc(100dvh-4rem)] overflow-y-auto">
            <a href="{{ route('enquiry.create') }}" class="flex items-center justify-center gap-2 min-h-12 mb-2 rounded-xl bg-sand-200 text-forest-950 font-semibold hover:bg-white">
                <x-icon name="calendar" class="w-5 h-5" /> Plan Your Journey
            </a>
            <ul class="space-y-0.5">
                <li>
                    <a href="{{ route('home') }}" @if(request()->routeIs('home')) aria-current="page" @endif
                       class="flex items-center justify-between min-h-12 px-3 rounded-xl text-base font-medium {{ request()->routeIs('home') ? 'bg-white/10 text-white' : 'text-white/80 hover:bg-white/5 hover:text-white' }}">
                        Home <x-icon name="chevron-right" class="w-4 h-4 opacity-50" />
                    </a>
                </li>
                @foreach($navItems as $item)
                    @php($isActive = request()->routeIs($item['active']))
                    <li>
                        <a href="{{ route($item['route']) }}" @if($isActive) aria-current="page" @endif
                           class="flex items-center justify-between min-h-12 px-3 rounded-xl text-base font-medium
                                  {{ $isActive ? 'bg-white/10 text-white' : 'text-white/80 hover:bg-white/5 hover:text-white' }}">
                            {{ $item['label'] }}
                            <x-icon name="chevron-right" class="w-4 h-4 opacity-50" />
                        </a>
                    </li>
                @endforeach
                <li>
                    <a href="{{ route('contact') }}" @if(request()->routeIs('contact')) aria-current="page" @endif
                       class="flex items-center justify-between min-h-12 px-3 rounded-xl text-base font-medium {{ request()->routeIs('contact') ? 'bg-white/10 text-white' : 'text-white/80 hover:bg-white/5 hover:text-white' }}">
                        Contact <x-icon name="chevron-right" class="w-4 h-4 opacity-50" />
                    </a>
                </li>
            </ul>

            <div class="border-t border-white/10 mt-3 pt-4">
                @auth
                    @if(auth()->user()->canAccessAdminPanel())
                        <a href="{{ route('admin.dashboard') }}" class="flex items-center min-h-12 px-3 rounded-xl text-earth-300 font-semibold hover:bg-white/5">Admin Portal</a>
                    @endif
                    <a href="{{ route('booking.my-bookings') }}" class="flex items-center min-h-12 px-3 rounded-xl text-white/80 font-medium hover:bg-white/5 hover:text-white">My Bookings</a>
                    <a href="{{ route('profile.edit') }}" class="flex items-center min-h-12 px-3 rounded-xl text-white/80 font-medium hover:bg-white/5 hover:text-white">Profile</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="flex items-center w-full min-h-12 px-3 rounded-xl text-red-300 font-medium hover:bg-white/5">Log out</button>
                    </form>
                @else
                    <div class="grid grid-cols-2 gap-3">
                        <a href="{{ route('login') }}" class="inline-flex items-center justify-center min-h-12 rounded-xl border border-white/20 text-white font-semibold hover:bg-white/10">Log in</a>
                        <a href="{{ route('register') }}" class="inline-flex items-center justify-center min-h-12 rounded-xl bg-earth-700 hover:bg-earth-800 text-white font-semibold">Register</a>
                    </div>
                @endauth
            </div>
        </div>
    </div>
</nav>
