<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" href="/favicon.ico?v=3" sizes="any">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png?v=3">
    <title>@yield('title', 'Admin') — Borneo Refugia Adventure Admin</title>
    <script>
        document.documentElement.classList.add('js');
        // Admin menu shrunk to icons, remembered per browser; set before paint so the page doesn't jump.
        try { if (localStorage.getItem('adminSidebarCollapsed') === '1') document.documentElement.classList.add('sidebar-collapsed'); } catch (e) {}
        // Menu sections closed by this person, remembered per browser (see the nav below).
        try { window.adminNavClosed = JSON.parse(localStorage.getItem('adminNavClosed') || '[]'); } catch (e) { window.adminNavClosed = []; }
        window.adminNavToggle = function (button) {
            var section = button.closest('.nav-sec'), key = section.dataset.section;
            var closed = section.classList.toggle('nav-closed');
            button.setAttribute('aria-expanded', closed ? 'false' : 'true');
            window.adminNavClosed = window.adminNavClosed.filter(function (k) { return k !== key; });
            if (closed) window.adminNavClosed.push(key);
            try { localStorage.setItem('adminNavClosed', JSON.stringify(window.adminNavClosed)); } catch (e) {}
        };
    </script>
    <style>
        /* A closed menu section hides its links, except in the icon-only menu, which has no headings to reopen them. */
        @media (max-width: 1023.98px) { .nav-sec.nav-closed .nav-sec-items { display: none; } }
        @media (min-width: 1024px) { html:not(.sidebar-collapsed) .nav-sec.nav-closed .nav-sec-items { display: none; } }
        .nav-sec.nav-closed .nav-sec-chevron { transform: rotate(-90deg); }
    </style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body class="h-full bg-gray-100 font-sans" x-data="{
          sidebarOpen: false,
          collapsed: document.documentElement.classList.contains('sidebar-collapsed'),
          toggleCollapsed() {
              this.collapsed = !this.collapsed;
              document.documentElement.classList.toggle('sidebar-collapsed', this.collapsed);
              try { localStorage.setItem('adminSidebarCollapsed', this.collapsed ? '1' : '0'); } catch (e) {}
          },
      }" @keydown.escape.window="sidebarOpen = false">

    {{-- min-h-full, not h-full: a wrapper fixed at one screen high would let the sticky header scroll away on long pages. --}}
    <div class="flex min-h-full">
        {{-- Sidebar --}}
        <aside id="admin-sidebar" class="w-64 lg:collapsed:w-[4.5rem] bg-forest-950 text-white flex flex-col fixed inset-y-0 left-0 z-50 -translate-x-full lg:translate-x-0 transition-[transform,width] duration-200 motion-reduce:transition-none"
               :class="{ 'translate-x-0!': sidebarOpen }">
            {{-- Logo --}}
            <a href="{{ \App\Support\Workspace::home(auth()->user()) }}" class="h-16 flex items-center gap-3 px-5 lg:collapsed:px-0 lg:collapsed:justify-center border-b border-forest-900">
                <x-brand-mark class="w-8 h-8 shrink-0" />
                <div class="min-w-0 lg:collapsed:hidden">
                    <div class="text-white font-display font-semibold text-sm leading-tight">Borneo Refugia Adventure</div>
                    <div class="text-forest-300 text-xs">Admin Portal</div>
                </div>
            </a>

            {{-- Nav --}}
            <nav id="admin-nav" class="flex-1 px-3 lg:collapsed:px-2 py-4 space-y-1 overflow-y-auto overflow-x-hidden">
                @php
                    // Each link shows only with its permission (in at least one area).
                    $navItems = [
                        ['route' => 'admin.workspace', 'match' => ['admin.workspace', 'admin.areas.dashboard'], 'can' => 'areas.view', 'label' => 'My Area Workspace', 'icon' => 'M4 5a1 1 0 011-1h4a1 1 0 011 1v5a1 1 0 01-1 1H5a1 1 0 01-1-1V5zm10 0a1 1 0 011-1h4a1 1 0 011 1v2a1 1 0 01-1 1h-4a1 1 0 01-1-1V5zM4 15a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1v-4zm10-3a1 1 0 011-1h4a1 1 0 011 1v7a1 1 0 01-1 1h-4a1 1 0 01-1-1v-7z'],
                        ['route' => 'admin.dashboard', 'match' => 'admin.dashboard', 'label' => 'Dashboard Overview', 'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
                        ['route' => 'admin.areas.index', 'match' => 'admin.areas.*', 'can' => 'areas.view', 'label' => 'Conservation Areas', 'icon' => 'M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z'],
                        ['route' => 'admin.destination-photos.index', 'match' => 'admin.destination-photos.*', 'can' => 'galleries.view', 'global' => true, 'label' => 'Destination Photos', 'icon' => 'M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z'],
                        ['route' => 'admin.accommodation-types.index', 'match' => 'admin.accommodation-types.*', 'can' => 'accommodation.view', 'label' => 'Accommodation', 'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3v-6a1 1 0 011-1h2a1 1 0 011 1v6h3a1 1 0 001-1V10m-9 3h4'],
                        ['route' => 'admin.rooms.overview', 'match' => ['admin.rooms.*'], 'can' => 'units.view', 'label' => 'Rooms / Units', 'icon' => 'M4 6h16M4 10h16M4 14h16M4 18h16'],
                        ['route' => 'admin.packages.index', 'match' => 'admin.packages.*', 'can' => 'packages.view', 'label' => 'Packages & Experiences', 'icon' => 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4'],
                        ['route' => 'admin.activities.index', 'match' => 'admin.activities.*', 'can' => 'activities.view', 'label' => 'Activities', 'icon' => 'M13 10V3L4 14h7v7l9-11h-7z'],
                        ['route' => 'rates', 'group' => 'rates'],
                        ['route' => 'admin.bookings.index', 'match' => 'admin.bookings.*', 'can' => 'bookings.view', 'label' => 'Bookings & Reservations', 'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2'],
                        ['route' => 'admin.enquiries.index', 'match' => 'admin.enquiries.*', 'can' => 'enquiries.view', 'label' => 'Enquiries', 'count' => 'enquiries', 'icon' => 'M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z'],
                        ['route' => 'admin.grievances.index', 'match' => 'admin.grievances.*', 'can' => 'grievances.view', 'label' => 'Grievance / Complaints', 'count' => 'grievances', 'icon' => 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z'],
                        ['route' => 'admin.availability-calendar', 'match' => 'admin.availability-calendar*', 'can' => 'availability.view', 'label' => 'Availability Calendar', 'icon' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
                        ['route' => 'admin.blocked-dates.index', 'match' => 'admin.blocked-dates.*', 'can' => 'availability.view', 'label' => 'Blocked Dates', 'icon' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
                        ['route' => 'admin.payments.index', 'match' => 'admin.payments.*', 'can' => 'payments.view', 'label' => 'Payments', 'icon' => 'M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z'],
                        ['route' => 'admin.reports.index', 'match' => 'admin.reports.*', 'can' => 'reports.view', 'label' => 'Reports & Analytics', 'icon' => 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z'],
                        ['route' => 'admin.visits.index', 'match' => 'admin.visits.*', 'can' => 'visits.view', 'label' => 'Website Visits', 'icon' => 'M15 12a3 3 0 11-6 0 3 3 0 016 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z'],
                        ['route' => 'admin.occupancy.index', 'match' => 'admin.occupancy.*', 'can' => 'reports.view', 'label' => 'Occupancy & Forecasting', 'icon' => 'M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z'],
                        ['route' => 'admin.users.index', 'match' => 'admin.users.*', 'can' => 'users.view', 'label' => 'Users', 'icon' => 'M17 20h5v-2a4 4 0 00-3-3.87M9 20H4v-2a4 4 0 013-3.87m6-8.13a4 4 0 110 8 4 4 0 010-8zm6 8a4 4 0 10-8 0'],
                        ['route' => 'admin.access-matrix', 'match' => 'admin.access-matrix*', 'can' => 'users.view', 'label' => 'Roles & Access', 'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
                        ['route' => 'admin.area-access', 'match' => 'admin.area-access*', 'can' => 'users.view', 'label' => 'Area Access', 'icon' => 'M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z'],
                        ['route' => 'admin.activity-log.index', 'match' => 'admin.activity-log.*', 'can' => 'audit.view', 'label' => 'Audit Log', 'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4'],
                        ['route' => 'admin.system-status.index', 'match' => 'admin.system-status.*', 'can' => 'settings.view', 'label' => 'System Status', 'icon' => 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z'],
                        ['route' => 'admin.changelog.index', 'match' => 'admin.changelog.*', 'can' => 'changelog.view', 'label' => 'System Changelog', 'icon' => 'M12 8v4l3 3M3.05 11a9 9 0 11.5 4m-.5 5v-5h5'],
                        ['route' => 'admin.backup.index', 'match' => 'admin.backup.*', 'can' => 'settings.view', 'label' => 'Backup', 'icon' => 'M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4'],
                    ];
                    // People limited to their own areas do not see pages about places outside any area.
                    $wsLimited = \App\Support\Workspace::limited(auth()->user());
                    $navItems = collect($navItems)->filter(fn ($i) => isset($i['group'])
                        ? (auth()->user()->can('rates.view') || auth()->user()->can('quotations.view'))
                        : ((empty($i['can']) || auth()->user()->can($i['can'])) && ! (($i['global'] ?? false) && $wsLimited)))
                        ->keyBy('route');

                    // Menu sections, most used first. A section shows only if one of its links does.
                    $navSections = [
                        null => ['admin.dashboard', 'admin.workspace'],
                        'Bookings' => ['admin.bookings.index', 'admin.availability-calendar', 'admin.blocked-dates.index', 'admin.payments.index'],
                        'Guest Messages' => ['admin.enquiries.index', 'admin.grievances.index'],
                        'Areas & Products' => ['admin.areas.index', 'admin.destination-photos.index', 'admin.accommodation-types.index', 'admin.rooms.overview', 'admin.packages.index', 'admin.activities.index', 'rates'],
                        'Reports' => ['admin.reports.index', 'admin.occupancy.index', 'admin.visits.index'],
                        'Users & Access' => ['admin.users.index', 'admin.access-matrix', 'admin.area-access', 'admin.activity-log.index'],
                        'System' => ['admin.system-status.index', 'admin.changelog.index', 'admin.backup.index'],
                    ];
                @endphp

                @foreach($navSections as $sectionLabel => $sectionRoutes)
                @php
                    $sectionItems = collect($sectionRoutes)->map(fn ($r) => $navItems->get($r))->filter();
                    $sectionKey = \Illuminate\Support\Str::slug($sectionLabel ?: 'main');
                    // The section holding the current page always starts open.
                    $sectionActive = $sectionItems->contains(fn ($i) => isset($i['group']) ? request()->routeIs('admin.rates.*') : request()->routeIs($i['match']));
                @endphp
                @if($sectionItems->isNotEmpty())
                <div class="nav-sec space-y-1" data-section="{{ $sectionKey }}">
                @if($sectionLabel)
                <button type="button" onclick="adminNavToggle(this)" aria-expanded="true" aria-controls="nav-sec-{{ $sectionKey }}"
                        class="w-full flex items-center justify-between gap-2 mt-3 px-3 py-1.5 rounded-lg text-[11px] font-semibold uppercase tracking-[0.12em] text-forest-400 hover:text-white hover:bg-forest-900 transition-colors lg:collapsed:hidden">
                    <span>{{ $sectionLabel }}</span>
                    <svg class="nav-sec-chevron w-3.5 h-3.5 shrink-0 transition-transform motion-reduce:transition-none" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div class="hidden lg:collapsed:block mx-2 my-2 border-t border-forest-800" aria-hidden="true"></div>
                @endif
                <div id="nav-sec-{{ $sectionKey }}" class="nav-sec-items space-y-1">
                @foreach($sectionItems as $item)
                @if(isset($item['group']))
                @php
                    $rateItems = [
                        ['route' => 'admin.rates.cards.index', 'match' => 'admin.rates.cards.*', 'label' => 'Rate Cards'],
                        ['route' => 'admin.rates.booking-types.index', 'match' => 'admin.rates.booking-types.*', 'label' => 'Booking Types'],
                        ['route' => 'admin.rates.charges.edit', 'match' => 'admin.rates.charges.*', 'label' => 'Charges & Tax'],
                        ['route' => 'admin.rates.day-visit.index', 'match' => 'admin.rates.day-visit.*', 'label' => 'Day Visit Rates'],
                        ['route' => 'admin.rates.package-rates.index', 'match' => 'admin.rates.package-rates.*', 'label' => 'Package Item Rates'],
                        ['route' => 'admin.rates.package-formula.index', 'match' => 'admin.rates.package-formula.*', 'label' => 'Package Formula'],
                        ['route' => 'admin.rates.package-prices.index', 'match' => 'admin.rates.package-prices.*', 'label' => 'Package Prices'],
                        ['route' => 'admin.rates.add-ons.index', 'match' => 'admin.rates.add-ons.*', 'label' => 'Add-ons'],
                        ['route' => 'admin.rates.customised.index', 'match' => 'admin.rates.customised.*', 'label' => 'Customised Tour Rates'],
                        ['route' => 'admin.rates.quotations.index', 'match' => 'admin.rates.quotations.*', 'label' => 'Quotations', 'can' => 'quotations.view'],
                    ];
                    $rateItems = array_filter($rateItems, fn ($i) => auth()->user()->can($i['can'] ?? 'rates.view'));
                    $ratesOpen = request()->routeIs('admin.rates.*');
                @endphp
                <div x-data="{ open: {{ $ratesOpen ? 'true' : 'false' }} }">
                    <button type="button" title="Visitor Rates"
                            @click="if (collapsed && window.matchMedia('(min-width: 1024px)').matches) { toggleCollapsed(); open = true } else { open = !open }"
                            :aria-expanded="open.toString()" aria-controls="nav-rates"
                            class="w-full flex items-center gap-3 px-3 lg:collapsed:justify-center py-2.5 rounded-xl text-sm font-medium transition-colors {{ $ratesOpen ? 'text-white' : 'text-forest-300 hover:bg-forest-900 hover:text-white' }}">
                        <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5a1.99 1.99 0 011.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                        <span class="flex-1 text-left lg:collapsed:sr-only">Visitor Rates</span>
                        <svg class="w-4 h-4 shrink-0 transition-transform lg:collapsed:hidden" :class="open && 'rotate-90'" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                    </button>
                    <div id="nav-rates" x-show="open" @if(!$ratesOpen) x-cloak @endif class="mt-1 ml-5 pl-3 border-l border-forest-800 space-y-0.5 lg:collapsed:hidden">
                        @foreach($rateItems as $rateItem)
                        <a href="{{ route($rateItem['route']) }}"
                           @if(request()->routeIs($rateItem['match'])) aria-current="page" @endif
                           class="block px-3 py-1.5 rounded-lg text-[13px] transition-colors {{ request()->routeIs($rateItem['match']) ? 'bg-forest-800 text-white font-medium' : 'text-forest-300 hover:bg-forest-900 hover:text-white' }}">
                            {{ $rateItem['label'] }}
                        </a>
                        @endforeach
                    </div>
                </div>
                @else
                @php $active = request()->routeIs($item['match']) && ! (($item['route'] ?? '') === 'admin.areas.index' && request()->routeIs('admin.areas.dashboard')); @endphp
                <a href="{{ route($item['route']) }}" @if($active) aria-current="page" @endif title="{{ $item['label'] }}"
                   class="relative flex items-center gap-3 px-3 lg:collapsed:justify-center py-2.5 rounded-xl text-sm font-medium transition-colors
                          {{ $active ? 'bg-forest-800 text-white' : 'text-forest-300 hover:bg-forest-900 hover:text-white' }}">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/></svg>
                    <span class="lg:collapsed:sr-only">{{ $item['label'] }}</span>
                    @if(($item['count'] ?? null) === 'enquiries' && ($newEnquiries = \App\Models\Enquiry::where('status', \App\Models\Enquiry::STATUS_NEW)->count()))
                        <span class="ml-auto rounded-full bg-earth-600 text-white text-[11px] font-semibold px-2 py-0.5 tabular-nums lg:collapsed:absolute lg:collapsed:top-0.5 lg:collapsed:right-0.5 lg:collapsed:text-[10px] lg:collapsed:px-1.5 lg:collapsed:py-0">{{ $newEnquiries }}<span class="sr-only"> new</span></span>
                    @endif
                    @if(($item['count'] ?? null) === 'grievances' && ($newGrievances = \App\Models\Grievance::visibleTo(auth()->user())->where('status', \App\Models\Grievance::SUBMITTED)->count()))
                        <span class="ml-auto rounded-full bg-earth-600 text-white text-[11px] font-semibold px-2 py-0.5 tabular-nums lg:collapsed:absolute lg:collapsed:top-0.5 lg:collapsed:right-0.5 lg:collapsed:text-[10px] lg:collapsed:px-1.5 lg:collapsed:py-0">{{ $newGrievances }}<span class="sr-only"> new</span></span>
                    @endif
                </a>
                @endif
                @endforeach
                </div>
                </div>
                @if($sectionLabel && ! $sectionActive)
                <script>
                    if (window.adminNavClosed.indexOf(@js($sectionKey)) !== -1) {
                        var s = document.currentScript.previousElementSibling;
                        s.classList.add('nav-closed');
                        s.querySelector('button').setAttribute('aria-expanded', 'false');
                    }
                </script>
                @endif
                @endif
                @endforeach

            </nav>
            <script>
                // Keep the menu scrolled where it was when a link is clicked or the page is refreshed,
                // instead of jumping back to the top. Per browser tab; restored before paint.
                (function () {
                    var nav = document.getElementById('admin-nav'), key = 'adminNavScroll', saved = null;
                    try { saved = sessionStorage.getItem(key); } catch (e) {}
                    if (saved !== null) {
                        nav.scrollTop = parseInt(saved, 10) || 0;
                    } else {
                        // First visit in this tab: bring the current page's link into view if it is below the fold.
                        var active = nav.querySelector('[aria-current="page"]');
                        if (active) {
                            var top = active.getBoundingClientRect().top - nav.getBoundingClientRect().top;
                            if (top + active.offsetHeight > nav.clientHeight) nav.scrollTop = top - nav.clientHeight / 2;
                        }
                    }
                    var save = function () { try { sessionStorage.setItem(key, String(nav.scrollTop)); } catch (e) {} };
                    nav.addEventListener('click', save);
                    window.addEventListener('pagehide', save);
                })();
            </script>

        </aside>

        {{-- Main content --}}
        <div class="flex-1 min-w-0 lg:ml-64 lg:collapsed:ml-[4.5rem] transition-[margin] duration-200 motion-reduce:transition-none flex flex-col min-h-screen">
            {{-- Top bar --}}
            <header id="admin-top" tabindex="-1" class="h-16 min-h-[4rem] max-h-16 bg-white border-b border-gray-200 flex items-center justify-between px-4 sm:px-6 sticky top-0 z-40 focus:outline-none">
                <div class="flex items-center gap-3 min-w-0 flex-1 mr-4">
                    <button type="button" @click="sidebarOpen = !sidebarOpen" :aria-expanded="sidebarOpen.toString()" aria-controls="admin-sidebar" aria-label="Toggle navigation menu" class="lg:hidden text-gray-500 hover:text-gray-700 shrink-0">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                    </button>
                    <button type="button" @click="toggleCollapsed()" aria-controls="admin-sidebar"
                            :aria-label="collapsed ? 'Expand the menu' : 'Collapse the menu'" :title="collapsed ? 'Expand the menu' : 'Collapse the menu'" aria-label="Collapse the menu"
                            class="hidden lg:inline-flex items-center justify-center w-9 h-9 -ml-1.5 rounded-lg text-gray-500 hover:text-gray-800 hover:bg-gray-100 shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16"/>
                            <path x-show="!collapsed" stroke-linecap="round" stroke-linejoin="round" d="M15 10l-2 2 2 2"/>
                            <path x-show="collapsed" x-cloak stroke-linecap="round" stroke-linejoin="round" d="M13 10l2 2-2 2"/>
                        </svg>
                    </button>
                    <h1 class="text-lg font-semibold text-gray-900 truncate">@yield('page_title', 'Dashboard')</h1>
                </div>
                <div class="flex items-center gap-3 text-sm text-gray-500 shrink-0">
                    {{-- Area workspace switcher (docs/area-workspace.md) --}}
                    @can('areas.view')
                    @php
                        $wsAreas = \App\Support\Workspace::areas(auth()->user());
                        $wsCurrent = \App\Support\Workspace::current(auth()->user());
                    @endphp
                    @if($wsAreas->count() > 1)
                    <form method="GET" x-data class="hidden sm:flex items-center" @change="if ($event.target.value) window.location = $event.target.value">
                        <label for="ws-switch" class="sr-only">Open an area workspace</label>
                        <select id="ws-switch" class="form-input py-1.5 pl-3 pr-8 text-sm max-w-[12rem]">
                            <option value="">{{ $wsCurrent ? 'Area: ' . $wsCurrent->short_name : 'Open an area…' }}</option>
                            @foreach($wsAreas as $a)
                            <option value="{{ route('admin.areas.dashboard', $a) }}">{{ $a->short_name }}</option>
                            @endforeach
                        </select>
                    </form>
                    @elseif($wsCurrent)
                    <a href="{{ route('admin.areas.dashboard', $wsCurrent) }}" class="hidden sm:inline-flex items-center gap-1.5 rounded-full bg-forest-50 ring-1 ring-forest-100 px-3 py-1.5 text-forest-800 font-medium hover:bg-forest-100 whitespace-nowrap">
                        <x-icon name="location" class="w-4 h-4" />{{ $wsCurrent->short_name }}
                    </a>
                    @endif
                    @endcan
                    <span class="hidden md:inline whitespace-nowrap">{{ now()->toMalaysia()->format('d M Y') }}</span>

                    {{-- Quick Backup Button — only on Backup Management page --}}
                    @if(request()->routeIs('admin.backup.*'))
                    <form action="{{ route('admin.backup.create') }}" method="POST"
                          x-data="{ loading: false }"
                          @submit="loading = true">
                        @csrf
                        <button type="submit"
                                :disabled="loading"
                                title="Create a manual backup now"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-forest-600 hover:bg-forest-700 disabled:opacity-60 text-white text-xs font-medium rounded-lg transition-colors whitespace-nowrap">
                            <svg x-show="!loading" class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                      d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4"/>
                            </svg>
                            <svg x-show="loading" class="w-3.5 h-3.5 shrink-0 animate-spin" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                            </svg>
                            <span x-text="loading ? 'Backing up…' : 'Backup Now'"></span>
                        </button>
                    </form>
                    @endif

                    <x-user-menu theme="light" />
                </div>
            </header>

            @include('partials.system-status-banner', ['audience' => 'admin'])

            @if(app(\App\Services\PreLaunch::class)->isOn())
            <a href="{{ auth()->user()->can('settings.view') ? route('admin.system-status.index') . '#prelaunch' : '#' }}"
               class="mx-4 sm:mx-6 mt-4 flex items-center gap-3 rounded-xl border border-earth-300 bg-earth-50 px-4 py-3 text-sm text-gray-900">
                <x-icon name="information" class="w-4 h-4 text-earth-700" />
                <span class="font-semibold">Pre-launch mode is on.</span>
                <span class="hidden md:inline">The public cannot book online. Staff can still take bookings.</span>
            </a>
            @endif

            {{-- Flash messages --}}
            @if(session('success'))
            <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 4000)"
                 class="mx-6 mt-4 bg-green-50 border border-green-200 text-green-800 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
                <svg class="w-4 h-4 text-green-600 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                {{ session('success') }}
            </div>
            @endif

            @if(session('error'))
            <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 6000)"
                 class="mx-6 mt-4 bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
                <svg class="w-4 h-4 text-red-600 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm-1-5a1 1 0 112 0 1 1 0 01-2 0zm1-9a1 1 0 011 1v5a1 1 0 11-2 0V5a1 1 0 011-1z" clip-rule="evenodd"/></svg>
                {{ session('error') }}
            </div>
            @endif

            <main class="flex-1 p-4 sm:p-6">
                @yield('content')
                <p class="mt-10 text-center text-xs text-gray-400">All times are Malaysia time (UTC+8).</p>
            </main>
        </div>
    </div>

    {{-- Back to top: appears once the page has been scrolled down --}}
    <button type="button" x-data="{ show: false }" x-show="show" x-cloak x-transition.opacity
            @scroll.window.passive="show = window.scrollY > 400"
            @click="window.scrollTo({ top: 0, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }); document.getElementById('admin-top')?.focus({ preventScroll: true })"
            aria-label="Back to top" title="Back to top"
            class="fixed bottom-5 right-5 sm:bottom-6 sm:right-6 z-30 w-11 h-11 rounded-full bg-forest-700 text-white shadow-lg ring-1 ring-black/5 flex items-center justify-center hover:bg-forest-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-forest-600">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 19V5m-7 7l7-7 7 7"/></svg>
    </button>

    {{-- Mobile sidebar overlay --}}
    <div x-show="sidebarOpen" x-cloak x-transition.opacity @click="sidebarOpen = false"
         class="fixed inset-0 bg-black/50 z-40 lg:hidden"></div>

    @stack('scripts')
</body>
</html>
