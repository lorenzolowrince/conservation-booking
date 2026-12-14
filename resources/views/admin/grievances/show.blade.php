@extends('layouts.admin')

@section('title', 'Complaint ' . $g->reference)
@section('page_title', 'Complaint: ' . $g->reference)

@use('App\Models\Grievance')
@use('App\Models\GrievanceUpdate')

@php
    $tz = \App\Services\SystemStatus::DISPLAY_TIMEZONE;
    $statuses = Grievance::STATUSES;
    // Statuses this person may choose: review statuses, plus Closed (and reopening) for managers.
    $choices = collect($statuses)->only(array_merge(Grievance::REVIEW_STATUSES, $canApprove ? [Grievance::CLOSED] : []));
    if (! $canApprove && $g->isFinished()) {
        $choices = collect();
    }
    $replySubject = "Re: Your complaint {$g->reference}";
    $box = 'bg-white rounded-xl border border-gray-200 p-6';
    $label = 'text-xs text-gray-400 uppercase tracking-wide mb-0.5';
@endphp

@section('content')

<a href="{{ route('admin.grievances.index') }}" class="inline-flex items-center gap-1.5 text-sm text-forest-700 hover:underline mb-5">
    <x-icon name="arrow-left" class="w-4 h-4" /> All complaints
</a>

@if($errors->any())
    <div class="mb-5 rounded-xl bg-red-50 ring-1 ring-red-200 p-4 text-sm text-red-800" role="alert">
        @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
    </div>
@endif

