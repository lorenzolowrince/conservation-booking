@if($errors->any())
<div class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700 mb-5" role="alert">
    <p class="font-semibold mb-1">Nothing was saved. Please fix:</p>
    <ul class="list-disc pl-5 space-y-0.5">
        @foreach(collect($errors->all())->unique()->take(12) as $e)<li>{{ $e }}</li>@endforeach
    </ul>
</div>
@endif
