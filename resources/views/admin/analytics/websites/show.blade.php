@extends('layouts.admin')

@section('title', $website->name.' — Websites')
@section('page_title', 'Websites & Analytics')

@php
    $roles = \App\Analytics\Access\WebsiteAccess::ROLES;
    $sources = \App\Analytics\Models\Session::SOURCES;
    $archived = $website->archived_at !== null;
@endphp

@section('content')
<a href="{{ route('admin.websites.index') }}" class="text-sm text-forest-700 hover:underline">&larr; Websites</a>

{{-- Header --}}
<div class="mt-3 mb-6 flex flex-wrap items-start justify-between gap-4">
    <div class="flex items-center gap-4 min-w-0">
        @if($website->logoUrl())
            <img src="{{ $website->logoUrl() }}" alt="" class="w-14 h-14 rounded-xl object-contain bg-white ring-1 ring-gray-200">
        @else
            <span class="w-14 h-14 rounded-xl bg-forest-50 text-forest-700 text-xl font-semibold flex items-center justify-center ring-1 ring-forest-100" aria-hidden="true">{{ mb_strtoupper(mb_substr($website->name, 0, 1)) }}</span>
        @endif
        <div class="min-w-0">
            <h2 class="text-xl font-display font-bold text-gray-900">{{ $website->name }}
                @if($website->is_own_site)<span class="align-middle ml-1 text-xs font-medium text-forest-700 bg-forest-50 rounded px-1.5 py-0.5">This site</span>@endif
            </h2>
            <a href="{{ $website->url }}" target="_blank" rel="noopener" class="text-sm text-gray-600 hover:text-forest-700 hover:underline break-all">{{ $website->url }}</a>
            <div class="mt-1.5 flex flex-wrap items-center gap-2">
                @include('admin.analytics.websites._status')
                @if($myRole)<span class="text-xs text-gray-500">Your access: {{ $roles[$myRole] }}</span>@endif
            </div>
        </div>
    </div>
    @if($can['edit'])
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('admin.websites.edit', $website) }}" class="btn-secondary py-2 px-4 text-sm">Settings</a>
        @unless($archived)
        <form method="POST" action="{{ route('admin.websites.toggle', $website) }}"
              @if($website->is_active) onsubmit="return confirm('Pause tracking? Visits to {{ addslashes($website->name) }} will not be counted until you resume it.')" @endif>
            @csrf @method('PATCH')
            <button type="submit" class="btn-secondary py-2 px-4 text-sm">{{ $website->is_active ? 'Pause tracking' : 'Resume tracking' }}</button>
        </form>
        @endunless
    </div>
    @endif
</div>

@if($archived)
<div class="mb-6 rounded-xl border border-gray-200 bg-gray-50 p-4 text-sm text-gray-700">
    Archived on {{ $website->archived_at->timezone($website->timezone)->format('j M Y') }}. Tracking has stopped; the data collected before then is kept.
</div>
@elseif(! $website->is_active)
<div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
    Tracking is paused: visits to this website are not being counted.
</div>
@endif

{{-- Last 7 days --}}
<div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-6">
    @foreach([
        ['Page views, last 7 days', number_format($stats['views_7d'])],
        ['Visits, last 7 days', number_format($stats['visits_7d'])],
        ['Bot requests filtered out, last 7 days', number_format($stats['bots_7d'])],
        ['Last visit received', $website->last_event_at ? $website->last_event_at->diffForHumans() : 'Never'],
    ] as [$label, $value])
    <div class="bg-white rounded-xl border border-gray-200 p-4">
        <div class="text-xs text-gray-500">{{ $label }}</div>
        <div class="text-2xl font-display font-bold text-gray-900 tabular-nums mt-0.5">{{ $value }}</div>
    </div>
    @endforeach
</div>
<div class="-mt-2 mb-6">
    <a href="{{ route('admin.websites.analytics', $website) }}" class="btn-primary py-2 px-4 text-sm">Open analytics dashboard</a>
    <span class="ml-2 text-xs text-gray-500">Visitors, countries, pages, devices, traffic sources and who is on the website now.</span>
</div>

