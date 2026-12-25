@php
    // Main links (desktop bar and the top of the mobile menu). About and
    // Services sit behind "Conservation" and in the footer. A project's own
    // page belongs to Projects, a conservation area's page to Destinations.
    $area = request()->routeIs('areas.show') ? \App\Models\ConservationArea::firstWhere('slug', request()->route('slug')) : null;
    $onProject = request()->routeIs('areas.index') || ($area && ! $area->is_featured);
    $navItems = [
        ['href' => route('destinations.index'), 'label' => 'Destinations', 'active' => request()->routeIs('destinations.*') || $area?->is_featured],
        ['href' => route('areas.index') . '#projects', 'label' => 'Projects', 'active' => $onProject],
        ['href' => route('about'), 'label' => 'Conservation', 'active' => request()->routeIs('about', 'services')],
    ];
    // "Book now" shows only while this visitor can book online.
    $bookingOpen = ! app(\App\Services\PreLaunch::class)->blocksPublicBooking(auth()->user());
    // "Bookings & help" (a menu on desktop, its own group on mobile).
    $helpItems = [
        ['route' => 'booking.track', 'label' => 'Track Booking', 'active' => 'booking.track', 'icon' => 'search', 'desc' => 'Check the status of your request'],
        ['route' => 'booking.payment', 'label' => 'Upload Receipt', 'active' => 'booking.payment*', 'icon' => 'receipt', 'desc' => 'Send us your payment receipt'],
        ['route' => 'grievance.create', 'label' => 'Grievance / Complaints', 'active' => 'grievance.*', 'icon' => 'chat', 'desc' => 'Tell us about a problem'],
        ['route' => 'contact', 'label' => 'Contact', 'active' => 'contact', 'icon' => 'phone', 'desc' => 'Reach our team'],
    ];
    $helpActive = collect($helpItems)->contains(fn ($i) => request()->routeIs($i['active']));