<div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
    <div class="xl:col-span-2 space-y-6">

        {{-- Complaint --}}
        <section class="{{ $box }}">
            <div class="flex flex-wrap items-start justify-between gap-3 mb-5">
                <div>
                    <p class="text-xs font-semibold text-forest-700">{{ $g->reference }} · {{ $g->category_label }}</p>
                    <h2 class="font-display font-bold text-lg text-gray-900 mt-1 break-words">{{ $g->subject }}</h2>
                </div>
                <div class="flex items-center gap-2">
                    <span class="text-xs {{ Grievance::PRIORITY_CLASSES[$g->priority] ?? '' }}">{{ $g->priority_label }} priority</span>
                    <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold ring-1 {{ Grievance::STATUS_BADGES[$g->status] ?? '' }}">{{ $g->status_label }}</span>
                </div>
            </div>

            <dl class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
                <div><dt class="{{ $label }}">Conservation area</dt><dd class="font-semibold text-gray-900">{{ $g->conservationArea?->name ?? 'Not area-specific' }}</dd></div>
                <div><dt class="{{ $label }}">Visit date</dt><dd class="font-semibold text-gray-900">{{ $g->visit_date?->format('D, d M Y') ?? 'Not given' }}</dd></div>
                <div><dt class="{{ $label }}">Submitted</dt><dd class="font-semibold text-gray-900">{{ $g->created_at->timezone($tz)->format('d M Y, h:i A') }}</dd></div>
            </dl>

            <div class="mt-5 pt-5 border-t border-gray-100">
                <div class="{{ $label }} mb-1">Complaint description</div>
                <div class="text-gray-800 text-sm bg-gray-50 rounded-lg p-3 whitespace-pre-line break-words">{{ $g->description }}</div>
            </div>
            <div class="mt-4">
                <div class="{{ $label }} mb-1">Expected resolution</div>
                @if($g->expected_resolution)
                    <div class="text-gray-800 text-sm bg-gray-50 rounded-lg p-3 whitespace-pre-line break-words">{{ $g->expected_resolution }}</div>
                @else
                    <p class="text-sm text-gray-500">Not given.</p>
                @endif
            </div>

            {{-- Attachments --}}
            <div class="mt-5 pt-5 border-t border-gray-100">
                <div class="{{ $label }} mb-2">Supporting documents ({{ $g->attachments->count() }})</div>
                @if($g->attachments->isEmpty())
                    <p class="text-sm text-gray-500">No files attached.</p>
                @else
                    <ul class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        @foreach($g->attachments as $a)
                        <li class="flex items-center gap-3 rounded-lg ring-1 ring-gray-200 px-3 py-2 text-sm">
                            <x-icon name="receipt" class="w-4 h-4 text-gray-500" />
                            <span class="flex-1 min-w-0">
                                <span class="block truncate text-gray-800">{{ $a->original_name }}</span>
                                <span class="block text-xs text-gray-500">{{ strtoupper(pathinfo($a->original_name, PATHINFO_EXTENSION)) }} · {{ $a->size_label }}</span>
                            </span>
                            @if($a->isImage())
                                <a href="{{ route('admin.grievances.attachment', [$g, $a, 'inline' => 1]) }}" target="_blank" rel="noopener" class="text-xs font-semibold text-forest-700 hover:underline">View</a>
                            @endif
                            <a href="{{ route('admin.grievances.attachment', [$g, $a]) }}" class="text-xs font-semibold text-forest-700 hover:underline">Download</a>
                        </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </section>

        {{-- Resolution --}}
        @if($g->resolved_at)
        <section class="{{ $box }} border-forest-200">
            <h2 class="font-display font-bold text-gray-900 mb-4">Resolution</h2>
            <dl class="space-y-4 text-sm">
                <div><dt class="{{ $label }}">Resolution summary</dt><dd class="text-gray-800 whitespace-pre-line">{{ $g->resolution_summary }}</dd></div>
                <div><dt class="{{ $label }}">Action taken</dt><dd class="text-gray-800 whitespace-pre-line">{{ $g->action_taken }}</dd></div>
                <div><dt class="{{ $label }}">Final response sent to the complainant</dt><dd class="text-gray-800 whitespace-pre-line bg-forest-50/60 rounded-lg p-3">{{ $g->final_response }}</dd></div>
            </dl>
            <p class="text-xs text-gray-500 mt-4">Resolved {{ $g->resolved_at->timezone($tz)->format('d M Y, h:i A') }}@if($g->resolved_by) by {{ \App\Models\User::find($g->resolved_by)?->name }}@endif.</p>
        </section>
        @endif

        {{-- History --}}
        <section class="{{ $box }}">
            <h2 class="font-display font-bold text-gray-900 mb-1">Activity history and internal remarks</h2>
            <p class="text-xs text-gray-500 mb-4">Internal remarks are never shown or sent to the complainant. Items marked “Sent to complainant” were emailed to them.</p>
            <ol class="space-y-4 text-sm">
                @forelse($g->updates->sortByDesc(fn ($u) => [$u->created_at, $u->id]) as $u)
                <li class="flex gap-3">
                    <span class="text-xs text-gray-500 whitespace-nowrap w-32 shrink-0 pt-0.5">{{ $u->created_at->timezone($tz)->format('d M Y H:i') }}</span>
                    <div class="flex-1 min-w-0">
                        <p class="text-gray-800">
                            @switch($u->type)
                                @case(GrievanceUpdate::STATUS)
                                    @if($u->from_value)Status: {{ $statuses[$u->from_value] ?? $u->from_value }} → <strong>{{ $statuses[$u->to_value] ?? $u->to_value }}</strong>@else<strong>{{ $statuses[$u->to_value] ?? $u->to_value }}</strong>@endif
                                    @break
                                @case(GrievanceUpdate::ASSIGNMENT)
                                    Assigned to <strong>{{ $u->to_value }}</strong>@if($u->from_value && $u->from_value !== 'nobody') (was {{ $u->from_value }})@endif
                                    @break
                                @case(GrievanceUpdate::AREA)
                                    Conservation area: {{ $u->from_value }} → <strong>{{ $u->to_value }}</strong>
                                    @break
                                @case(GrievanceUpdate::PRIORITY)
                                    Priority: {{ Grievance::PRIORITIES[$u->from_value] ?? $u->from_value }} → <strong>{{ Grievance::PRIORITIES[$u->to_value] ?? $u->to_value }}</strong>
                                    @break
                                @case(GrievanceUpdate::REMARK)
                                    <span class="inline-flex rounded px-1.5 py-0.5 text-[11px] font-semibold bg-gray-100 text-gray-700 mr-1">Internal</span><strong>{{ Grievance::REMARK_KINDS[$u->kind] ?? 'Remark' }}</strong>
                                    @break
                                @case(GrievanceUpdate::RESPONSE)
                                    <span class="inline-flex rounded px-1.5 py-0.5 text-[11px] font-semibold bg-forest-50 text-forest-800 ring-1 ring-forest-200 mr-1">Sent to complainant</span><strong>Response</strong>
                                    @break
                                @case(GrievanceUpdate::RESOLUTION)
                                    <span class="inline-flex rounded px-1.5 py-0.5 text-[11px] font-semibold bg-gray-100 text-gray-700 mr-1">Internal</span><strong>Resolution recorded</strong>
                                    @break
                            @endswitch
                            <span class="text-gray-500">— {{ $u->user?->name ?? 'Website' }}</span>
                        </p>
                        @if($u->body)
                            <div class="mt-1 text-gray-700 whitespace-pre-line break-words {{ $u->internal ? 'bg-gray-50' : 'bg-forest-50/60' }} rounded-lg px-3 py-2">{{ $u->body }}</div>
                        @endif
                    </div>
                </li>
                @empty
                <li class="text-gray-500">No history.</li>
                @endforelse
            </ol>

            @if($canEdit)
            <form method="POST" action="{{ route('admin.grievances.remark', $g) }}" class="mt-6 pt-5 border-t border-gray-100">
                @csrf
                <h3 class="font-semibold text-gray-900 text-sm mb-3">Add an internal remark</h3>
                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                    <div>
                        <label for="r-kind" class="form-label text-xs">Type</label>
                        <select id="r-kind" name="kind" class="form-input text-sm">
                            @foreach(Grievance::REMARK_KINDS as $key => $text)<option value="{{ $key }}" @selected(old('kind') === $key)>{{ $text }}</option>@endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-3">
                        <label for="r-body" class="form-label text-xs">Remark <span class="font-normal text-gray-500">(staff only)</span></label>
                        <textarea id="r-body" name="body" rows="3" required maxlength="10000" class="form-input text-sm" placeholder="Investigation notes, actions taken, findings, recommendations or a proposed resolution.">{{ old('body') }}</textarea>
                    </div>
                </div>
                <button type="submit" class="btn-primary py-2 px-4 text-sm mt-3">Add remark</button>
            </form>
            @endif
        </section>
    </div>

    <aside class="space-y-6">
        {{-- Complainant --}}
        <section class="{{ $box }}">
            <h2 class="font-display font-bold text-gray-900 mb-4">Complainant</h2>
            <dl class="space-y-3 text-sm">
                <div><dt class="{{ $label }}">Full name</dt><dd class="font-semibold text-gray-900 break-words">{{ $g->name }}</dd></div>
                <div><dt class="{{ $label }}">Email</dt><dd><a href="mailto:{{ $g->email }}?subject={{ rawurlencode($replySubject) }}" class="font-semibold text-forest-700 hover:underline break-all">{{ $g->email }}</a></dd></div>
                <div><dt class="{{ $label }}">Contact number</dt><dd><a href="tel:{{ preg_replace('/[^+\d]/', '', $g->phone) }}" class="font-semibold text-forest-700 hover:underline">{{ $g->phone }}</a></dd></div>
                <div>
                    <dt class="{{ $label }}">Related booking</dt>
                    <dd>
                        @if(! $g->booking_ref)
                            <span class="text-gray-500">None given</span>
                        @elseif($g->booking && $canSeeBooking)
                            <a href="{{ route('admin.bookings.show', $g->booking) }}" class="font-semibold text-forest-700 hover:underline">{{ $g->booking->booking_ref }}</a>
                            <span class="block text-xs text-gray-600 mt-0.5">
                                {{ $g->booking->contact_name }} · {{ $g->booking->check_in_date?->format('d M Y') }}@if($g->booking->check_out_date && ! $g->booking->check_out_date->equalTo($g->booking->check_in_date)) – {{ $g->booking->check_out_date->format('d M Y') }}@endif · {{ ucfirst($g->booking->status) }}
                            </span>
                        @elseif($g->booking)
                            <span class="font-semibold text-gray-900">{{ $g->booking_ref }}</span>
                            <span class="block text-xs text-gray-500">A booking in an area you do not have access to.</span>
                        @else
                            <span class="font-semibold text-gray-900">{{ $g->booking_ref }}</span>
                            <span class="block text-xs text-gray-500">No longer found.</span>
                        @endif
                    </dd>
                </div>
            </dl>
            <a href="mailto:{{ $g->email }}?subject={{ rawurlencode($replySubject) }}" class="btn-secondary w-full justify-center mt-5 py-2 text-sm"><x-icon name="mail" class="w-4 h-4" /> Email the complainant</a>
        </section>

        {{-- Status --}}
        @if($canEdit && $choices->isNotEmpty())
        <form method="POST" action="{{ route('admin.grievances.status', $g) }}" class="{{ $box }}"
              x-data="{ status: @js(old('status', $g->status)) }"
              @submit="if (status === 'closed' && !confirm('Close complaint {{ $g->reference }}? Handling will be marked as complete.')) $event.preventDefault()">
            @csrf @method('PATCH')
            <h2 class="font-display font-bold text-gray-900 mb-4">Update status</h2>
            <label for="s-status" class="form-label">Status</label>
            <select id="s-status" name="status" x-model="status" class="form-input">
                @if(! $choices->has($g->status))<option value="{{ $g->status }}" disabled>{{ $g->status_label }} (current)</option>@endif
                @foreach($choices as $key => $text)
                    <option value="{{ $key }}">{{ $text }}{{ $key === $g->status ? ' (current)' : '' }}</option>
                @endforeach
            </select>
            @if($g->isFinished())<p class="text-xs text-gray-500 mt-1">Choosing a review status reopens the complaint.</p>@endif

            <label for="s-message" class="form-label mt-4">Message to the complainant <span class="font-normal text-gray-500">(optional)</span></label>
            <textarea id="s-message" name="message" rows="3" maxlength="5000" class="form-input text-sm" placeholder="e.g. Please send us a copy of your payment receipt.">{{ old('message') }}</textarea>
            <p class="text-xs text-gray-500 mt-1">Included in the status email. Not for internal notes.</p>

            <label class="flex items-center gap-2 mt-3 text-sm text-gray-700">
                <input type="hidden" name="notify" value="0">
                <input type="checkbox" name="notify" value="1" checked class="rounded border-gray-300 text-forest-700"> Email the complainant about this change
            </label>
            <button type="submit" class="btn-primary w-full justify-center mt-4">Update status</button>
        </form>
        @endif

        {{-- Assignment --}}
        @if($canApprove)
        <form method="POST" action="{{ route('admin.grievances.assign', $g) }}" class="{{ $box }}">
            @csrf
            <h2 class="font-display font-bold text-gray-900 mb-4">Assignment</h2>
            <label for="a-officer" class="form-label">Assigned officer</label>
            <select id="a-officer" name="assigned_to" class="form-input">
                <option value="">Not assigned</option>
                @foreach($officers as $o)<option value="{{ $o->id }}" @selected((int) old('assigned_to', $g->assigned_to) === $o->id)>{{ $o->name }} ({{ $o->roleLabel() }})</option>@endforeach
            </select>
            <p class="text-xs text-gray-500 mt-1">Staff who can work on complaints in this conservation area. They are emailed when assigned.</p>

            <label for="a-dept" class="form-label mt-4">Responsible department</label>
            <input id="a-dept" name="assigned_department" maxlength="120" value="{{ old('assigned_department', $g->assigned_department) }}" class="form-input" placeholder="e.g. Reservations, DVCA Operations">

            <label for="a-area" class="form-label mt-4">Conservation area</label>
            <select id="a-area" name="area" class="form-input">
                @if($g->conservation_area_id && ! $assignAreas->contains('id', $g->conservation_area_id))
                    <option value="{{ $g->conservation_area_id }}" selected>{{ $g->conservationArea?->short_name }}</option>
                @endif
                @foreach($assignAreas as $a)<option value="{{ $a->id }}" @selected((string) old('area', $g->conservation_area_id) === (string) $a->id)>{{ $a->short_name }}</option>@endforeach
                @if($canClearArea || ! $g->conservation_area_id)<option value="none" @selected(! $g->conservation_area_id)>Not area-specific</option>@endif
            </select>

            <label for="a-priority" class="form-label mt-4">Priority</label>
            <select id="a-priority" name="priority" class="form-input">
                @foreach(Grievance::PRIORITIES as $key => $text)<option value="{{ $key }}" @selected(old('priority', $g->priority) === $key)>{{ $text }}</option>@endforeach
            </select>

            <label for="a-remark" class="form-label mt-4">Internal remarks <span class="font-normal text-gray-500">(optional)</span></label>
            <textarea id="a-remark" name="remark" rows="2" maxlength="5000" class="form-input text-sm" placeholder="Instructions for the officer"></textarea>

            <button type="submit" class="btn-primary w-full justify-center mt-4">Save assignment</button>
            @if($g->assigned_at)
                <p class="text-xs text-gray-500 mt-3">Assigned {{ $g->assigned_at->timezone($tz)->format('d M Y, h:i A') }}@if($g->assigned_by) by {{ \App\Models\User::find($g->assigned_by)?->name }}@endif.</p>
            @endif
        </form>
        @elseif($g->officer)
        <section class="{{ $box }}">
            <h2 class="font-display font-bold text-gray-900 mb-2">Assignment</h2>
            <p class="text-sm text-gray-800">{{ $g->officer->name }}@if($g->assigned_department) · {{ $g->assigned_department }}@endif</p>
            @if($g->assigned_at)<p class="text-xs text-gray-500 mt-1">Since {{ $g->assigned_at->timezone($tz)->format('d M Y') }}</p>@endif
        </section>
        @endif

        {{-- Resolve --}}
        @if($canApprove && $g->status !== Grievance::CLOSED)
        <form method="POST" action="{{ route('admin.grievances.resolve', $g) }}" class="{{ $box }} border-forest-200"
              onsubmit="return confirm('Resolve complaint {{ $g->reference }} and email the final response to the complainant?')">
            @csrf
            <h2 class="font-display font-bold text-gray-900 mb-1">{{ $g->resolved_at ? 'Update resolution' : 'Resolve complaint' }}</h2>
            <p class="text-xs text-gray-500 mb-4">Marks the complaint Resolved and emails the final response to the complainant.</p>

            <label for="v-summary" class="form-label">Resolution summary <span class="font-normal text-gray-500">(internal)</span></label>
            <textarea id="v-summary" name="resolution_summary" rows="3" required maxlength="5000" class="form-input text-sm">{{ old('resolution_summary', $g->resolution_summary) }}</textarea>

            <label for="v-action" class="form-label mt-3">Action taken <span class="font-normal text-gray-500">(internal)</span></label>
            <textarea id="v-action" name="action_taken" rows="3" required maxlength="5000" class="form-input text-sm">{{ old('action_taken', $g->action_taken) }}</textarea>

            <label for="v-response" class="form-label mt-3">Final response to the complainant</label>
            <textarea id="v-response" name="final_response" rows="5" required maxlength="10000" class="form-input text-sm" placeholder="This is emailed to the complainant.">{{ old('final_response', $g->final_response) }}</textarea>

            <button type="submit" class="btn-earth w-full justify-center mt-4">{{ $g->resolved_at ? 'Update and resend response' : 'Resolve and send response' }}</button>
        </form>
        @endif

        {{-- Emails --}}
        <section class="{{ $box }}">
            <h2 class="font-display font-bold text-gray-900 mb-3">Email notifications</h2>
            <ul class="space-y-2 text-xs">
                @forelse($emails as $e)
                    <li class="flex gap-2">
                        <span class="shrink-0 {{ $e->action === \App\Models\ActivityLog::ACTION_EMAIL_SENT ? 'text-forest-700' : 'text-red-700' }}">{{ $e->action === \App\Models\ActivityLog::ACTION_EMAIL_SENT ? '✓' : '!' }}</span>
                        <span class="text-gray-700">{{ $e->description }} <span class="text-gray-400 whitespace-nowrap">{{ $e->created_at->timezone($tz)->format('d M H:i') }}</span></span>
                    </li>
                @empty
                    <li class="text-gray-500">No emails recorded. Emails may be turned off on this server.</li>
                @endforelse
            </ul>
        </section>
    </aside>
</div>
@endsection
