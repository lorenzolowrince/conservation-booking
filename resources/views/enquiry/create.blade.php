@extends('layouts.app')

@section('title', 'Plan Your Journey — Make an Enquiry — Borneo Refugia Adventure')
@section('meta_description', 'Send Borneo Refugia Adventure an enquiry about tour packages, Kawag Danum Rainforest Lodge, Danum Valley, Maliau Basin, Imbak Canyon, community-based tourism, transport or collaborations.')

@php
    $c = config('site.contact');
    $field = 'form-input';
@endphp

@section('content')

<x-page-header eyebrow="Plan Your Journey" title="Make an Enquiry" :overlap="true"
    lead="Tell us what you have in mind: a rainforest stay, a conservation-area trip, transport from Lahad Datu or a collaboration. Our team will reply by email." />

<div class="bg-canvas">
    <div class="container-page -mt-24 sm:-mt-28 pb-16 sm:pb-24 grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-start relative">

        <form method="POST" action="{{ route('enquiry.store') }}" class="lg:col-span-8 bg-white rounded-3xl shadow-lift ring-1 ring-gray-900/5 p-5 sm:p-8" novalidate>
            @csrf
            {{-- Honeypot: hidden from people; bots that fill it are ignored. --}}
            <div class="absolute -left-[9999px] w-px h-px overflow-hidden" aria-hidden="true">
                <label for="website">Leave this field empty</label>
                <input id="website" type="text" name="website" tabindex="-1" autocomplete="off">
            </div>

            @if($errors->any())
                <div class="mb-6 rounded-xl bg-red-50 ring-1 ring-red-200 p-4 text-sm text-red-800" role="alert">
                    Please check the {{ $errors->count() === 1 ? 'field' : $errors->count().' fields' }} marked below.
                </div>
            @endif

            <h2 class="text-xl font-display font-semibold text-gray-900">Your details</h2>
            <div class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-4 sm:gap-5">
                <div class="sm:col-span-2">
                    <label for="name" class="form-label">Full Name</label>
                    <input id="name" name="name" type="text" required maxlength="255" autocomplete="name" value="{{ old('name', auth()->user()?->name) }}" class="{{ $field }}" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                    @error('name')<p id="name-error" class="form-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="email" class="form-label">Email Address</label>
                    <input id="email" name="email" type="email" required maxlength="255" autocomplete="email" value="{{ old('email', auth()->user()?->email) }}" class="{{ $field }}" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                    @error('email')<p id="email-error" class="form-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="phone" class="form-label">Contact Number</label>
                    <input id="phone" name="phone" type="tel" required maxlength="50" autocomplete="tel" placeholder="+60 12 345 6789" value="{{ old('phone') }}" class="{{ $field }}" @error('phone') aria-invalid="true" aria-describedby="phone-error" @enderror>
                    @error('phone')<p id="phone-error" class="form-error">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="nationality" class="form-label">Nationality</label>
                    <input id="nationality" name="nationality" type="text" required maxlength="100" autocomplete="country-name" placeholder="e.g. Malaysian" list="nationality-list" value="{{ old('nationality') }}" class="{{ $field }}" @error('nationality') aria-invalid="true" aria-describedby="nationality-error" @enderror>
                    <datalist id="nationality-list">
                        @foreach(['Malaysian', 'Singaporean', 'Indonesian', 'Bruneian', 'Chinese', 'Japanese', 'Korean', 'Australian', 'British', 'American', 'German', 'Dutch', 'French'] as $n)<option value="{{ $n }}">@endforeach
                    </datalist>
                    @error('nationality')<p id="nationality-error" class="form-error">{{ $message }}</p>@enderror
                </div>
            </div>

            <h2 class="text-xl font-display font-semibold text-gray-900 mt-9 pt-7 border-t border-gray-100">Your journey</h2>
            <div class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-4 sm:gap-5">
                <div class="sm:col-span-2">
                    <label for="type" class="form-label">Type of Enquiry</label>
                    <select id="type" name="type" required class="{{ $field }}" @error('type') aria-invalid="true" aria-describedby="type-error" @enderror>
                        <option value="">Choose one</option>
                        @foreach($types as $key => $label)
                            <option value="{{ $key }}" @selected(old('type', $preType) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('type')<p id="type-error" class="form-error">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="destination" class="form-label">Preferred Destination</label>
                    <select id="destination" name="destination" required class="{{ $field }}" @error('destination') aria-invalid="true" aria-describedby="destination-error" @enderror>
                        <option value="">Choose a destination</option>
                        @foreach($destinations as $d)
                            <option value="{{ $d }}" @selected(old('destination', $preDestination) === $d)>{{ $d }}</option>
                        @endforeach
                    </select>
                    @error('destination')<p id="destination-error" class="form-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="travel_date" class="form-label">Preferred Travel Date <span class="font-normal text-gray-500">(optional)</span></label>
                    <input id="travel_date" name="travel_date" type="date" min="{{ now(\App\Services\SystemStatus::DISPLAY_TIMEZONE)->toDateString() }}" value="{{ old('travel_date') }}" class="{{ $field }}" @error('travel_date') aria-invalid="true" aria-describedby="travel_date-error" @enderror>
                    @error('travel_date')<p id="travel_date-error" class="form-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="visitors" class="form-label">Number of Visitors</label>
                    <input id="visitors" name="visitors" type="number" inputmode="numeric" required min="1" max="500" value="{{ old('visitors', 2) }}" class="{{ $field }}" @error('visitors') aria-invalid="true" aria-describedby="visitors-error" @enderror>
                    @error('visitors')<p id="visitors-error" class="form-error">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="message" class="form-label">Additional Message <span class="font-normal text-gray-500">(optional)</span></label>
                    <textarea id="message" name="message" rows="5" maxlength="5000" class="{{ $field }}" placeholder="Length of stay, interests, accommodation, pick-up point, organisation…" @error('message') aria-invalid="true" aria-describedby="message-error" @enderror>{{ old('message') }}</textarea>
                    @error('message')<p id="message-error" class="form-error">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="mt-8 flex flex-col sm:flex-row sm:items-center gap-4">
                <button type="submit" class="btn-earth justify-center px-8 py-3.5 whitespace-nowrap shrink-0">
                    <x-icon name="mail" class="w-5 h-5" /> Submit Enquiry
                </button>
                <p class="text-xs text-gray-500">We use your details only to reply to this enquiry. You'll get an email confirming we received it.</p>
            </div>
        </form>

        <aside class="lg:col-span-4 space-y-5">
            <div class="rounded-2xl bg-white ring-1 ring-forest-200 p-6">
                <h2 class="font-sans font-semibold text-forest-900">Ready to book?</h2>
                <p class="text-gray-600 text-sm mt-1.5">For the conservation areas you can check live availability and send a booking request straight away.</p>
                <a href="{{ route('booking.create') }}" class="btn-secondary w-full justify-center mt-4">
                    <x-icon name="calendar" class="w-4 h-4" /> Book a visit
                </a>
            </div>

            <div class="rounded-2xl bg-forest-900 text-white p-6">
                <h2 class="font-sans font-semibold">Prefer to call or email?</h2>
                <ul class="mt-3 space-y-1 text-sm text-forest-100/85">
                    <li><a href="tel:{{ preg_replace('/[^+\d]/', '', $c['phone']) }}" class="inline-flex items-center gap-2 min-h-10 hover:text-white"><x-icon name="phone" class="w-4 h-4 text-forest-300" />{{ $c['phone'] }}</a></li>
                    <li><a href="mailto:{{ $c['email'] }}" class="inline-flex items-center gap-2 min-h-10 hover:text-white break-all"><x-icon name="mail" class="w-4 h-4 shrink-0 text-forest-300" />{{ $c['email'] }}</a></li>
                </ul>
                <h3 class="mt-4 text-xs font-semibold uppercase tracking-[0.14em] text-forest-300">Our offices</h3>
                <ul class="mt-2 space-y-1.5 text-sm text-forest-100/85">
                    @foreach(config('site.company.offices') as $o)
                        <li class="flex gap-2"><x-icon name="location" class="w-4 h-4 mt-0.5 text-forest-300" /><span><span class="text-white font-medium">{{ $o['label'] }}</span> · {{ $o['city'] }}</span></li>
                    @endforeach
                </ul>
            </div>
        </aside>
    </div>
</div>

@endsection
