{{--
    System status notice, on every public and admin page. Rendered from the
    backend status, then kept in step by polling /system-status (every 30 s,
    every 10 s while paused). A 503 from the poll means the site is fully down
    for an update. @param string $audience  'public' or 'admin'
--}}
@php
    $systemStatus = app(\App\Services\SystemStatus::class);
    $statusPayload = $systemStatus->publicPayload();
    $audience = $audience ?? 'public';
@endphp
<div x-data="systemStatusBanner(@js($statusPayload))" x-init="start()" x-show="blocked"
     @unless($statusPayload['blocked']) x-cloak @endunless
     role="status" aria-live="polite"
     @class([
        'fixed inset-x-0 bottom-0 z-[70] p-3 sm:p-4 pointer-events-none' => $audience === 'public',
        'mx-4 sm:mx-6 mt-4' => $audience === 'admin',
     ])>
    @if($audience === 'public')
    <div data-bottom-bar class="pointer-events-auto mx-auto max-w-3xl bg-forest-950 text-white rounded-2xl shadow-2xl border border-white/10 px-5 py-4 flex items-start gap-4">
        <span class="mt-1 w-6 h-6 shrink-0 rounded-full border-[3px] border-white/20 border-t-green-400 animate-spin motion-reduce:animate-[spin_3s_linear_infinite]" aria-hidden="true"></span>
        <div class="min-w-0">
            <p class="font-bold tracking-wide text-sm" x-text="title">{{ $statusPayload['title'] }}</p>
            <p class="text-sm text-green-50/90 mt-1 leading-relaxed" x-text="message">{{ $statusPayload['message'] }}</p>
            <p class="text-sm font-semibold mt-1" x-show="estimate" x-text="estimate" @unless($statusPayload['estimate']) x-cloak @endunless>{{ $statusPayload['estimate'] }}</p>
        </div>
    </div>
    @else
    <a href="{{ auth()->user()?->can('settings.view') ? route('admin.system-status.index') : '#' }}"
       class="flex items-center gap-3 rounded-xl border px-4 py-3 text-sm"
       :class="state === 'failed' ? 'bg-red-50 border-red-300 text-red-900' : (state === 'maintenance' ? 'bg-amber-50 border-amber-300 text-amber-900' : 'bg-blue-50 border-blue-300 text-blue-900')">
        <span class="w-4 h-4 shrink-0 rounded-full border-2 border-current/30 border-t-current animate-spin" aria-hidden="true"></span>
        <span class="font-semibold" x-text="adminLabel()"></span>
        <span class="hidden md:inline" x-text="adminHint()"></span>
        <span class="hidden lg:inline font-medium" x-show="estimate" x-text="estimate"></span>
    </a>
    @endif
</div>
@once
@push('scripts')
<script>
function systemStatusBanner(initial) {
    return {
        ...initial,
        start() {
            const poll = () => {
                fetch('/system-status', { cache: 'no-store', headers: { Accept: 'application/json' } })
                    .then((r) => {
                        if (r.status === 503 && !(r.headers.get('content-type') || '').includes('json')) {
                            // Site fully down for an update (artisan down).
                            return { state: 'update_in_progress', blocked: true, title: 'SYSTEM UPDATE IN PROGRESS', estimate: null, message: @js(\App\Services\SystemStatus::noticeFor('update_in_progress')['message']) };
                        }
                        return r.ok ? r.json() : null;
                    })
                    .then((s) => { if (s) Object.assign(this, s); })
                    .catch(() => {})
                    .finally(() => setTimeout(poll, this.blocked ? 10000 : 30000));
            };
            setTimeout(poll, this.blocked ? 10000 : 30000);
        },
        adminLabel() {
            return { update_in_progress: 'System update in progress', maintenance: 'Maintenance mode is on', failed: 'System update failed: requires attention' }[this.state] || '';
        },
        adminHint() {
            return {
                update_in_progress: 'Public booking and booking changes are paused until it finishes.',
                maintenance: 'Public booking is paused. Staff can still create bookings.',
                failed: 'Public booking and booking changes are paused until a super admin verifies the system.',
            }[this.state] || '';
        },
    };
}
</script>
@endpush
@endonce
