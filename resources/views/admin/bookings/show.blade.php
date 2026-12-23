@extends('layouts.admin')

@section('title', 'Booking ' . $booking->booking_ref)
@section('page_title', 'Booking: ' . $booking->booking_ref)

@section('content')

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

    {{-- Main Details --}}
    <div class="lg:col-span-2 space-y-6">

        {{-- Booking Info --}}
        <div class="bg-white rounded-xl border border-gray-200 p-6">
            <div class="flex items-center justify-between mb-5">
                <h2 class="font-display font-bold text-gray-900">Booking Details</h2>
                <div class="flex items-center gap-2">
                    <span class="status-{{ $booking->status }} text-sm px-3 py-1">{{ $booking->statusLabel() }}</span>
                    @if(auth()->user()->can('bookings.edit', $booking) && in_array($booking->status, ['pending', 'confirmed']))
                    <a href="{{ route('admin.bookings.reschedule.edit', $booking) }}" class="btn-secondary py-1.5 px-3 text-xs">Reschedule</a>
                    @endif
                </div>
            </div>
            <div class="grid grid-cols-2 gap-4 text-sm">
                <div>
                    <div class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">Booking Ref</div>
                    <div class="font-semibold">{{ $booking->booking_ref }}</div>
                </div>
                <div>
                    <div class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">Booking Type</div>
                    <div class="font-semibold capitalize">{{ str_replace('_', ' ', $booking->booking_type) }}</div>
                </div>
                <div>
                    <div class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">Source</div>
                    <div class="font-semibold">
                        {{ $booking->sourceLabel() }}@if($booking->channel), {{ $booking->channelLabel() }}@endif
                    </div>
                    @if($booking->visit_channel)
                    <div class="text-xs text-gray-600" title="From the website visit counter: how the guest found the website on the day they booked">
                        Found the website via {{ \App\Models\SiteVisit::CHANNELS[$booking->visit_channel] ?? $booking->visit_channel }}@if($booking->visit_referrer) ({{ $booking->visit_referrer }})@endif @if($booking->visit_campaign)· campaign {{ $booking->visit_campaign }}@endif
                    </div>
                    @endif
                    <div class="text-xs text-gray-500">
                        Created {{ $booking->created_at->toMalaysia()->format('d M Y H:i') }}
                        @if($booking->createdBy) by {{ $booking->createdBy->name }}@elseif($booking->source === 'public') by the guest online @endif
                    </div>
                </div>
                <div>
                    <div class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">Conservation Area</div>
                    <div class="font-semibold">{{ $booking->conservationArea->name }}</div>
                </div>
                @if($booking->package)
                <div>
                    <div class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">Package</div>
                    <div class="font-semibold">{{ $booking->package->name }}</div>
                </div>
                @endif
                @if($booking->accommodationType)
                <div>
                    <div class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">Accommodation</div>
                    <div class="font-semibold">{{ $booking->accommodationType->name }}</div>
                </div>
                @endif
                <div>
                    <div class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">Check-in</div>
                    <div class="font-semibold">{{ $booking->check_in_date->format('D, d M Y') }}</div>
                </div>
                <div>
                    <div class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">Check-out</div>
                    <div class="font-semibold">{{ $booking->check_out_date->format('D, d M Y') }}</div>
                </div>
                <div>
                    <div class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">Adults</div>
                    <div class="font-semibold">{{ $booking->num_adults }}</div>
                </div>
                <div>
                    <div class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">Children</div>
                    <div class="font-semibold">{{ $booking->num_children }}</div>
                </div>
            </div>

            @if($booking->special_requests)
            <div class="mt-5 pt-5 border-t border-gray-100">
                <div class="text-xs text-gray-400 uppercase tracking-wide mb-1">Special Requests</div>
                <div class="text-gray-700 text-sm bg-amber-50 rounded-lg p-3">{{ $booking->special_requests }}</div>
            </div>
            @endif
        </div>

        {{-- Contact --}}
        <div class="bg-white rounded-xl border border-gray-200 p-6">
            <h2 class="font-display font-bold text-gray-900 mb-4">Contact Information</h2>
            <div class="grid grid-cols-2 gap-4 text-sm">
                <div>
                    <div class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">Full Name</div>
                    <div class="font-semibold">{{ $booking->contact_name }}</div>
                </div>
                <div>
                    <div class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">Email</div>
                    <div class="font-semibold">{{ $booking->contact_email }}</div>
                </div>
                <div>
                    <div class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">Phone</div>
                    <div class="font-semibold">{{ $booking->contact_phone }}</div>
                </div>
                <div>
                    <div class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">Nationality</div>
                    <div class="font-semibold">{{ $booking->contact_nationality }}</div>
                </div>
            </div>

            @can('bookings.edit', $booking)
            <details class="mt-5 pt-4 border-t border-gray-100" @if($errors->hasAny(['contact_name', 'contact_email', 'contact_phone', 'contact_nationality', 'special_requests', 'channel'])) open @endif>
                <summary class="text-sm font-medium text-forest-700 cursor-pointer">Edit guest details</summary>
                <form action="{{ route('admin.bookings.details', $booking) }}" method="POST" class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-3">
                    @csrf @method('PATCH')
                    @foreach(['contact_name' => 'Full name', 'contact_email' => 'Email', 'contact_phone' => 'Phone', 'contact_nationality' => 'Nationality'] as $field => $label)
                    <div>
                        <label class="form-label text-xs" for="d-{{ $field }}">{{ $label }}</label>
                        <input id="d-{{ $field }}" type="{{ $field === 'contact_email' ? 'email' : 'text' }}" name="{{ $field }}" class="form-input" required value="{{ old($field, $booking->$field) }}">
                        @error($field)<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                    @endforeach
                    @if($booking->source === 'admin')
                    <div>
                        <label class="form-label text-xs" for="d-channel">Received by</label>
                        <select id="d-channel" name="channel" class="form-input">
                            <option value="">—</option>
                            @foreach(\App\Models\Booking::CHANNELS as $value => $label)
                            <option value="{{ $value }}" @selected(old('channel', $booking->channel) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    @endif
                    <div class="sm:col-span-2">
                        <label class="form-label text-xs" for="d-special_requests">Special requests</label>
                        <textarea id="d-special_requests" name="special_requests" rows="2" class="form-input">{{ old('special_requests', $booking->special_requests) }}</textarea>
                    </div>
                    <div class="sm:col-span-2 flex items-center gap-3">
                        <button type="submit" class="btn-primary text-sm py-2 px-4">Save details</button>
                        <span class="text-xs text-gray-500">Change dates or guests with Reschedule. Changes are recorded in the timeline.</span>
                    </div>
                </form>
            </details>
            @endcan
        </div>

        @include('admin.bookings.partials.rooms')

        @include('admin.bookings.partials.visit-profile')
        @include('admin.bookings.partials.tour-config')

        @include('admin.bookings.partials.receipt')

        @include('admin.bookings.partials.payments')

        {{-- Admin Notes --}}
        <div class="bg-white rounded-xl border border-gray-200 p-6">
            <h2 class="font-display font-bold text-gray-900 mb-4">Admin Notes</h2>
            @can('bookings.edit', $booking)
            <form action="{{ route('admin.bookings.note', $booking) }}" method="POST">
                @csrf
                <textarea name="admin_notes" rows="3" class="form-input mb-3"
                          placeholder="Add internal notes about this booking...">{{ $booking->admin_notes }}</textarea>
                <button type="submit" class="btn-primary text-sm py-2 px-4">Save Note</button>
            </form>
            @else
            <p class="text-sm text-gray-600 whitespace-pre-line">{{ $booking->admin_notes ?: 'No notes.' }}</p>
            @endcan
        </div>

        {{-- Booking Timeline --}}
        <div class="bg-white rounded-xl border border-gray-200 p-6">
            <h2 class="font-display font-bold text-gray-900 mb-4">Booking Timeline</h2>
            @forelse($timeline as $event)
            <div class="flex gap-3 py-3 border-b border-gray-50 last:border-0">
                <div class="w-1.5 h-1.5 rounded-full bg-forest-500 mt-2 shrink-0"></div>
                <div class="flex-1 min-w-0">
                    <div class="text-sm text-gray-800">{{ $event->description }}</div>
                    @if($event->reason)
                    <div class="text-xs text-gray-400 mt-0.5">Reason: {{ $event->reason }}</div>
                    @endif
                    <div class="text-xs text-gray-400 mt-0.5">{{ $event->created_at->toMalaysia()->format('d M Y H:i') }} &middot; {{ $event->user?->name ?? 'System' }}</div>
                </div>
            </div>
            @empty
            <p class="text-gray-400 text-sm">No activity recorded yet.</p>
            @endforelse
        </div>
    </div>

    {{-- Sidebar: Actions & Finance --}}
    <div class="space-y-5">

        {{-- Financial Summary --}}
        <div class="bg-white rounded-xl border border-gray-200 p-5">
            <h3 class="font-display font-bold text-gray-900 mb-4">Financial Summary</h3>
            <div class="space-y-2 text-sm">
                @include('bookings.price-summary', ['itemised' => true, 'totalClass' => 'flex justify-between font-bold text-base text-gray-900 pt-2 border-t border-gray-100'])
            </div>
            <div class="mt-4 pt-4 border-t border-gray-100">
                <div class="text-xs text-gray-400 mb-2">Payment Status</div>
                <span class="badge {{ ['paid' => 'bg-green-100 text-green-700', 'refunded' => 'bg-amber-100 text-amber-800'][$booking->payment_status] ?? 'bg-gray-100 text-gray-600' }}">
                    {{ ucfirst($booking->payment_status) }}
                </span>
                @can('payments.view', $booking)
                <dl class="mt-3 space-y-1 text-sm">
                    <div class="flex justify-between"><dt class="text-gray-500">Received</dt><dd>RM {{ number_format($paymentSummary['paid'], 2) }}</dd></div>
                    @if($paymentSummary['refunded'] > 0)
                    <div class="flex justify-between"><dt class="text-gray-500">Refunded</dt><dd>RM {{ number_format($paymentSummary['refunded'], 2) }}</dd></div>
                    @endif
                    <div class="flex justify-between font-semibold"><dt>Balance due</dt><dd class="{{ $paymentSummary['balance'] > 0 ? 'text-red-700' : 'text-forest-700' }}">RM {{ number_format($paymentSummary['balance'], 2) }}</dd></div>
                </dl>
                <a href="#payments" class="inline-block mt-2 text-xs text-forest-700 hover:underline">Payment records</a>
                @endcan
            </div>
        </div>

        {{-- Update Status --}}
        <div class="bg-white rounded-xl border border-gray-200 p-5" x-data="{ showCancelReason: false }">
            <h3 class="font-display font-bold text-gray-900 mb-4">Update Status</h3>
            @if(auth()->user()->can('bookings.approve', $booking))
            <form action="{{ route('admin.bookings.status', $booking) }}" method="POST" class="space-y-3">
                @csrf @method('PATCH')
                @if($booking->status !== 'confirmed' && $booking->awaitingPayment() && auth()->user()->can('payments.approve', $booking))
                <label class="flex items-start gap-2 text-xs text-gray-600">
                    <input type="hidden" name="record_payment" value="0">
                    <input type="checkbox" name="record_payment" value="1" class="mt-0.5 rounded border-gray-300 text-forest-700" @checked($booking->hasReceipt())>
                    <span>When confirming: payment received, record {{ \App\Support\Money::rm($paymentSummary['balance']) }} as paid</span>
                </label>
                @endif
                <label class="flex items-start gap-2 text-xs text-gray-600">
                    <input type="hidden" name="notify_guest" value="0">
                    <input type="checkbox" name="notify_guest" value="1" class="mt-0.5 rounded border-gray-300 text-forest-700" {{ old('notify_guest', '1') ? 'checked' : '' }}>
                    <span>Email the guest when confirmed or cancelled</span>
                </label>
                <div class="grid grid-cols-2 gap-2">
                    @foreach(['pending', 'confirmed', 'checked_in', 'completed', 'no_show'] as $s)
                    <button type="submit" name="status" value="{{ $s }}"
                            class="py-2 px-3 rounded-lg text-sm font-medium border transition-colors
                                   {{ $booking->status === $s
                                      ? 'bg-forest-700 text-white border-forest-700'
                                      : 'bg-gray-50 text-gray-700 border-gray-200 hover:bg-gray-100' }}">
                        {{ \App\Models\Booking::STATUSES[$s] }}
                    </button>
                    @endforeach
                    <button type="button" @click="showCancelReason = true"
                            class="py-2 px-3 rounded-lg text-sm font-medium border transition-colors
                                   {{ $booking->status === 'cancelled'
                                      ? 'bg-red-600 text-white border-red-600'
                                      : 'bg-gray-50 text-red-600 border-gray-200 hover:bg-red-50' }}">
                        Cancelled
                    </button>
                </div>
                <div x-show="showCancelReason" x-transition class="pt-3 mt-1 border-t border-gray-100">
                    <label class="form-label text-xs">Cancellation reason <span class="text-red-500">*</span></label>
                    <input type="text" name="reason" class="form-input text-sm" placeholder="Why is this booking being cancelled?" required>
                    <button type="submit" name="status" value="cancelled" class="btn-primary text-xs py-2 px-3 mt-2">Confirm Cancellation</button>
                </div>
            </form>
            @else
            <span class="status-{{ $booking->status }}">{{ $booking->statusLabel() }}</span>
            <p class="text-xs text-gray-400 mt-2">You don't have permission to change the status in this area.</p>
            @endif
            @if($booking->confirmed_at)
            <div class="mt-3 text-xs text-gray-400">Confirmed: {{ $booking->confirmed_at->toMalaysia()->format('d M Y H:i') }}</div>
            @endif
            @if($booking->status === 'cancelled' && $booking->cancellation_reason)
            <div class="mt-3 text-xs text-gray-400">Cancellation reason: {{ $booking->cancellation_reason }}</div>
            @endif
        </div>

        {{-- Assigned Staff --}}
        <div class="bg-white rounded-xl border border-gray-200 p-5">
            <h3 class="font-display font-bold text-gray-900 mb-3">Assigned Staff</h3>
            @if(auth()->user()->can('bookings.approve', $booking))
            <form action="{{ route('admin.bookings.assign', $booking) }}" method="POST" class="flex gap-2">
                @csrf @method('PATCH')
                <select name="assigned_to" class="form-input flex-1 py-1.5 text-sm">
                    <option value="">— Unassigned —</option>
                    @foreach($staff as $s)
                    <option value="{{ $s->id }}" {{ $booking->assigned_to === $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                    @endforeach
                </select>
                <button type="submit" class="bg-gray-700 text-white px-3 py-1.5 rounded-lg text-sm hover:bg-gray-800 transition-colors">Save</button>
            </form>
            @else
            <span class="text-gray-700 text-sm">{{ $booking->assignedTo?->name ?? 'Unassigned' }}</span>
            @endif
        </div>

        {{-- Booking Meta --}}
        <div class="bg-white rounded-xl border border-gray-200 p-5 text-sm">
            <h3 class="font-display font-bold text-gray-900 mb-3">Booking Meta</h3>
            <div class="space-y-2 text-gray-600">
                <div class="flex justify-between">
                    <span class="text-gray-400">Created</span>
                    <span>{{ $booking->created_at->toMalaysia()->format('d M Y H:i') }}</span>
                </div>
                @if($booking->user)
                <div class="flex justify-between">
                    <span class="text-gray-400">User Account</span>
                    <span>{{ $booking->user->name }}</span>
                </div>
                @endif
                <div class="flex justify-between">
                    <span class="text-gray-400">Payment Method</span>
                    <span>{{ $booking->payment_method ?? 'TBD' }}</span>
                </div>
            </div>
        </div>

        <a href="{{ route('admin.bookings.index') }}" class="btn-secondary w-full justify-center text-sm py-2.5">
            &larr; Back to Bookings
        </a>
    </div>
</div>

@endsection
