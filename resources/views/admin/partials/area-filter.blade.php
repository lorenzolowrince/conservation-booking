{{-- Shown on a list opened from an area workspace (?area=): which area it is limited to. --}}
@if(! empty($filterArea))
<div class="flex flex-wrap items-center gap-x-4 gap-y-1 mb-4 rounded-lg bg-forest-50 ring-1 ring-forest-100 px-4 py-2.5 text-sm">
    <span class="text-forest-900">Showing <strong>{{ $filterArea->short_name ?: $filterArea->name }}</strong> only</span>
    <a href="{{ route('admin.areas.dashboard', $filterArea) }}" class="text-forest-700 hover:underline min-h-10 inline-flex items-center">&larr; Back to the {{ $filterArea->short_name ?: $filterArea->name }} workspace</a>
    <a href="{{ request()->fullUrlWithQuery(['area' => null, 'page' => null]) }}" class="text-forest-700 hover:underline min-h-10 inline-flex items-center">Show all my areas</a>
</div>
@endif
