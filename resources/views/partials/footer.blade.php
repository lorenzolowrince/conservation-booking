<footer class="defer-render bg-forest-950 text-white mt-auto">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-12 pb-[max(2rem,env(safe-area-inset-bottom))]">
        <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-12 gap-x-6 gap-y-10">

            {{-- Brand --}}
            <div class="col-span-2 md:col-span-4 lg:col-span-4">
                <a href="{{ route('home') }}" class="inline-flex items-center gap-3 mb-4 rounded-xl">
                    <x-brand-mark class="w-10 h-10" />
                    <span class="leading-tight">
                        <span class="block font-display font-bold text-lg">Borneo Refugia Adventure</span>
                        <span class="block text-forest-300 text-sm">by Yayasan Sabah</span>
                    </span>
                </a>
                <p class="text-forest-100/70 text-sm leading-relaxed max-w-sm">
                    {{ config('site.company.description') }}
                </p>
                <div class="flex flex-wrap gap-2.5 mt-6">
                    <a href="{{ route('enquiry.create') }}" class="btn-earth text-sm py-2.5 px-5">
                        <x-icon name="calendar" class="w-4 h-4" /> Plan Your Journey
                    </a>
                    <a href="{{ route('booking.create') }}" class="btn-on-dark text-sm py-2.5 px-5">
                        Book a visit
                    </a>
                </div>
            </div>

            {{-- Quick links --}}
            <nav aria-labelledby="footer-explore" class="lg:col-span-2">
                <h2 id="footer-explore" class="font-sans font-semibold text-white mb-3 text-xs uppercase tracking-[0.14em]">Explore</h2>
                <ul class="text-sm text-forest-100/75">
                    <li><a href="{{ route('destinations.index') }}" class="inline-flex items-center min-h-10 hover:text-white transition-colors">Destinations</a></li>
                    <li><a href="{{ route('services') }}" class="inline-flex items-center min-h-10 hover:text-white transition-colors">Services &amp; Capabilities</a></li>
                    <li><a href="{{ route('enquiry.create') }}" class="inline-flex items-center min-h-10 hover:text-white transition-colors">Make an Enquiry</a></li>
                    <li><a href="{{ route('booking.create') }}" class="inline-flex items-center min-h-10 hover:text-white transition-colors">Book a Visit</a></li>
                    <li><a href="{{ route('booking.track') }}" class="inline-flex items-center min-h-10 hover:text-white transition-colors">Track Booking</a></li>
                    <li><a href="{{ route('booking.payment') }}" class="inline-flex items-center min-h-10 hover:text-white transition-colors">Upload Payment Receipt</a></li>
                    <li><a href="{{ route('about') }}" class="inline-flex items-center min-h-10 hover:text-white transition-colors">About Us</a></li>
                    <li><a href="{{ route('contact') }}" class="inline-flex items-center min-h-10 hover:text-white transition-colors">Contact</a></li>
                    <li><a href="{{ route('grievance.create') }}" class="inline-flex items-center min-h-10 hover:text-white transition-colors">Grievance / Complaints</a></li>
                </ul>
            </nav>

            {{-- Conservation Areas --}}
            <nav aria-labelledby="footer-areas" class="lg:col-span-3">
                <h2 id="footer-areas" class="font-sans font-semibold text-white mb-3 text-xs uppercase tracking-[0.14em]">Areas</h2>
                <ul class="text-sm text-forest-100/75">
                    {{-- Every active area, in the admin sort order, so the list follows changes made in Admin > Areas. --}}
                    @foreach(\App\Models\ConservationArea::active()->get(['slug', 'short_name']) as $footerArea)
                    <li><a href="{{ route('areas.show', $footerArea->slug) }}" class="inline-flex items-center min-h-10 hover:text-white transition-colors">{{ $footerArea->short_name }}</a></li>
                    @endforeach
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
                    <li><a href="https://wa.me/{{ preg_replace('/\D/', '', $c['whatsapp']) }}" class="inline-flex items-center gap-2 min-h-10 hover:text-white transition-colors"><x-icon name="chat" class="w-4 h-4 text-forest-300" />WhatsApp {{ $c['whatsapp'] }}</a></li>
                    @foreach(config('site.company.offices') as $office)
                    <li class="flex gap-2 @if($loop->first) pt-2 @else pt-1 @endif leading-relaxed"><x-icon name="location" class="w-4 h-4 mt-0.5 shrink-0 text-forest-300" /><span><span class="text-white/90">{{ $office['label'] }}</span> · {{ $office['city'] }}</span></li>
                    @endforeach
                </ul>
            </div>
        </div>

        @stack('photo-credit')
        {{-- Right padding keeps the last links clear of the back-to-top button. --}}
        <div class="border-t border-white/10 mt-10 pt-6 pr-14 min-[1440px]:pr-0 text-sm text-forest-100/60 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            @php($visitorCount = \App\Services\Visits\PublicCounter::figures())
            <div class="space-y-1">
            @if($visitorCount)
            <p class="inline-flex items-center gap-2"><x-icon name="users" class="w-4 h-4 text-forest-300" /><span><span class="text-white/90 font-semibold tabular-nums">{{ number_format($visitorCount['total']) }}</span> {{ $visitorCount['total'] === 1 ? 'visitor' : 'visitors' }} since {{ $visitorCount['since']->format('F Y') }}</span></p>
            @endif
            <p>&copy; {{ date('Y') }} {{ config('site.company.name') }} (Co. No.: {{ config('site.company.registration') }}), a Yayasan Sabah company. All rights reserved.</p>
            </div>
            <span class="flex flex-wrap gap-x-5">
                <a href="{{ route('filming') }}" class="inline-flex items-center min-h-10 hover:text-white transition-colors">Filming &amp; Photography</a>
                <a href="{{ route('privacy') }}" class="inline-flex items-center min-h-10 hover:text-white transition-colors">Privacy Notice</a>
                <a href="{{ route('credits') }}" class="inline-flex items-center min-h-10 hover:text-white transition-colors">Photo credits</a>
            </span>
        </div>
    </div>
</footer>
