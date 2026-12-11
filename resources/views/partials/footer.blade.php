<footer class="defer-render bg-forest-950 text-white mt-auto">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-12 pb-[max(2rem,env(safe-area-inset-bottom))]">
        <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-12 gap-x-6 gap-y-10">

            {{-- Brand --}}
            <div class="col-span-2 md:col-span-4 lg:col-span-4">
                <a href="{{ route('home') }}" class="inline-flex items-center gap-3 mb-4 rounded-xl">
                    <x-brand-mark class="w-10 h-10" />
                    <span class="leading-tight">
                        <span class="block font-display font-bold text-lg">Yayasan Sabah</span>
                        <span class="block text-forest-300 text-sm">Conservation Division</span>
                    </span>
                </a>
                <p class="text-forest-100/70 text-sm leading-relaxed max-w-sm">
                    Protecting the Heart of Borneo's extraordinary biodiversity through sustainable conservation and responsible ecotourism across Sabah, Malaysia.
                </p>
                <a href="{{ route('booking.create') }}" class="btn-earth mt-6 text-sm py-2.5 px-5">
                    Book a visit <x-icon name="arrow-right" class="w-4 h-4" />
                </a>
            </div>

            {{-- Quick links --}}
            <nav aria-labelledby="footer-explore" class="lg:col-span-2">
                <h2 id="footer-explore" class="font-sans font-semibold text-white mb-3 text-xs uppercase tracking-[0.14em]">Explore</h2>
                <ul class="text-sm text-forest-100/75">
                    <li><a href="{{ route('areas.index') }}" class="inline-flex items-center min-h-10 hover:text-white transition-colors">Conservation Areas</a></li>
                    <li><a href="{{ route('booking.create') }}" class="inline-flex items-center min-h-10 hover:text-white transition-colors">Book a Visit</a></li>
                    <li><a href="{{ route('booking.track') }}" class="inline-flex items-center min-h-10 hover:text-white transition-colors">Track Booking</a></li>
                    <li><a href="{{ route('about') }}" class="inline-flex items-center min-h-10 hover:text-white transition-colors">About Us</a></li>
                    <li><a href="{{ route('contact') }}" class="inline-flex items-center min-h-10 hover:text-white transition-colors">Contact</a></li>
                </ul>
            </nav>

            {{-- Conservation Areas --}}
            <nav aria-labelledby="footer-areas" class="lg:col-span-3">
                <h2 id="footer-areas" class="font-sans font-semibold text-white mb-3 text-xs uppercase tracking-[0.14em]">Areas</h2>
                <ul class="text-sm text-forest-100/75">
                    <li><a href="{{ route('areas.show', 'danum-valley') }}" class="inline-flex items-center min-h-10 hover:text-white transition-colors">Danum Valley</a></li>
                    <li><a href="{{ route('areas.show', 'maliau-basin') }}" class="inline-flex items-center min-h-10 hover:text-white transition-colors">Maliau Basin</a></li>
                    <li><a href="{{ route('areas.show', 'imbak-canyon') }}" class="inline-flex items-center min-h-10 hover:text-white transition-colors">Imbak Canyon</a></li>
                    <li><a href="{{ route('areas.show', 'silam-coast') }}" class="inline-flex items-center min-h-10 hover:text-white transition-colors">Silam Coast</a></li>
                    <li><a href="{{ route('areas.show', 'taliwas-river') }}" class="inline-flex items-center min-h-10 hover:text-white transition-colors">Taliwas River</a></li>
                    <li><a href="{{ route('areas.index') }}" class="inline-flex items-center gap-1 min-h-10 text-forest-300 hover:text-white transition-colors">All areas <x-icon name="arrow-right" class="w-3.5 h-3.5" /></a></li>
                </ul>
            </nav>

            {{-- Contact --}}
            @php($c = config('site.contact'))
            <div class="col-span-2 lg:col-span-3">
                <h2 class="font-sans font-semibold text-white mb-3 text-xs uppercase tracking-[0.14em]">Contact</h2>
                <ul class="text-sm text-forest-100/75 space-y-1">
                    <li><a href="tel:{{ preg_replace('/[^+\d]/', '', $c['phone']) }}" class="inline-flex items-center gap-2 min-h-10 hover:text-white transition-colors"><x-icon name="phone" class="w-4 h-4 text-forest-300" />{{ $c['phone'] }}</a></li>
                    <li><a href="mailto:{{ $c['email'] }}" class="inline-flex items-center gap-2 min-h-10 hover:text-white transition-colors break-all"><x-icon name="mail" class="w-4 h-4 shrink-0 text-forest-300" />{{ $c['email'] }}</a></li>
                    <li class="flex gap-2 pt-2 leading-relaxed"><x-icon name="location" class="w-4 h-4 mt-0.5 shrink-0 text-forest-300" /><span>{{ $c['address'] }}</span></li>
                </ul>
            </div>
        </div>

        <div class="border-t border-white/10 mt-10 pt-6 text-sm text-forest-100/60 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <p>&copy; {{ date('Y') }} Yayasan Sabah Conservation Division. All rights reserved.</p>
            <a href="{{ route('credits') }}" class="inline-flex items-center min-h-10 hover:text-white transition-colors">Photo credits</a>
        </div>
    </div>
</footer>
