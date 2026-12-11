@extends('layouts.app')

@section('title', 'Photo credits — Yayasan Sabah Conservation')
@section('meta_description', 'Credits and licences for the photographs used on the Yayasan Sabah conservation booking website.')

@section('content')

<x-page-header eyebrow="About this site" title="Photo credits"
               lead="Some photographs on this site are used under free Creative Commons licences. Thank you to the photographers." />

<div class="bg-canvas">
    <div class="container-page max-w-3xl py-12 sm:py-16">
        @if($credits->isEmpty())
            <p class="text-gray-600">All photographs on this site belong to Yayasan Sabah.</p>
        @else
            <ul class="divide-y divide-gray-300 border-y border-gray-300">
                @foreach($credits as $c)
                <li class="py-5 grid sm:grid-cols-[10rem_1fr] gap-1 sm:gap-6">
                    <a href="{{ $c['href'] }}" class="font-semibold text-gray-900 hover:text-forest-700">{{ $c['place'] }}</a>
                    <p class="text-gray-700 leading-relaxed">
                        <a href="{{ $c['credit']['url'] }}" class="text-forest-800 underline decoration-forest-300 underline-offset-4 hover:decoration-forest-700" rel="noopener">{{ $c['credit']['title'] }}</a>
                        by {{ $c['credit']['author'] }}.
                        Licensed under <a href="{{ $c['credit']['license_url'] }}" class="text-forest-800 underline decoration-forest-300 underline-offset-4 hover:decoration-forest-700" rel="noopener license">{{ $c['credit']['license'] }}</a>.
                    </p>
                </li>
                @endforeach
            </ul>
            <p class="mt-6 text-sm text-gray-600">Photos are resized and converted for the web; the Silam Coast photo is also cropped. Photos marked BY-SA are shared under the same licence.</p>
        @endif
    </div>
</div>

@endsection