@endphp
{{--
    Over a dark page top (the homepage hero, or any page top marked data-nav-over)
    the bar starts transparent and taller; once the page scrolls it turns solid
    forest green and settles to its compact height. Pages without such a header
    always get the solid bar.
--}}
<nav x-data="{
         open: false,
         help: false,
         account: false,
         scrolled: window.scrollY > 24,
         over: !!document.querySelector('main [data-nav-over]'),
         get solid() { return this.scrolled || this.open || !this.over; },
     }"
     x-init="window.addEventListener('scroll', () => { scrolled = window.scrollY > 24 }, { passive: true })"
     x-trap.noscroll="open"
     @keydown.escape.window="open = false; help = false; account = false"
     :class="solid ? 'bg-forest-950/95 backdrop-blur-md shadow-lg shadow-black/10' : 'bg-transparent'"
     class="site-nav fixed inset-x-0 top-0 z-50 transition-[background-color,box-shadow] duration-500"
     aria-label="Main">
    {{-- Soft shade so white text stays readable over a bright photo before the bar turns solid --}}
    <div class="absolute inset-x-0 top-0 h-28 bg-gradient-to-b from-forest-950/55 to-transparent pointer-events-none transition-opacity duration-500"
         :class="solid ? 'opacity-0' : 'opacity-100'" aria-hidden="true" x-cloak></div>

    <div class="relative max-w-7xl 2xl:max-w-[90rem] mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between gap-4 transition-[height] duration-500 h-16" :class="solid ? 'h-16' : 'h-16 xl:h-20'">

            {{-- Logo --}}
            <a href="{{ route('home') }}" class="flex items-center gap-3 group -ml-1 p-1 rounded-xl shrink-0">
                <x-brand-mark class="w-9 h-9 transition-transform duration-300 group-hover:scale-105" />
                <span class="leading-tight">
                    <span class="block text-white font-display font-bold text-sm">Borneo Refugia Adventure</span>
                    <span class="block text-forest-300 text-xs">by Yayasan Sabah</span>
                </span>
            </a>

            {{-- Desktop links --}}
            <ul class="hidden xl:flex items-center gap-1 2xl:gap-2">
                @foreach($navItems as $item)
                    @php($isActive = $item['active'])
                    <li>
                        <a href="{{ $item['href'] }}" @if($isActive) aria-current="page" @endif
                           class="nav-item {{ $isActive ? 'is-active' : '' }}">{{ $item['label'] }}</a>
                    </li>
                @endforeach
                <li class="relative" @click.outside="help = false">
                    <button type="button" class="nav-item gap-1 {{ $helpActive ? 'is-active' : '' }}" @click="help = !help"
                            :aria-expanded="help" aria-controls="nav-help" aria-haspopup="true">
                        Bookings &amp; help
                        <x-icon name="chevron-down" class="w-4 h-4 transition-transform duration-300" ::class="help && 'rotate-180'" />
                    </button>
                    <div id="nav-help" x-show="help" x-cloak
                         x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="opacity-0 -translate-y-1"
                         x-transition:leave="transition duration-150 ease-in" x-transition:leave-end="opacity-0 -translate-y-1"
                         class="absolute left-1/2 -translate-x-1/2 top-full mt-3 w-80 rounded-2xl bg-white p-2 shadow-lift ring-1 ring-gray-900/5">
                        <ul>
                            @foreach($helpItems as $item)
                                @php($isActive = request()->routeIs($item['active']))
                                <li>
                                    <a href="{{ route($item['route']) }}" @if($isActive) aria-current="page" @endif
                                       class="group/item flex items-start gap-3 rounded-xl p-3 transition-colors {{ $isActive ? 'bg-forest-50' : 'hover:bg-canvas' }}">
                                        <span class="w-9 h-9 shrink-0 rounded-lg bg-forest-50 ring-1 ring-forest-100 text-forest-700 flex items-center justify-center transition-colors group-hover/item:bg-forest-800 group-hover/item:text-white">
                                            <x-icon :name="$item['icon']" class="w-4.5 h-4.5" />
                                        </span>
                                        <span>
                                            <span class="block text-sm font-semibold text-gray-900">{{ $item['label'] }}</span>
                                            <span class="block text-xs text-gray-500 mt-0.5">{{ $item['desc'] }}</span>
                                        </span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </li>
            </ul>

            {{-- Desktop calls to action + account --}}
            <div class="hidden xl:flex items-center gap-2">
                <a href="{{ route('enquiry.create') }}" @if(request()->routeIs('enquiry.*')) aria-current="page" @endif
                   class="nav-cta inline-flex items-center gap-1.5 h-10 px-4 rounded-full {{ $bookingOpen ? 'bg-sand-200 hover:bg-white text-forest-950' : 'bg-earth-700 hover:bg-earth-800 text-white' }} text-sm font-semibold whitespace-nowrap">
                    <x-icon name="calendar" class="w-4 h-4" /> Plan your journey
                </a>
                @if($bookingOpen)
                <a href="{{ route('booking.create') }}" @if(request()->routeIs('booking.create')) aria-current="page" @endif
                   class="nav-cta inline-flex items-center h-10 px-4 rounded-full bg-earth-700 hover:bg-earth-800 text-white text-sm font-semibold whitespace-nowrap">
                    Book now
                </a>
                @endif
                @auth
                    <x-user-menu theme="dark" />
                @else
                    <div class="relative" @click.outside="account = false">
                        <button type="button" @click="account = !account" :aria-expanded="account" aria-controls="nav-account"
                                class="w-10 h-10 inline-flex items-center justify-center rounded-full text-white/85 ring-1 ring-white/25 hover:bg-white/10 hover:text-white transition-colors">
                            <x-icon name="user" class="w-5 h-5" label="Account" />
                        </button>
                        <div id="nav-account" x-show="account" x-cloak
                             x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="opacity-0 -translate-y-1"
                             class="absolute right-0 top-full mt-3 w-56 rounded-2xl bg-white p-2 shadow-lift ring-1 ring-gray-900/5">
                            <a href="{{ route('login') }}" class="flex items-center min-h-11 px-3 rounded-xl text-sm font-semibold text-gray-900 hover:bg-canvas">Log in</a>
                            <a href="{{ route('register') }}" class="flex items-center min-h-11 px-3 rounded-xl text-sm font-medium text-gray-700 hover:bg-canvas">Register</a>
                            <p class="px-3 pt-1 pb-2 text-xs text-gray-500">An account keeps your bookings in one place. You can also book without one.</p>
                        </div>
                    </div>
                @endauth
            </div>

            {{-- Mobile: book shortcut + menu toggle --}}
            <div class="flex items-center gap-1 xl:hidden">
                @unless(request()->routeIs('enquiry.*'))
                    <a href="{{ route('enquiry.create') }}" class="{{ $bookingOpen ? 'hidden sm:inline-flex bg-sand-200 hover:bg-white text-forest-950' : 'inline-flex bg-earth-700 hover:bg-earth-800 text-white' }} items-center gap-1.5 h-10 px-3.5 rounded-full text-sm font-semibold whitespace-nowrap">
                        <x-icon name="calendar" class="w-4 h-4 hidden sm:block" />
                        <span aria-hidden="true" class="sm:hidden">Plan</span><span class="sr-only sm:not-sr-only">Plan your journey</span>
                    </a>
                @endunless
                @unless(! $bookingOpen || request()->routeIs('booking.create'))
                    <a href="{{ route('booking.create') }}" class="inline-flex items-center h-10 px-4 rounded-full bg-earth-700 hover:bg-earth-800 text-white text-sm font-semibold">Book</a>
                @endunless
                <button type="button" @click="open = !open" :aria-expanded="open" aria-controls="mobile-menu"
                        class="-mr-2 w-11 h-11 inline-flex items-center justify-center rounded-full text-white/85 hover:text-white hover:bg-white/10">
                    <span class="sr-only" x-text="open ? 'Close menu' : 'Open menu'">Open menu</span>
                    <span class="nav-burger" :class="open && 'is-open'" aria-hidden="true"><span></span><span></span><span></span></span>
                </button>
            </div>
        </div>
    </div>

    {{-- Mobile menu: full height, larger links, grouped --}}
    <div id="mobile-menu" x-show="open" x-cloak
         x-transition:enter="transition duration-300 ease-out" x-transition:enter-start="opacity-0 -translate-y-2"
         x-transition:leave="transition duration-200 ease-in" x-transition:leave-end="opacity-0"
         class="xl:hidden relative border-t border-white/10 h-[calc(100dvh-4rem)] overflow-y-auto bg-forest-950">
        <div class="px-5 sm:px-6 pt-4 pb-[max(1.5rem,env(safe-area-inset-bottom))] min-h-full flex flex-col">
            <ul>
                @foreach([['href' => route('home'), 'label' => 'Home', 'active' => request()->routeIs('home')], ...$navItems] as $item)
                    @php($isActive = $item['active'])
                    <li class="mobile-nav-row border-b border-white/10" style="--i: {{ $loop->index }}">
                        <a href="{{ $item['href'] }}" @click="open = false" @if($isActive) aria-current="page" @endif
                           class="mobile-nav-link flex items-center justify-between min-h-14 font-display text-2xl {{ $isActive ? 'text-sand-300' : 'text-white hover:text-sand-200' }}">
                            {{ $item['label'] }}
                            <x-icon name="arrow-right" class="w-5 h-5 {{ $isActive ? 'opacity-100' : 'opacity-40' }}" />
                        </a>
                    </li>
                @endforeach
            </ul>

            <p class="mt-7 text-[11px] font-semibold uppercase tracking-[0.18em] text-forest-300">Bookings &amp; help</p>
            <ul class="mt-2 grid grid-cols-2 gap-2">
                @if($bookingOpen)
                <li class="col-span-2">
                    <a href="{{ route('booking.create') }}" @if(request()->routeIs('booking.create')) aria-current="page" @endif
                       class="flex items-center gap-3 min-h-12 px-3 rounded-xl text-sm font-medium {{ request()->routeIs('booking.create') ? 'bg-white/10 text-white' : 'text-white/80 bg-white/[0.04] hover:bg-white/10 hover:text-white' }}">
                        <x-icon name="calendar" class="w-4.5 h-4.5 text-sand-300" /> Book now
                    </a>
                </li>
                @endif
                @foreach($helpItems as $item)
                    @php($isActive = request()->routeIs($item['active']))
                    <li>
                        <a href="{{ route($item['route']) }}" @if($isActive) aria-current="page" @endif
                           class="flex items-center gap-3 min-h-12 h-full px-3 py-2 rounded-xl text-sm font-medium {{ $isActive ? 'bg-white/10 text-white' : 'text-white/80 bg-white/[0.04] hover:bg-white/10 hover:text-white' }}">
                            <x-icon :name="$item['icon']" class="w-4.5 h-4.5 text-sand-300" /> {{ $item['label'] }}
                        </a>
                    </li>
                @endforeach
            </ul>

            <div class="mt-auto pt-8">
                <a href="{{ route('enquiry.create') }}" class="flex items-center justify-center gap-2 min-h-12 rounded-full bg-sand-200 text-forest-950 font-semibold hover:bg-white">
                    <x-icon name="calendar" class="w-5 h-5" /> Plan your journey
                </a>
                <div class="border-t border-white/10 mt-5 pt-4">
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
                            <a href="{{ route('login') }}" class="inline-flex items-center justify-center min-h-12 rounded-full border border-white/20 text-white font-semibold hover:bg-white/10">Log in</a>
                            <a href="{{ route('register') }}" class="inline-flex items-center justify-center min-h-12 rounded-full bg-earth-700 hover:bg-earth-800 text-white font-semibold">Register</a>
                        </div>
                    @endauth
                </div>
            </div>
        </div>
    </div>
</nav>
