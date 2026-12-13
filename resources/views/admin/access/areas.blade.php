@extends('layouts.admin')

@section('title', 'Area access')
@section('page_title', 'Conservation Area Access Assignment')

@section('content')
@php $canEdit = auth()->user()->can('users.edit'); @endphp
<div class="max-w-6xl">
    <p class="text-gray-600 text-sm mb-5">Which conservation areas each person works in. What they may do there comes from their role (see Roles &amp; Access Control) and any exceptions on their user page. Super Administrators have every area. You cannot change your own access.</p>

    @if($canEdit)<form method="POST" action="{{ route('admin.area-access.update') }}">@csrf @method('PUT')@endif
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden mb-4">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200 text-xs text-gray-600">
                    <tr>
                        <th scope="col" class="text-left px-4 py-3 font-semibold uppercase tracking-wide">Person</th>
                        <th scope="col" class="text-left px-4 py-3 font-semibold uppercase tracking-wide">Role</th>
                        <th scope="col" class="text-center px-3 py-3 font-semibold uppercase tracking-wide">All areas</th>
                        @foreach($areas as $a)
                        <th scope="col" class="text-center px-3 py-3 font-semibold uppercase tracking-wide" title="{{ $a->name }}">{{ $a->short_name }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @foreach($users as $u)
                    @php
                        $locked = ! $canEdit || $u->isSuperAdmin() || $u->is(auth()->user());
                        $mine = $u->areas->pluck('id')->all();
                    @endphp
                    <tr class="{{ $u->is_active ? '' : 'text-gray-400' }}">
                        <td class="px-4 py-2">
                            <span class="font-medium {{ $u->is_active ? 'text-gray-900' : '' }}">{{ $u->name }}</span>
                            <span class="block text-xs text-gray-500">{{ $u->email }}@unless($u->is_active) · deactivated @endunless</span>
                            @unless($locked)<input type="hidden" name="rows[{{ $u->id }}]" value="1">@endunless
                        </td>
                        <td class="px-4 py-2 text-gray-600">{{ $u->roleModel?->name ?? $u->role }}</td>
                        @if($u->isSuperAdmin())
                        <td colspan="{{ $areas->count() + 1 }}" class="px-3 py-2 text-center text-xs text-gray-500">Every area (Super Administrator)</td>
                        @else
                        <td class="px-3 py-2 text-center">
                            @if($locked)
                                {!! $u->all_areas ? '<span class="text-forest-600 font-bold" aria-label="Yes">&check;</span>' : '<span class="text-gray-300" aria-label="No">&times;</span>' !!}
                            @else
                                <input type="hidden" name="all[{{ $u->id }}]" value="0">
                                <input type="checkbox" name="all[{{ $u->id }}]" value="1" @checked($u->all_areas) class="rounded border-gray-300 text-forest-600" aria-label="{{ $u->name }}: all areas">
                            @endif
                        </td>
                        @foreach($areas as $a)
                        <td class="px-3 py-2 text-center">
                            @if($locked)
                                {!! in_array($a->id, $mine) ? '<span class="text-forest-600 font-bold" aria-label="Yes">&check;</span>' : '<span class="text-gray-300" aria-label="No">&times;</span>' !!}
                            @else
                                <input type="checkbox" name="areas[{{ $u->id }}][]" value="{{ $a->id }}" @checked(in_array($a->id, $mine)) class="rounded border-gray-300 text-forest-600" aria-label="{{ $u->name }}: {{ $a->short_name }}">
                            @endif
                        </td>
                        @endforeach
                        @endif
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @if($canEdit)
    <div class="flex items-center gap-3 mb-8">
        <button type="submit" class="btn-primary py-2 px-5 text-sm">Save area access</button>
        <span class="text-xs text-gray-500">"All areas" includes areas added later. Each change is recorded in the audit log.</span>
    </div>
    </form>
    @endif
</div>
@endsection
