@extends('layouts.app')

@section('title', 'Grievance / Complaints — Borneo Refugia Adventure')
@section('meta_description', 'Submit a complaint about bookings, accommodation, facilities, packages, payments or your visit to a Yayasan Sabah conservation area. Every complaint is registered with a reference number.')

@php
    $c = config('site.contact');
    $field = 'form-input';
    $oldArea = old('area');
@endphp

@section('content')

<x-page-header photo eyebrow="Grievance / Complaints" title="Submit a Complaint" :overlap="true"
    lead="Tell us what went wrong. Every complaint is registered with a reference number and reviewed by our team." />

<div class="bg-canvas">
    <div class="container-page -mt-24 sm:-mt-28 pb-16 sm:pb-24 grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-start relative">

        <form method="POST" action="{{ route('grievance.store') }}" enctype="multipart/form-data" novalidate data-no-busy
              class="lg:col-span-8 bg-white rounded-3xl shadow-lift ring-1 ring-gray-900/5 p-5 sm:p-8"
              x-data="grievanceForm({ maxFiles: {{ $maxFiles }}, maxBytes: {{ $maxMb * 1024 * 1024 }} })"
              @submit="submitting = true">
            @csrf
            {{-- Honeypot: hidden from people; bots that fill it are ignored. --}}
            <div class="absolute -left-[9999px] w-px h-px overflow-hidden" aria-hidden="true">
                <label for="website">Leave this field empty</label>
                <input id="website" type="text" name="website" tabindex="-1" autocomplete="off">
            </div>

            <p class="text-gray-700 leading-relaxed">
                We value your feedback and are committed to continuously improving our services. If you have experienced any issues or dissatisfaction relating to our booking services, accommodation, facilities, packages or visitor experience, please submit your complaint through this form. Our team will review your submission and take the necessary action.
            </p>

            @if($errors->any())
                <div class="mt-6 rounded-xl bg-red-50 ring-1 ring-red-200 p-4 text-sm text-red-800" role="alert">
                    Please check the {{ $errors->count() === 1 ? 'field' : $errors->count().' fields' }} marked below.
                    If you added files, please attach them again.
                </div>
            @endif

            {{-- A. Personal information --}}
            <h2 class="text-xl font-display font-semibold text-gray-900 mt-8 pt-7 border-t border-gray-100">Personal Information</h2>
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
            </div>

            {{-- B. Complaint details --}}
            <h2 class="text-xl font-display font-semibold text-gray-900 mt-9 pt-7 border-t border-gray-100">Complaint Details</h2>
            <div class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-4 sm:gap-5">
                <div>
                    <label for="category" class="form-label">Complaint Category</label>
                    <select id="category" name="category" required class="{{ $field }}" @error('category') aria-invalid="true" aria-describedby="category-error" @enderror>
                        <option value="">Choose a category</option>
                        @foreach($categories as $key => $label)
                            <option value="{{ $key }}" @selected(old('category') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('category')<p id="category-error" class="form-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="area" class="form-label">Conservation Area / Destination</label>
                    <select id="area" name="area" required class="{{ $field }}" @error('area') aria-invalid="true" aria-describedby="area-error" @enderror>
                        <option value="">Choose one</option>
                        @foreach($areas as $a)
                            <option value="{{ $a->id }}" @selected((string) $oldArea === (string) $a->id)>{{ $a->name }}</option>
                        @endforeach
                        <option value="{{ \App\Http\Controllers\GrievanceController::NO_AREA }}" @selected($oldArea === \App\Http\Controllers\GrievanceController::NO_AREA)>Not specific to a conservation area</option>
                    </select>
                    @error('area')<p id="area-error" class="form-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="booking_ref" class="form-label">Booking Reference Number <span class="font-normal text-gray-500">(optional)</span></label>
                    <input id="booking_ref" name="booking_ref" type="text" maxlength="30" autocomplete="off" placeholder="e.g. DVCA20261214A1B2C3" value="{{ old('booking_ref', $preBooking) }}" class="{{ $field }} uppercase placeholder:normal-case" @error('booking_ref') aria-invalid="true" aria-describedby="booking_ref-error" @enderror>
                    @error('booking_ref')<p id="booking_ref-error" class="form-error">{{ $message }}</p>@else<p class="text-xs text-gray-500 mt-1">From your booking confirmation email, if the complaint is about a booking.</p>@enderror
                </div>
                <div>
                    <label for="visit_date" class="form-label">Visit Date <span class="font-normal text-gray-500">(optional)</span></label>
                    <input id="visit_date" name="visit_date" type="date" value="{{ old('visit_date') }}" class="{{ $field }}" @error('visit_date') aria-invalid="true" aria-describedby="visit_date-error" @enderror>
                    @error('visit_date')<p id="visit_date-error" class="form-error">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="subject" class="form-label">Complaint Subject</label>
                    <input id="subject" name="subject" type="text" required maxlength="200" placeholder="A short summary, e.g. Room not cleaned on arrival" value="{{ old('subject') }}" class="{{ $field }}" @error('subject') aria-invalid="true" aria-describedby="subject-error" @enderror>
                    @error('subject')<p id="subject-error" class="form-error">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="description" class="form-label">Detailed Complaint Description</label>
                    <textarea id="description" name="description" rows="7" required maxlength="10000" class="{{ $field }}" placeholder="What happened, when and where, and who was involved." @error('description') aria-invalid="true" aria-describedby="description-error" @enderror>{{ old('description') }}</textarea>
                    @error('description')<p id="description-error" class="form-error">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="expected_resolution" class="form-label">Expected Resolution <span class="font-normal text-gray-500">(optional)</span></label>
                    <textarea id="expected_resolution" name="expected_resolution" rows="3" maxlength="5000" class="{{ $field }}" placeholder="What outcome would you like?" @error('expected_resolution') aria-invalid="true" aria-describedby="expected_resolution-error" @enderror>{{ old('expected_resolution') }}</textarea>
                    @error('expected_resolution')<p id="expected_resolution-error" class="form-error">{{ $message }}</p>@enderror
                </div>
            </div>

            {{-- C. Supporting documents --}}
            <h2 class="text-xl font-display font-semibold text-gray-900 mt-9 pt-7 border-t border-gray-100">Supporting Documents <span class="text-base font-sans font-normal text-gray-500">(optional)</span></h2>
            <p class="text-sm text-gray-600 mt-1">Photos, receipts or other documents: JPG, JPEG, PNG or PDF, up to {{ $maxFiles }} files of {{ $maxMb }} MB each.</p>
            <div class="mt-4">
                <input x-ref="files" id="attachments" type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
                       class="sr-only" @change="add($event)" aria-describedby="attachments-help">
                <label for="attachments" x-show="files.length < maxFiles"
                       class="flex flex-col items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-gray-300 hover:border-forest-500 bg-gray-50/60 px-4 py-6 text-center cursor-pointer transition-colors">
                    <x-icon name="upload" class="w-6 h-6 text-forest-700" />
                    <span class="text-sm font-semibold text-forest-800">Choose files</span>
                    <span id="attachments-help" class="text-xs text-gray-500" x-text="files.length ? (maxFiles - files.length) + ' more file(s) allowed' : 'You can choose several at once'">You can choose several at once</span>
                </label>
                <p class="form-error" x-show="clientError" x-text="clientError" x-cloak role="alert"></p>
                @error('attachments')<p class="form-error">{{ $message }}</p>@enderror
                @foreach($errors->get('attachments.*') as $messages)
                    @foreach($messages as $message)<p class="form-error">{{ $message }}</p>@endforeach
                @endforeach

                <ul class="mt-3 space-y-2" x-show="files.length" x-cloak aria-live="polite">
                    <template x-for="(f, i) in files" :key="f.name + f.size + i">
                        <li class="flex items-center gap-3 rounded-xl ring-1 ring-gray-200 bg-white px-3 py-2 text-sm">
                            <x-icon name="receipt" class="w-4 h-4 text-gray-500 shrink-0" />
                            <span class="flex-1 min-w-0 truncate text-gray-800" x-text="f.name"></span>
                            <span class="text-xs text-gray-500 tabular-nums shrink-0" x-text="size(f.size)"></span>
                            <button type="button" @click="remove(i)" class="shrink-0 inline-flex items-center gap-1 min-h-9 px-2 rounded-lg text-red-700 hover:bg-red-50 text-xs font-semibold">
                                <x-icon name="x" class="w-3.5 h-3.5" /> Remove<span class="sr-only" x-text="' ' + f.name"></span>
                            </button>
                        </li>
                    </template>
                </ul>
            </div>

            {{-- D. Declaration --}}
            <div class="mt-9 pt-7 border-t border-gray-100">
                <label class="flex items-start gap-3 cursor-pointer">
                    <input type="checkbox" name="declaration" value="1" required @checked(old('declaration')) class="mt-1 w-5 h-5 rounded border-gray-300 text-forest-700 focus:ring-forest-600 shrink-0"
                           @error('declaration') aria-invalid="true" aria-describedby="declaration-error" @enderror>
                    <span class="text-sm text-gray-800">I confirm that the information provided is accurate and complete to the best of my knowledge.</span>
                </label>
                @error('declaration')<p id="declaration-error" class="form-error ml-8">{{ $message }}</p>@enderror
                <p class="text-xs text-gray-500 mt-3 ml-8">
                    We use your personal data only to handle this complaint, as described in our
                    <a href="{{ route('privacy') }}" target="_blank" class="text-forest-700 font-medium underline hover:text-forest-900">Privacy Notice</a>.
                </p>
            </div>

            <div class="mt-8 flex flex-col sm:flex-row sm:items-center gap-4">
                <button type="submit" class="btn-earth justify-center px-8 py-3.5 whitespace-nowrap shrink-0 disabled:opacity-70 disabled:cursor-wait" :disabled="submitting">
                    <svg x-show="submitting" x-cloak class="w-5 h-5 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-25"/><path d="M22 12a10 10 0 00-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                    <x-icon x-show="!submitting" name="mail" class="w-5 h-5" />
                    <span x-text="submitting ? 'Submitting…' : 'Submit Complaint'">Submit Complaint</span>
                </button>
                <p class="text-xs text-gray-500">You'll get an email with your complaint reference number.</p>
            </div>
        </form>

        <aside class="lg:col-span-4 space-y-5">
            <div class="rounded-2xl bg-white ring-1 ring-forest-200 p-6">
                <h2 class="font-sans font-semibold text-forest-900">What happens next</h2>
                <ol class="mt-3 space-y-2.5 text-sm text-gray-700">
                    <li class="flex gap-2.5"><span class="w-6 h-6 rounded-full bg-forest-50 ring-1 ring-forest-200 text-forest-800 text-xs font-semibold flex items-center justify-center shrink-0">1</span>Your complaint is registered with a reference number, sent to you by email.</li>
                    <li class="flex gap-2.5"><span class="w-6 h-6 rounded-full bg-forest-50 ring-1 ring-forest-200 text-forest-800 text-xs font-semibold flex items-center justify-center shrink-0">2</span>Our team reviews it and assigns an officer.</li>
                    <li class="flex gap-2.5"><span class="w-6 h-6 rounded-full bg-forest-50 ring-1 ring-forest-200 text-forest-800 text-xs font-semibold flex items-center justify-center shrink-0">3</span>We email you as it progresses, and when a resolution is provided.</li>
                </ol>
            </div>

            <div class="rounded-2xl bg-forest-900 text-white p-6">
                <h2 class="font-sans font-semibold">Need to talk to someone?</h2>
                <ul class="mt-3 space-y-1 text-sm text-forest-100/85">
                    <li><a href="tel:{{ preg_replace('/[^+\d]/', '', $c['phone']) }}" class="inline-flex items-center gap-2 min-h-10 hover:text-white"><x-icon name="phone" class="w-4 h-4 text-forest-300" />{{ $c['phone'] }}</a></li>
                    <li><a href="mailto:{{ $c['email'] }}" class="inline-flex items-center gap-2 min-h-10 hover:text-white break-all"><x-icon name="mail" class="w-4 h-4 shrink-0 text-forest-300" />{{ $c['email'] }}</a></li>
                </ul>
                <p class="text-xs text-forest-100/70 mt-3">For an urgent safety matter during your visit, please contact the staff on site.</p>
            </div>
        </aside>
    </div>
</div>

@push('scripts')
<script>
    // The chosen files live in this list; the file input is rebuilt from it, so
    // a file can be removed before sending and several choices add up.
    function grievanceForm({ maxFiles, maxBytes }) {
        const types = ['image/jpeg', 'image/png', 'application/pdf'];
        return {
            files: [], clientError: '', submitting: false, maxFiles,
            add(e) {
                this.clientError = '';
                for (const f of Array.from(e.target.files)) {
                    const ext = f.name.split('.').pop().toLowerCase();
                    if (!types.includes(f.type) && !['jpg', 'jpeg', 'png', 'pdf'].includes(ext)) { this.clientError = `"${f.name}" is not a JPG, PNG or PDF file.`; continue; }
                    if (f.size > maxBytes) { this.clientError = `"${f.name}" is larger than ${Math.round(maxBytes / 1048576)} MB.`; continue; }
                    if (this.files.some(x => x.name === f.name && x.size === f.size)) continue;
                    if (this.files.length >= maxFiles) { this.clientError = `You can attach up to ${maxFiles} files.`; break; }
                    this.files.push(f);
                }
                this.sync();
            },
            remove(i) { this.files.splice(i, 1); this.clientError = ''; this.sync(); },
            sync() {
                const dt = new DataTransfer();
                this.files.forEach(f => dt.items.add(f));
                this.$refs.files.files = dt.files;
            },
            size(b) { return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; },
        };
    }
</script>
@endpush

@endsection
