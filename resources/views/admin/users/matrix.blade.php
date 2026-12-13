@extends('layouts.admin')

@section('title', 'Access Matrix')
@section('page_title', 'User Access Matrix')

@section('content')

@php
    $yes = '<span class="text-forest-600 font-bold" aria-label="Yes">&check;</span>';
    $no = '<span class="text-gray-300 font-bold" aria-label="No">&times;</span>';
    $has = fn ($roleKey, $perm) => in_array('*', $granted[$roleKey] ?? []) || in_array($perm, $granted[$roleKey] ?? []);
@endphp

<div class="max-w-5xl">
    <p class="text-gray-600 text-sm mb-2">The default permissions of each role, read from the live settings.</p>
    <ul class="text-gray-600 text-sm mb-6 list-disc pl-5 space-y-1">
        <li>Area permissions apply only in the conservation areas assigned to each person (or every area for "All areas").</li>
        <li>A Super Administrator can change one permission for one person on their user page.</li>
        <li>Customers have no access to the admin panel.</li>
    </ul>

    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden mb-8">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th scope="col" class="text-left px-4 py-3 font-semibold text-gray-600 text-xs uppercase tracking-wide">Module</th>
                        <th scope="col" class="text-left px-4 py-3 font-semibold text-gray-600 text-xs uppercase tracking-wide">Permission</th>
                        @foreach($roles->where('admin_panel', true) as $role)
                        <th scope="col" class="text-center px-4 py-3 font-semibold text-gray-700 text-xs uppercase tracking-wide">{{ $role->name }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @foreach($modules as $module => [$label, $scoped, $moduleActions, $help])
                        @foreach($moduleActions as $action)
                        <tr class="{{ $loop->first ? 'border-t border-gray-200' : '' }}">
                            <td class="px-4 py-2 align-top">
                                @if($loop->first)
                                <div class="font-medium text-gray-900">{{ $label }}</div>
                                <div class="text-xs text-gray-500">{{ $scoped ? 'Per area' : 'All areas' }}. {{ $help }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-2 text-gray-700">{{ $actions[$action] ?? $action }}</td>
                            @foreach($roles->where('admin_panel', true) as $role)
                            <td class="px-4 py-2 text-center">{!! $has($role->key, "{$module}.{$action}") ? $yes : $no !!}</td>
                            @endforeach
                        </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>

@endsection
