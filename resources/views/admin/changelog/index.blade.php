@extends('layouts.admin')

@section('title', 'System Changelog')
@section('page_title', 'System Changelog')

@php
    $cats = \App\Models\ChangelogEntry::CATEGORIES;
    $p = $report->params();
    $unitLabel = ['month' => 'Month', 'week' => 'Week', 'day' => 'Day'][$breakdown['unit']];
@endphp

@section('content')

{{-- Header tiles (hidden entries excluded) --}}
<div class="grid grid-cols-2 sm:grid-cols-5 gap-3 mb-6">
    @foreach($tiles as $label => $n)
    <div class="bg-white rounded-xl border border-gray-200 p-4">
        <div class="text-xs text-gray-500 uppercase tracking-wide">{{ $label }}</div>
        <div class="text-2xl font-bold text-gray-900 mt-1 tabular-nums">{{ number_format($n) }}</div>
    </div>
    @endforeach
</div>

{{-- Filters --}}
<div class="bg-white rounded-xl border border-gray-200 p-4 mb-6" x-data="{ period: @js($report->period) }">
    <form method="GET" class="flex flex-wrap gap-3 items-end">
        <div>
            <label class="form-label text-xs" for="c-period">Period</label>
            <select id="c-period" name="period" x-model="period" class="form-input py-2 text-sm">
                @foreach(\App\Services\ChangelogReport::PERIODS as $value => $label)
                <option value="{{ $value }}" @selected($report->period === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div x-show="period !== 'range'">
            <label class="form-label text-xs" for="c-date">Date</label>
            <input id="c-date" type="date" name="date" value="{{ $report->anchor->toDateString() }}" class="form-input py-2 text-sm" :disabled="period === 'range'">
        </div>
        <div x-show="period === 'range'" x-cloak>
            <label class="form-label text-xs" for="c-from">From</label>
            <input id="c-from" type="date" name="from" value="{{ $report->from->toDateString() }}" class="form-input py-2 text-sm" :disabled="period !== 'range'">
        </div>
        <div x-show="period === 'range'" x-cloak>
            <label class="form-label text-xs" for="c-to">To</label>
            <input id="c-to" type="date" name="to" value="{{ $report->to->toDateString() }}" class="form-input py-2 text-sm" :disabled="period !== 'range'">
        </div>
        <div>
            <label class="form-label text-xs" for="c-q">Search</label>
            <input id="c-q" type="search" name="q" value="{{ $report->search }}" maxlength="100" class="form-input py-2 text-sm" placeholder="Title, summary, description">
        </div>
        <div>
            <label class="form-label text-xs" for="c-cat">Category</label>
            <select id="c-cat" name="category" class="form-input py-2 text-sm">
                <option value="">All categories</option>
                @foreach($cats as $key => [$label])
                <option value="{{ $key }}" @selected($report->category === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="form-label text-xs" for="c-group">List by</label>
            <select id="c-group" name="group" class="form-input py-2 text-sm">
                <option value="day" @selected($report->group === 'day')>Day</option>
                <option value="deploy" @selected($report->group === 'deploy')>Deploy (what went live together)</option>
            </select>
        </div>
        @if($canEdit)
        <label class="flex items-center gap-2 text-sm text-gray-700 pb-2">
            <input type="checkbox" name="show_hidden" value="1" class="rounded border-gray-300 text-forest-700" @checked($report->showHidden)>
            Show hidden{{ $hiddenCount && ! $report->showHidden ? '' : '' }}
        </label>
        @endif
        <button type="submit" class="btn-primary py-2 px-4 text-sm">Apply</button>
        <a href="{{ route('admin.changelog.index') }}" class="btn-secondary py-2 px-4 text-sm">Reset</a>
        <div class="ml-auto flex gap-2">
            <a href="{{ route('admin.changelog.export', ['format' => 'xlsx'] + $p) }}" class="btn-secondary py-2 px-4 text-sm">Excel</a>
            <a href="{{ route('admin.changelog.export', ['format' => 'pdf'] + $p) }}" class="btn-secondary py-2 px-4 text-sm">PDF</a>
        </div>
    </form>
</div>

{{-- Period heading with previous / next --}}
<div class="flex items-center justify-between gap-3 mb-4">
    <div class="flex items-center gap-2">
        @if($prev = $report->step(-1))
        <a href="{{ route('admin.changelog.index', array_merge($p, ['date' => $prev, 'page' => null])) }}" class="btn-secondary py-1.5 px-2.5 text-sm" aria-label="Previous period"><x-icon name="arrow-left" class="w-4 h-4" /></a>
        @endif
        <h2 class="font-display font-bold text-lg text-gray-900">{{ $report->label() }}</h2>
        @if($next = $report->step(1))
        <a href="{{ route('admin.changelog.index', array_merge($p, ['date' => $next, 'page' => null])) }}" class="btn-secondary py-1.5 px-2.5 text-sm" aria-label="Next period"><x-icon name="arrow-right" class="w-4 h-4" /></a>
        @endif
    </div>
    @if($canEdit)
    <button type="button" onclick="document.getElementById('add-entry').open = true; document.getElementById('add-entry').scrollIntoView({behavior: 'smooth'})" class="btn-primary py-2 px-4 text-sm">+ Add manual entry</button>
    @endif
</div>

<div class="space-y-6 mb-6">
    {{-- Summary --}}
    <div class="bg-white rounded-xl border border-gray-200 p-5 flex flex-col lg:flex-row gap-6">
        <div class="lg:w-56 shrink-0">
            <h3 class="font-display font-bold text-gray-900">Summary</h3>
            <div class="text-3xl font-bold text-gray-900 tabular-nums mt-2">{{ number_format($summary['total']) }} <span class="text-sm font-normal text-gray-500">{{ Str::plural('change', $summary['total']) }}</span></div>
        </div>
        <ul class="flex-1 grid grid-cols-2 sm:grid-cols-4 gap-x-6 gap-y-2 text-sm content-start">
            @foreach($cats as $key => [$label, $badge])
            <li class="flex items-center justify-between gap-2">
                <span class="badge {{ $badge }}">{{ $label }}</span>
                <span class="tabular-nums font-medium text-gray-900">{{ $summary['by_category'][$key] }}</span>
            </li>
            @endforeach
        </ul>
        <dl class="lg:w-72 shrink-0 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-sm lg:border-l lg:border-gray-100 lg:pl-6">
            <dt class="text-gray-500">Files changed</dt><dd class="text-right tabular-nums">{{ number_format($summary['files']) }}</dd>
            <dt class="text-gray-500">Lines</dt><dd class="text-right tabular-nums"><span class="text-green-700">+{{ number_format($summary['insertions']) }}</span> / <span class="text-red-700">−{{ number_format($summary['deletions']) }}</span></dd>
            <dt class="text-gray-500">Active days</dt><dd class="text-right tabular-nums">{{ $summary['active_days'] }}</dd>
            <dt class="text-gray-500">Deployed</dt><dd class="text-right tabular-nums">{{ $summary['deployed'] }}</dd>
            <dt class="text-gray-500">Added by hand</dt><dd class="text-right tabular-nums">{{ $summary['manual'] }}</dd>
        </dl>
    </div>

    {{-- Breakdown: table with a bar per row --}}
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="px-5 pt-5 pb-3 flex items-baseline justify-between">
            <h3 class="font-display font-bold text-gray-900">Breakdown by {{ strtolower($unitLabel) }}</h3>
            <span class="text-xs text-gray-500">Hidden entries are not counted</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-y border-gray-200 text-xs text-gray-600 uppercase tracking-wide">
                    <tr>
                        <th class="text-left px-4 py-2 font-semibold">{{ $unitLabel }}</th>
                        <th class="text-left px-2 py-2 font-semibold w-1/4">Changes</th>
                        @foreach($cats as [$label])
                        <th class="text-right px-2 py-2 font-semibold whitespace-nowrap normal-case">{{ $label }}</th>
                        @endforeach
                        <th class="text-right px-4 py-2 font-semibold">Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @foreach($breakdown['rows'] as $row)
                    <tr class="{{ $row['total'] ? '' : 'text-gray-400' }}">
                        <td class="px-4 py-1.5 whitespace-nowrap">{{ $row['label'] }}</td>
                        <td class="px-2 py-1.5">
                            <div class="h-2.5 rounded-r bg-forest-600" style="width: {{ $row['total'] ? max(2, round($row['total'] / $breakdown['max'] * 100)) : 0 }}%"
                                 title="{{ $row['label'] }}: {{ $row['total'] }} {{ Str::plural('change', $row['total']) }}"></div>
                        </td>
                        @foreach($cats as $key => $c)
                        <td class="text-right px-2 py-1.5 tabular-nums">{{ $row['counts'][$key] ?: '·' }}</td>
                        @endforeach
                        <td class="text-right px-4 py-1.5 tabular-nums font-semibold">{{ $row['total'] }}</td>
                    </tr>
                    @endforeach
                </tbody>
                <tfoot class="bg-gray-50 border-t border-gray-200 font-semibold">
                    <tr>
                        <td class="px-4 py-2">Total</td>
                        <td></td>
                        @foreach($cats as $key => $c)
                        <td class="text-right px-2 py-2 tabular-nums">{{ $breakdown['totals'][$key] }}</td>
                        @endforeach
                        <td class="text-right px-4 py-2 tabular-nums">{{ $breakdown['total'] }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

{{-- Add a manual entry --}}
@if($canEdit)
<details id="add-entry" class="bg-white rounded-xl border border-gray-200 p-5 mb-6" @if($errors->hasAny(['date', 'time', 'summary', 'category', 'description']) && ! old('_entry')) open @endif>
    <summary class="font-display font-bold text-gray-900 cursor-pointer">Add manual entry <span class="font-sans font-normal text-sm text-gray-500">– work done outside the code (server settings, content, emails…)</span></summary>
    <form method="POST" action="{{ route('admin.changelog.store') }}" class="mt-4 grid grid-cols-1 sm:grid-cols-4 gap-3">
        @csrf
        <div>
            <label class="form-label text-xs" for="m-date">Date</label>
            <input id="m-date" type="date" name="date" required value="{{ old('date', now(\App\Models\ChangelogEntry::DISPLAY_TIMEZONE)->toDateString()) }}" class="form-input py-2 text-sm">
            @error('date')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="form-label text-xs" for="m-time">Time (optional)</label>
            <input id="m-time" type="time" name="time" value="{{ old('time') }}" placeholder="09:00" class="form-input py-2 text-sm">
            @error('time')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
        <div class="sm:col-span-2">
            <label class="form-label text-xs" for="m-category">Category</label>
            <select id="m-category" name="category" class="form-input py-2 text-sm">
                @foreach($cats as $key => [$label])
                <option value="{{ $key }}" @selected(old('category', 'data_ops') === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="sm:col-span-4">
            <label class="form-label text-xs" for="m-summary">Summary <span class="text-red-500">*</span></label>
            <input id="m-summary" type="text" name="summary" required maxlength="255" value="{{ old('summary') }}" class="form-input py-2 text-sm" placeholder="e.g. Reservations mailbox added to new-enquiry alerts">
            @error('summary')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
        <div class="sm:col-span-4">
            <label class="form-label text-xs" for="m-description">Description</label>
            <textarea id="m-description" name="description" rows="3" maxlength="5000" class="form-input text-sm">{{ old('description') }}</textarea>
        </div>
        <div class="sm:col-span-4"><button type="submit" class="btn-primary py-2 px-4 text-sm">Add entry</button></div>
    </form>
</details>
@endif

{{-- The list --}}
<div class="space-y-6">
    @forelse($groups as $group)
    <section>
        <h3 class="text-xs font-semibold text-gray-500 uppercase tracking-wider mb-2 px-1">{{ $group['label'] }} <span class="font-normal normal-case">· {{ count($group['entries']) }}</span></h3>
        <div class="bg-white rounded-xl border border-gray-200 divide-y divide-gray-100">
            @foreach($group['entries'] as $e)
            <article class="p-4 sm:p-5 {{ $e->hidden ? 'opacity-55 bg-gray-50' : '' }}">
                <div class="flex flex-wrap items-start gap-x-3 gap-y-1">
                    <span class="badge {{ $e->category_badge }} shrink-0">{{ $e->category_label }}</span>
                    @if($e->hidden)<span class="badge bg-gray-200 text-gray-700">Hidden{{ $e->internal ? ' · internal' : '' }}</span>@endif
                    <h4 class="font-semibold text-gray-900 min-w-0 flex-1">{{ $e->display_title }}</h4>
                </div>
                @if($e->summary && $e->summary !== $e->title && ! $e->isManual())
                <div class="text-xs text-gray-500 mt-1">Commit: {{ $e->title }}</div>
                @endif
                @if($e->description)
                <div class="mt-2 text-sm text-gray-700 whitespace-pre-line line-clamp-6">{{ $e->description }}</div>
                @endif
                <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-500">
                    <span>{{ $e->local_committed_at->format($report->group === 'deploy' ? 'j M Y, H:i' : 'H:i') }}</span>
                    @if($e->author_name)<span>{{ $e->author_name }}</span>@endif
                    @if($e->isManual())
                    <span class="font-medium text-gray-600">Manual</span>
                    @elseif($url = $e->commitUrl())
                    <a href="{{ $url }}" target="_blank" rel="noopener" class="font-mono text-forest-700 hover:underline">{{ $e->short_hash }}</a>
                    @else
                    <span class="font-mono">{{ $e->short_hash }}</span>
                    @endif
                    @unless($e->isManual())
                    <span class="tabular-nums">{{ $e->files_changed }} {{ Str::plural('file', $e->files_changed) }} · <span class="text-green-700">+{{ number_format($e->insertions) }}</span> <span class="text-red-700">−{{ number_format($e->deletions) }}</span></span>
                    <span>{{ $e->deployed_at ? 'Deployed ' . $e->local_deployed_at->format('j M Y, H:i') : 'Deployed: not yet' }}</span>
                    @endunless
                </div>

                @if($canEdit)
                <details class="mt-3" @if(old('_entry') == $e->id) open @endif>
                    <summary class="text-xs font-medium text-forest-700 cursor-pointer">Edit</summary>
                    <form method="POST" action="{{ route('admin.changelog.update', $e) }}" class="mt-3 grid grid-cols-1 sm:grid-cols-3 gap-3">
                        @csrf @method('PATCH')
                        <input type="hidden" name="_entry" value="{{ $e->id }}">
                        <div class="sm:col-span-2">
                            <label class="form-label text-xs" for="e-sum-{{ $e->id }}">Summary for admins{{ $e->isManual() ? ' *' : '' }}</label>
                            <input id="e-sum-{{ $e->id }}" type="text" name="summary" maxlength="255" value="{{ $e->summary }}" {{ $e->isManual() ? 'required' : '' }} class="form-input py-2 text-sm" placeholder="{{ $e->title }}">
                        </div>
                        <div>
                            <label class="form-label text-xs" for="e-cat-{{ $e->id }}">Category</label>
                            <select id="e-cat-{{ $e->id }}" name="category" class="form-input py-2 text-sm">
                                @foreach($cats as $key => [$label])
                                <option value="{{ $key }}" @selected($e->category === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-3">
                            <label class="form-label text-xs" for="e-desc-{{ $e->id }}">Description</label>
                            <textarea id="e-desc-{{ $e->id }}" name="description" rows="3" maxlength="5000" class="form-input text-sm">{{ $e->description }}</textarea>
                        </div>
                        <div class="sm:col-span-3 flex flex-wrap items-center gap-4">
                            <label class="flex items-center gap-2 text-sm text-gray-700">
                                <input type="hidden" name="hidden" value="0">
                                <input type="checkbox" name="hidden" value="1" class="rounded border-gray-300 text-forest-700" @checked($e->hidden)>
                                Hidden (not shown or counted)
                            </label>
                            <button type="submit" class="btn-primary py-1.5 px-3 text-sm">Save</button>
                        </div>
                    </form>
                    @if($e->isManual())
                    <form method="POST" action="{{ route('admin.changelog.destroy', $e) }}" class="mt-2" onsubmit="return confirm('Delete this entry?')">
                        @csrf @method('DELETE')
                        <button type="submit" class="text-xs text-red-700 hover:underline">Delete this entry</button>
                    </form>
                    @endif
                </details>
                @endif
            </article>
            @endforeach
        </div>
    </section>
    @empty
    <div class="bg-white rounded-xl border border-gray-200 p-10 text-center text-gray-500">No changes in this period{{ $report->search || $report->category ? ' match these filters' : '' }}.</div>
    @endforelse
</div>

@if($entries->hasPages())
<div class="mt-6">{{ $entries->links() }}</div>
@endif

@endsection
