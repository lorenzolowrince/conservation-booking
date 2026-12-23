@extends('layouts.admin')

@section('title', 'System Status')
@section('page_title', 'System Status')

@section('content')
@php
    use App\Services\SystemStatus;
    $tone = [
        SystemStatus::NORMAL => ['bg-green-50 border-green-300 text-green-900', 'bg-green-500'],
        SystemStatus::UPDATING => ['bg-blue-50 border-blue-300 text-blue-900', 'bg-blue-500'],
        SystemStatus::MAINTENANCE => ['bg-amber-50 border-amber-300 text-amber-900', 'bg-amber-500'],
        SystemStatus::FAILED => ['bg-red-50 border-red-300 text-red-900', 'bg-red-500'],
    ];
    $isSuper = auth()->user()->can('settings.edit');
@endphp

<div class="space-y-6 max-w-5xl">

    @if($errors->any())
    <div class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700">
        @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
    </div>
    @endif

    {{-- Status --}}
    <div class="bg-white rounded-xl border border-gray-200 p-6">
        <h2 class="font-display font-bold text-gray-900 mb-4">Current status</h2>
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach(SystemStatus::LABELS as $key => $label)
            <div class="rounded-xl border-2 px-4 py-3 text-sm {{ $state === $key ? $tone[$key][0] . ' font-semibold' : 'border-gray-100 text-gray-400' }}"
                 @if($state === $key) aria-current="true" @endif>
                <div class="flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full shrink-0 {{ $state === $key ? $tone[$key][1] . ($key !== SystemStatus::NORMAL ? ' animate-pulse' : '') : 'bg-gray-200' }}"></span>
                    {{ $label }}
                </div>
            </div>
            @endforeach
        </div>

        @if($current)
        <dl class="mt-5 grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3 text-sm">
            <div><dt class="text-xs text-gray-400 uppercase tracking-wide">Type</dt><dd class="font-medium">{{ $current->kindLabel() }} #{{ $current->id }}</dd></div>
            <div><dt class="text-xs text-gray-400 uppercase tracking-wide">Started</dt><dd class="font-medium">{{ $current->started_at->toMalaysia()->format('d M Y, H:i') }} ({{ $current->started_at->diffForHumans() }})</dd></div>
            <div><dt class="text-xs text-gray-400 uppercase tracking-wide">Started by</dt><dd class="font-medium">{{ $current->startedBy?->name ?? $current->started_by_label }}</dd></div>
            @if($current->expected_end_at)
            <div><dt class="text-xs text-gray-400 uppercase tracking-wide">Expected to finish</dt><dd class="font-medium">{{ $current->expected_end_at->copy()->timezone(SystemStatus::DISPLAY_TIMEZONE)->format('d M Y, g:i a') }} (Malaysia time)</dd></div>
            @endif
            @if($current->reason)
            <div><dt class="text-xs text-gray-400 uppercase tracking-wide">Reason</dt><dd class="font-medium">{{ $current->reason }}</dd></div>
            @endif
            @if($current->finished_at)
            <div><dt class="text-xs text-gray-400 uppercase tracking-wide">Failed at</dt><dd class="font-medium">{{ $current->finished_at->toMalaysia()->format('d M Y, H:i') }}</dd></div>
            @endif
            @if($current->outcome)
            <div class="sm:col-span-2"><dt class="text-xs text-gray-400 uppercase tracking-wide">Outcome</dt><dd class="font-medium text-red-700">{{ $current->outcome }}</dd></div>
            @endif
        </dl>
        @if($stale)
        <p class="mt-4 text-sm bg-amber-50 border border-amber-200 text-amber-900 rounded-lg p-3">
            This update has been running for more than {{ SystemStatus::STALE_AFTER_MINUTES }} minutes. The deploy script may have been stopped before it could finish. Check the server, then verify and restore below.
        </p>
        @endif
        @else
        <p class="mt-4 text-sm text-gray-600">The website and booking services are operating normally.</p>
        @endif

        <div class="mt-5 text-sm text-gray-600 bg-gray-50 rounded-lg p-4 space-y-1">
            <p><strong>What is paused:</strong>
                @switch($state)
                    @case(SystemStatus::NORMAL) Nothing. @break
                    @case(SystemStatus::MAINTENANCE) Public booking. Staff can still create and manage bookings. @break
                    @default Public booking, and booking changes in the admin panel.
                @endswitch
            </p>
            @unless($state === SystemStatus::NORMAL)
            <p>Visitors on the public site see the {{ $state === SystemStatus::FAILED ? '"System maintenance"' : '"System update in progress"' }} notice, which clears by itself when the status returns to normal.</p>
            @endunless
        </div>
    </div>

    {{-- Controls --}}
    @if($isSuper)
    <div class="bg-white rounded-xl border border-gray-200 p-6">
        <h2 class="font-display font-bold text-gray-900 mb-4">Maintenance controls</h2>

        @if($state === SystemStatus::NORMAL)
        <form method="POST" action="{{ route('admin.system-status.maintenance.start') }}" class="space-y-3"
              onsubmit="return confirm('Pause public booking and show the maintenance notice on the website?')">
            @csrf
            <label class="form-label" for="reason">Reason <span class="text-red-500">*</span></label>
            <input id="reason" type="text" name="reason" class="form-input" maxlength="255" required value="{{ old('reason') }}" placeholder="For example: server maintenance by the hosting provider">
            <label class="form-label" for="expected_minutes">Expected to take</label>
            <select id="expected_minutes" name="expected_minutes" class="form-input">
                <option value="">Not known (no time shown)</option>
                @foreach([15 => '15 minutes', 30 => '30 minutes', 60 => '1 hour', 120 => '2 hours', 240 => '4 hours', 480 => '8 hours', 1440 => '1 day'] as $m => $l)
                <option value="{{ $m }}" @selected((string) old('expected_minutes') === (string) $m)>{{ $l }}</option>
                @endforeach
            </select>
            <p class="text-xs text-gray-500">Visitors are told the expected finishing time, worked out from this. Public booking pauses and visitors see the notice. Staff can still create bookings. Deployments start and end this automatically; use this for other work.</p>
            <button type="submit" class="btn-primary bg-amber-600 hover:bg-amber-700">Start maintenance</button>
        </form>
        @elseif($state === SystemStatus::MAINTENANCE && $current)
        <form method="POST" action="{{ route('admin.system-status.maintenance.end') }}" class="space-y-3">
            @csrf @method('DELETE')
            <label class="form-label" for="note">Note (optional)</label>
            <input id="note" type="text" name="note" class="form-input" maxlength="500" placeholder="What was done">
            <p class="text-xs text-gray-500">The health checks below must pass before normal operation is restored.</p>
            <button type="submit" class="btn-primary">End maintenance</button>
        </form>
        @elseif($current && $current->isDeployment() && ($state === SystemStatus::FAILED || $stale))
        <form method="POST" action="{{ route('admin.system-status.restore') }}" class="space-y-3">
            @csrf
            <label class="form-label" for="note">What was checked or fixed <span class="text-red-500">*</span></label>
            <input id="note" type="text" name="note" class="form-input" maxlength="500" required value="{{ old('note') }}">
            <label class="flex items-start gap-2 text-sm">
                <input type="checkbox" name="confirm" value="1" class="mt-1">
                <span>I have checked the system and it is safe to restore normal booking.</span>
            </label>
            <p class="text-xs text-gray-500">The health checks below must also pass. A later update that completes successfully restores normal operation by itself.</p>
            <button type="submit" class="btn-primary">Verify and restore normal operation</button>
        </form>
        @else
        <p class="text-sm text-gray-600">A system update is running. It returns the system to normal by itself when it completes and passes its health checks.</p>
        @endif
    </div>
    @endif

    {{-- Pre-launch mode --}}
    @php($pl = $preLaunch->settings())
    <div id="prelaunch" class="bg-white rounded-xl border border-gray-200 p-6 scroll-mt-20">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-2">
            <h2 class="font-display font-bold text-gray-900">Pre-launch mode</h2>
            <span @class(['inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs font-semibold',
                          'bg-earth-100 text-earth-800' => $preLaunch->isOn(), 'bg-green-50 text-green-800' => ! $preLaunch->isOn()])>
                <span @class(['w-2 h-2 rounded-full', 'bg-earth-500' => $preLaunch->isOn(), 'bg-green-500' => ! $preLaunch->isOn()])></span>
                {{ $preLaunch->isOn() ? 'On: online booking closed to the public' : 'Off: online booking open' }}
            </span>
        </div>
        <p class="text-sm text-gray-600">Use this before the website is launched. The public booking form is replaced by an "Online booking opens soon" page with the reservations team's contact details, and every public page shows the message below. Enquiries, complaints, Track Booking and Upload Receipt stay open. Staff signed in to the admin panel can still use the booking form to test it, and can take bookings here as usual.</p>

        @if($preLaunch->isOn() && $pl['since'])
        <p class="text-sm text-gray-600 mt-3">On since {{ \Illuminate\Support\Carbon::parse($pl['since'])->timezone(SystemStatus::DISPLAY_TIMEZONE)->format('d M Y, g:i a') }}{{ $pl['by'] ? ', turned on by ' . $pl['by'] : '' }}.</p>
        @endif

        @if($isSuper)
        <form method="POST" action="{{ route('admin.system-status.prelaunch.enable') }}" class="space-y-3 mt-5"
              @unless($preLaunch->isOn()) onsubmit="return confirm('Close online booking to the public and show the opening-soon notice?')" @endunless>
            @csrf @method('PUT')
            <label class="form-label" for="prelaunch-message">Message shown to visitors <span class="text-red-500">*</span></label>
            <textarea id="prelaunch-message" name="message" rows="3" maxlength="500" required class="form-input">{{ old('message', $preLaunch->message()) }}</textarea>
            <p class="text-xs text-gray-500">The phone, WhatsApp and email of the reservations team are added below it automatically.</p>
            <button type="submit" class="btn-primary">{{ $preLaunch->isOn() ? 'Save message' : 'Turn on pre-launch mode' }}</button>
        </form>
        @if($preLaunch->isOn())
        <form method="POST" action="{{ route('admin.system-status.prelaunch.disable') }}" class="mt-4 pt-4 border-t border-gray-100"
              onsubmit="return confirm('Launch: open online booking to the public and remove the notice?')">
            @csrf @method('DELETE')
            <button type="submit" class="btn-primary bg-forest-700 hover:bg-forest-800">Launch: open online booking</button>
        </form>
        @endif
        @else
        <p class="text-sm text-gray-500 mt-3">Only Super Admins can turn this on or off.</p>
        @endif
    </div>

    {{-- Health --}}
    <div class="bg-white rounded-xl border border-gray-200 p-6">
        <h2 class="font-display font-bold text-gray-900 mb-4">Health checks</h2>
        <ul class="divide-y divide-gray-100 text-sm">
            @foreach($checks as $name => $check)
            <li class="flex items-center justify-between py-2">
                <span>{{ $name }}</span>
                <span class="{{ $check['ok'] ? 'text-green-700' : 'text-red-700 font-semibold' }}">{{ $check['ok'] ? '✓' : '✗' }} {{ $check['detail'] }}</span>
            </li>
            @endforeach
        </ul>
    </div>

    {{-- History --}}
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <h2 class="font-display font-bold text-gray-900 p-6 pb-3">Update and maintenance history</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-y border-gray-200">
                    <tr>
                        @foreach(['#', 'Type', 'Started', 'By', 'Duration', 'Status', 'Outcome'] as $h)
                        <th class="text-left px-4 py-2.5 font-semibold text-gray-600 text-xs uppercase tracking-wide">{{ $h }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($history as $u)
                    <tr>
                        <td class="px-4 py-2.5 text-gray-400">{{ $u->id }}</td>
                        <td class="px-4 py-2.5 whitespace-nowrap">{{ $u->kindLabel() }}</td>
                        <td class="px-4 py-2.5 whitespace-nowrap">{{ $u->started_at->toMalaysia()->format('d M Y H:i') }}</td>
                        <td class="px-4 py-2.5">{{ $u->startedBy?->name ?? $u->started_by_label }}</td>
                        <td class="px-4 py-2.5 whitespace-nowrap">{{ $u->durationLabel() ?? '—' }}</td>
                        <td class="px-4 py-2.5 whitespace-nowrap">
                            <span class="badge {{ match(true) {
                                $u->status === 'completed' => 'bg-green-100 text-green-700',
                                $u->status === 'in_progress' => 'bg-blue-100 text-blue-700',
                                $u->resolved_at !== null => 'bg-gray-100 text-gray-700',
                                default => 'bg-red-100 text-red-700',
                            } }}">{{ $u->statusLabel() }}</span>
                        </td>
                        <td class="px-4 py-2.5 text-gray-600">
                            {{ $u->outcome ?? $u->reason ?? '' }}
                            @if($u->resolved_at)
                            <div class="text-xs text-gray-400 mt-0.5">Resolved {{ $u->resolved_at->toMalaysia()->format('d M Y H:i') }}{{ $u->resolvedBy ? ' by ' . $u->resolvedBy->name : '' }}: {{ $u->resolution_note }}</div>
                            @elseif($u->finishedBy)
                            <div class="text-xs text-gray-400 mt-0.5">Ended by {{ $u->finishedBy->name }}</div>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400">No updates recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
