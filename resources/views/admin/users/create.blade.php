@extends('layouts.admin')

@section('title', 'Add User')
@section('page_title', 'Add New User')

@section('content')

<div class="max-w-3xl">
    <form action="{{ route('admin.users.store') }}" method="POST" class="space-y-5" autocomplete="off">
        @csrf

        @if($errors->any())
        <div class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700">
            @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
        </div>
        @endif

        <div class="bg-white rounded-xl border border-gray-200 p-6 space-y-4">
            <div>
                <label class="form-label">Full Name <span class="text-red-500">*</span></label>
                <input type="text" name="name" class="form-input" value="{{ old('name') }}" autocomplete="off" required>
            </div>
            <div>
                <label class="form-label">Email <span class="text-red-500">*</span></label>
                <input type="email" name="email" class="form-input" value="{{ old('email') }}" autocomplete="off" required>
            </div>
            <div>
                <label class="form-label">Password <span class="text-red-500">*</span></label>
                <input type="password" name="password" class="form-input" minlength="8" autocomplete="new-password" required>
                <p class="text-xs text-gray-400 mt-1">At least 8 characters.</p>
            </div>
        </div>

        @include('admin.users._access')

        <div class="flex gap-3">
            <button type="submit" class="btn-primary">Create User</button>
            <a href="{{ route('admin.users.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</div>

@endsection
