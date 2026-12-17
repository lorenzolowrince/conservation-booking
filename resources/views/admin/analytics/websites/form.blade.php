@extends('layouts.admin')

@php
    $editing = $website->exists;
    $seesAll = app(\App\Analytics\Access\WebsiteAccess::class)->seesAll(auth()->user());
    $domains = old('allowed_domains', implode("\n", (array) $website->allowed_domains));
    if (is_array($domains)) { $domains = implode("\n", $domains); }
@endphp
@section('title', $editing ? 'Website settings' : 'Register website')
@section('page_title', $editing ? 'Website settings' : 'Register website')

@section('content')
<div class="max-w-3xl">
    <a href="{{ $editing ? route('admin.websites.show', $website) : route('admin.websites.index') }}" class="text-sm text-forest-700 hover:underline">&larr; {{ $editing ? $website->name : 'Websites' }}</a>

    <form method="POST" enctype="multipart/form-data" action="{{ $editing ? route('admin.websites.update', $website) : route('admin.websites.store') }}" class="space-y-5 mt-4">
        @csrf
        @if($editing) @method('PUT') @endif

        @if($errors->any())
        <div class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700" role="alert">
            @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
        </div>
        @endif

        <section class="bg-white rounded-xl border border-gray-200 p-6 space-y-4">
            <h2 class="font-semibold text-gray-900">About the website</h2>
            <div class="grid sm:grid-cols-2 gap-4">
                <div>
                    <label class="form-label" for="f-name">Website name <span class="text-red-500">*</span></label>
                    <input id="f-name" type="text" name="name" class="form-input" maxlength="120" required value="{{ old('name', $website->name) }}">
                </div>
                <div>
                    <label class="form-label" for="f-url">Website address <span class="text-red-500">*</span></label>
                    <input id="f-url" type="url" name="url" class="form-input" maxlength="255" required placeholder="https://example.com" value="{{ old('url', $website->url) }}">
                </div>
            </div>
            <div>
                <label class="form-label" for="f-desc">Description</label>
                <textarea id="f-desc" name="description" rows="2" class="form-input" maxlength="2000">{{ old('description', $website->description) }}</textarea>
            </div>
            <div class="grid sm:grid-cols-2 gap-4">
                <div>
                    <label class="form-label" for="f-cat">Category</label>
                    <input id="f-cat" type="text" name="category" class="form-input" maxlength="100" list="f-cat-list" placeholder="For example: Tourism, Corporate, Shop" value="{{ old('category', $website->category) }}">
                    <datalist id="f-cat-list">
                        @foreach(\App\Analytics\Models\Website::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category') as $cat)<option value="{{ $cat }}">@endforeach
                    </datalist>
                </div>
                <div>
                    <label class="form-label" for="f-owner">Website owner</label>
                    <select id="f-owner" name="owner_user_id" class="form-input" @disabled(! $seesAll)>
                        <option value="">Not set</option>
                        @foreach($owners as $u)<option value="{{ $u->id }}" @selected((string) old('owner_user_id', $website->owner_user_id) === (string) $u->id)>{{ $u->name }}</option>@endforeach
                    </select>
                    @unless($seesAll)<p class="text-xs text-gray-500 mt-1">Set by a central administrator.</p>@endunless
                </div>
            </div>
            <div>
                <span class="form-label">Logo</span>
                <div class="flex items-center gap-4">
                    @if($website->logoUrl())
                        <img src="{{ $website->logoUrl() }}" alt="Current logo" class="w-12 h-12 rounded-lg object-contain bg-gray-50 ring-1 ring-gray-200">
                    @endif
                    <input type="file" name="logo" accept="image/png,image/jpeg,image/webp" class="text-sm" aria-label="Logo (PNG, JPG or WebP, up to 1 MB)">
                    @if($website->logoUrl())
                        <label class="inline-flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" name="remove_logo" value="1" class="rounded border-gray-300"> Remove</label>
                    @endif
                </div>
                <p class="text-xs text-gray-500 mt-1">Optional. PNG, JPG or WebP, up to 1 MB.</p>
            </div>
        </section>

        <section class="bg-white rounded-xl border border-gray-200 p-6 space-y-4">
            <h2 class="font-semibold text-gray-900">Tracking</h2>
            <div>
                <label class="form-label" for="f-domains">Allowed domains</label>
                <textarea id="f-domains" name="allowed_domains" rows="3" class="form-input font-mono text-sm" placeholder="example.com&#10;www.example.com&#10;*.example.com">{{ $domains }}</textarea>
                <p class="text-xs text-gray-500 mt-1">One per line. Visits are only accepted from pages on these domains, so nobody can send data to this website from elsewhere. The website address's own domain is always included. <span class="font-mono">*.example.com</span> allows every subdomain.</p>
            </div>
            <div class="grid sm:grid-cols-2 gap-4">
                <div>
                    <label class="form-label" for="f-tz">Time zone <span class="text-red-500">*</span></label>
                    <select id="f-tz" name="timezone" class="form-input" required>
                        @foreach(DateTimeZone::listIdentifiers() as $tz)<option value="{{ $tz }}" @selected(old('timezone', $website->timezone) === $tz)>{{ str_replace('_', ' ', $tz) }}</option>@endforeach
                    </select>
                    <p class="text-xs text-gray-500 mt-1">Decides where each day starts and ends in this website's reports.</p>
                </div>
                <div>
                    <label class="form-label" for="f-ret">Keep detailed records for (months) <span class="text-red-500">*</span></label>
                    <input id="f-ret" type="number" name="retention_months" min="1" max="60" class="form-input" required value="{{ old('retention_months', $website->retentionMonths()) }}">
                    <p class="text-xs text-gray-500 mt-1">After this, individual visits are deleted and only daily totals are kept.</p>
                </div>
            </div>
            <fieldset>
                <legend class="form-label">Visitor consent</legend>
                <div class="space-y-2">
                    @foreach(\App\Analytics\Models\Website::CONSENT_MODES as $key => $label)
                    <label class="flex items-start gap-2 text-sm text-gray-700">
                        <input type="radio" name="consent" value="{{ $key }}" class="mt-0.5 border-gray-300 text-forest-700" @checked(old('consent', $website->consentMode()) === $key)>
                        <span>{{ $label }}</span>
                    </label>
                    @endforeach
                </div>
                <p class="text-xs text-gray-500 mt-1">Visits are counted in every case. This only decides whether return visits can be recognised. The tracking snippet changes to match.</p>
            </fieldset>
        </section>

        <div class="flex gap-3">
            <button type="submit" class="btn-primary">{{ $editing ? 'Save settings' : 'Register website' }}</button>
            <a href="{{ $editing ? route('admin.websites.show', $website) : route('admin.websites.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</div>
@endsection