<div class="grid lg:grid-cols-5 gap-6">
    <div class="lg:col-span-3 space-y-6 min-w-0">

        {{-- Installation --}}
        <section class="bg-white rounded-xl border border-gray-200 p-6" x-data="{ copied: false }" aria-labelledby="inst-h">
            <h3 id="inst-h" class="font-semibold text-gray-900">Installation</h3>
            @if($website->is_own_site)
                <p class="mt-1 text-sm text-gray-600">This site adds the tracking script to its own public pages automatically. Nothing to install.</p>
            @else
                <p class="mt-1 text-sm text-gray-600">Paste this into the <code class="text-xs bg-gray-100 rounded px-1">&lt;head&gt;</code> of every page of the website (in most systems, once in the shared layout or theme header).</p>
            @endif

            <div class="mt-3">
                <div class="text-xs text-gray-500">Tracking ID</div>
                <div class="font-mono text-sm text-gray-900">{{ $website->tracking_id }}</div>
            </div>

            <div class="mt-3">
                <div class="flex items-center justify-between mb-1.5">
                    <span class="text-xs text-gray-500">Tracking snippet</span>
                    <button type="button" class="rounded-md border border-gray-200 bg-white hover:bg-gray-50 text-gray-700 text-xs font-medium px-2.5 py-1"
                            x-on:click="navigator.clipboard.writeText($refs.snippet.textContent).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                        <span x-show="! copied">Copy snippet</span><span x-show="copied" x-cloak>Copied</span>
                    </button>
                </div>
                <pre class="bg-forest-950 text-green-50 text-xs leading-relaxed rounded-lg p-4 whitespace-pre-wrap break-all"><code x-ref="snippet">{{ $website->snippet() }}</code></pre>
            </div>

            <details class="mt-3 text-sm text-gray-600">
                <summary class="cursor-pointer text-forest-700 font-medium">Where to paste it</summary>
                <ul class="mt-2 list-disc pl-5 space-y-1">
                    <li><strong>Plain HTML or PHP:</strong> inside <code class="text-xs">&lt;head&gt;</code> of each page, or the shared header file.</li>
                    <li><strong>Laravel:</strong> the main Blade layout, inside <code class="text-xs">&lt;head&gt;</code>.</li>
                    <li><strong>WordPress:</strong> the theme's <code class="text-xs">header.php</code>, or a "header scripts" plugin.</li>
                    <li><strong>React or Vue (single-page apps):</strong> <code class="text-xs">index.html</code>. Page changes are counted automatically.</li>
                    <li><strong>Next.js:</strong> the root layout with <code class="text-xs">next/script</code> (strategy "afterInteractive"), keeping the <code class="text-xs">data-site-id</code> attribute.</li>
                </ul>
                <p class="mt-2">Custom events: <code class="text-xs">Analytics.track('contact_form_submitted')</code>. Never send names, emails, phone numbers or payment details. To see what the script sends, add <code class="text-xs">data-debug</code> to the tag and open the browser console. Full guides: <span class="font-mono text-xs">docs/analytics.md</span>.</p>
            </details>

            @if($can['edit'] && ! $website->is_own_site && ! $archived)
            <div class="mt-4 pt-4 border-t border-gray-100">
                <form method="POST" action="{{ route('admin.websites.check', $website) }}">
                    @csrf
                    <button type="submit" class="btn-secondary py-2 px-4 text-sm">Check installation</button>
                </form>
                @if($check)
                <div role="status" @class(['mt-3 rounded-lg p-3 text-sm',
                        'bg-green-50 text-green-800' => $check['status'] === 'found',
                        'bg-amber-50 text-amber-900' => in_array($check['status'], ['missing', 'wrong_id']),
                        'bg-red-50 text-red-800' => $check['status'] === 'unreachable'])>
                    {{ $check['message'] }}
                    @if($check['status'] === 'found' && ! $website->last_event_at) Visits appear here as soon as someone opens the website. @endif
                </div>
                @endif
            </div>
            @endif
        </section>

        {{-- Recent page views --}}
        <section class="bg-white rounded-xl border border-gray-200 overflow-hidden" aria-labelledby="recent-h">
            <div class="px-6 pt-5 pb-3">
                <h3 id="recent-h" class="font-semibold text-gray-900">Latest page views received</h3>
                <p class="text-xs text-gray-500 mt-0.5">The 10 most recent, to confirm data is arriving. Times in {{ str_replace('_', ' ', $website->timezone) }}.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs text-gray-600">
                        <tr>
                            <th class="text-left px-4 py-2 font-semibold">When</th>
                            <th class="text-left px-4 py-2 font-semibold">Page</th>
                            <th class="text-left px-4 py-2 font-semibold">Country</th>
                            <th class="text-left px-4 py-2 font-semibold">Device</th>
                            <th class="text-left px-4 py-2 font-semibold">Came from</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($recent as $v)
                        <tr class="text-gray-800">
                            <td class="px-4 py-2 whitespace-nowrap text-gray-600">{{ $v->viewed_at->timezone($website->timezone)->format('j M, H:i') }}</td>
                            <td class="px-4 py-2 font-mono text-xs break-all">{{ $v->path }}</td>
                            <td class="px-4 py-2 whitespace-nowrap">{{ $v->country ? (\Locale::getDisplayRegion('-'.$v->country, 'en') ?: $v->country) : 'Unknown' }}</td>
                            <td class="px-4 py-2 whitespace-nowrap">{{ ucfirst($v->device) }} · {{ $v->browser }}</td>
                            <td class="px-4 py-2 whitespace-nowrap">{{ $sources[$v->source_type] ?? $v->source_type }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="px-4 py-8 text-center text-gray-500">Nothing received yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="px-6 py-3 text-xs text-gray-500 border-t border-gray-100">Country information: <a href="https://db-ip.com" class="underline underline-offset-2" rel="noopener">IP data by DB-IP</a>.</p>
        </section>
    </div>

    <div class="lg:col-span-2 space-y-6 min-w-0">
        {{-- Details --}}
        <section class="bg-white rounded-xl border border-gray-200 p-6" aria-labelledby="det-h">
            <h3 id="det-h" class="font-semibold text-gray-900">Details</h3>
            <dl class="mt-3 space-y-2 text-sm">
                @foreach([
                    'Description' => $website->description ?: '—',
                    'Category' => $website->category ?: '—',
                    'Owner' => $website->owner?->name ?: 'Not set',
                    'Time zone' => str_replace('_', ' ', $website->timezone),
                    'Detailed records kept' => $website->retentionMonths().' months',
                    'Visitor consent' => \Illuminate\Support\Str::before(\App\Analytics\Models\Website::CONSENT_MODES[$website->consentMode()], ':'),
                    'Registered' => $website->created_at?->timezone($website->timezone)->format('j M Y') ?? '—',
                ] as $dt => $dd)
                <div class="grid grid-cols-5 gap-2">
                    <dt class="col-span-2 text-gray-500">{{ $dt }}</dt>
                    <dd class="col-span-3 text-gray-900">{{ $dd }}</dd>
                </div>
                @endforeach
                <div class="grid grid-cols-5 gap-2">
                    <dt class="col-span-2 text-gray-500">Allowed domains</dt>
                    <dd class="col-span-3 text-gray-900 font-mono text-xs space-y-0.5">@foreach((array) $website->allowed_domains as $d)<div>{{ $d }}</div>@endforeach</dd>
                </div>
            </dl>
        </section>

        {{-- Who can see this website --}}
        @if($can['access'])
        <section class="bg-white rounded-xl border border-gray-200 p-6" aria-labelledby="acc-h">
            <h3 id="acc-h" class="font-semibold text-gray-900">Who can see this website</h3>
            <p class="mt-1 text-xs text-gray-500">Super Admins and central administrators see every website. Others see only the websites listed here. Website administrators can also change its settings; Analytics viewers can only look.</p>

            <ul class="mt-4 divide-y divide-gray-100">
                @forelse($assigned as $u)
                <li class="py-2.5 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <div class="text-sm font-medium text-gray-900 truncate">{{ $u->name }}</div>
                        <div class="text-xs text-gray-500">{{ $roles[$u->pivot->role] ?? $u->pivot->role }}</div>
                        @if(in_array($u->id, $withoutView))
                            <div class="text-xs text-amber-700 mt-0.5">Their role has no "Website analytics: View" permission, so they cannot open it yet.</div>
                        @endif
                    </div>
                    <form method="POST" action="{{ route('admin.websites.users.destroy', [$website, $u]) }}" onsubmit="return confirm('Remove {{ addslashes($u->name) }}\'s access to this website?')">
                        @csrf @method('DELETE')
                        <button type="submit" class="text-xs font-medium text-red-700 hover:underline">Remove</button>
                    </form>
                </li>
                @empty
                <li class="py-2.5 text-sm text-gray-500">Nobody else yet.</li>
                @endforelse
            </ul>

            @if($candidates->isNotEmpty())
            <form method="POST" action="{{ route('admin.websites.users.store', $website) }}" class="mt-4 pt-4 border-t border-gray-100 space-y-3">
                @csrf
                <div>
                    <label class="form-label text-xs" for="a-user">Give access to</label>
                    <select id="a-user" name="user_id" class="form-input py-2 text-sm" required>
                        <option value="">Choose a person…</option>
                        @foreach($candidates as $u)<option value="{{ $u->id }}">{{ $u->name }} ({{ $u->roleLabel() }})@if(in_array($u->id, $withoutView)) — no analytics permission @endif</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label text-xs" for="a-role">As</label>
                    <select id="a-role" name="role" class="form-input py-2 text-sm">
                        @foreach($roles as $key => $label)<option value="{{ $key }}" @selected($key === 'viewer')>{{ $label }}</option>@endforeach
                    </select>
                </div>
                <button type="submit" class="btn-primary py-2 px-4 text-sm">Give access</button>
            </form>
            @endif
        </section>
        @endif

        {{-- Tracking ID, archive, delete --}}
        @if($can['edit'] || $can['archive'])
        <section class="bg-white rounded-xl border border-red-200 p-6 space-y-5" aria-labelledby="dz-h">
            <h3 id="dz-h" class="font-semibold text-gray-900">Tracking ID and removal</h3>

            @if($can['edit'] && ! $archived)
            <div>
                <p class="text-sm text-gray-600">Make a new tracking ID if the old one is being misused. The old ID stops working at once{{ $website->is_own_site ? '; this site switches over automatically' : ', so paste the new snippet into the website straight away' }}.</p>
                <form method="POST" action="{{ route('admin.websites.regenerate', $website) }}" class="mt-2"
                      onsubmit="return confirm('Make a new tracking ID? The current one ({{ $website->tracking_id }}) stops working immediately.')">
                    @csrf
                    <button type="submit" class="btn-secondary py-2 px-4 text-sm">Regenerate tracking ID</button>
                </form>
            </div>
            @endif

            @if($can['archive'] && ! $website->is_own_site)
                @if(! $archived)
                <div>
                    <p class="text-sm text-gray-600">Archiving stops tracking and hides the website from the list. Its data is kept and it can be restored.</p>
                    <form method="POST" action="{{ route('admin.websites.archive', $website) }}" class="mt-2" onsubmit="return confirm('Archive {{ addslashes($website->name) }}?')">
                        @csrf @method('PATCH')
                        <button type="submit" class="btn-secondary py-2 px-4 text-sm">Archive website</button>
                    </form>
                </div>
                @else
                <div class="flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('admin.websites.restore', $website) }}">
                        @csrf @method('PATCH')
                        <button type="submit" class="btn-secondary py-2 px-4 text-sm">Restore website</button>
                    </form>
                </div>
                <div>
                    <p class="text-sm text-gray-600">Delete the website and <strong>all of its analytics data</strong> for good. This cannot be undone.</p>
                    <form method="POST" action="{{ route('admin.websites.destroy', $website) }}" class="mt-2 space-y-2">
                        @csrf @method('DELETE')
                        <label class="form-label text-xs" for="del-name">Type <strong>{{ $website->name }}</strong> to confirm</label>
                        <input id="del-name" type="text" name="confirm_name" class="form-input py-2 text-sm" autocomplete="off" required>
                        @error('confirm_name')<p class="text-xs text-red-700">{{ $message }}</p>@enderror
                        <button type="submit" class="rounded-xl bg-red-700 hover:bg-red-800 text-white text-sm font-semibold py-2 px-4">Delete permanently</button>
                    </form>
                </div>
                @endif
            @endif
        </section>
        @endif
    </div>
</div>
@endsection
