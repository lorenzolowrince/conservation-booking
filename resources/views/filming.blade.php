@extends('layouts.app')

@section('title', 'Filming & Photography — Borneo Refugia Adventure')
@section('meta_description', 'How to get permission, and the fees, for filming and professional photography in Danum Valley, Maliau Basin, Imbak Canyon and the other Yayasan Sabah conservation areas.')

@php $f = config('area_terms.filming'); @endphp

@section('content')

<x-page-header eyebrow="Plan your visit" title="Filming & Photography"
    lead="Permission and fees for filming and professional photography in the Yayasan Sabah conservation areas and project sites." />

<section class="section bg-canvas">
    <div class="container-page max-w-4xl">
        <div class="bg-white rounded-3xl ring-1 ring-gray-900/5 shadow-soft p-6 sm:p-10 space-y-10 text-gray-700 leading-relaxed">
            <div>
                <h2 class="text-xl font-display font-semibold text-gray-900">Fees</h2>
                <p class="text-sm text-gray-500 mt-1">{{ $f['effective'] }} Local and foreign rates.</p>
                <div class="mt-4 overflow-x-auto rounded-2xl ring-1 ring-gray-200">
                    <table class="w-full text-sm">
                        <caption class="sr-only">Photography and filming fees</caption>
                        <thead class="bg-gray-50 text-xs text-gray-600">
                            <tr><th scope="col" class="text-left px-4 py-2.5 font-semibold">Particulars</th><th scope="col" class="text-left px-4 py-2.5 font-semibold">Local</th><th scope="col" class="text-left px-4 py-2.5 font-semibold">Foreign</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($f['fees'] as [$what, $local, $foreign])
                            <tr><th scope="row" class="text-left px-4 py-2.5 font-medium text-gray-900">{{ $what }}</th><td class="px-4 py-2.5">{{ $local }}</td><td class="px-4 py-2.5">{{ $foreign }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div>
                <h2 class="text-xl font-display font-semibold text-gray-900">Permission from the management committee</h2>
                <p class="mt-2">Send a letter requesting permission to the Secretary of the committee for the area:</p>
                <ul class="mt-3 space-y-2">
                    @foreach($f['committees'] as [$name, $covers])
                    <li class="rounded-xl bg-canvas ring-1 ring-gray-200 px-4 py-3"><span class="font-semibold text-gray-900">{{ $name }}</span><span class="block text-sm text-gray-600">{{ $covers }}</span></li>
                    @endforeach
                </ul>
                <p class="mt-3 text-sm">Secretariat: {{ $f['secretariat']['address'] }} · Tel. <a href="tel:{{ preg_replace('/\D/', '', $f['secretariat']['phone']) }}" class="text-forest-700 hover:underline">{{ $f['secretariat']['phone'] }}</a> · <a href="mailto:{{ $f['secretariat']['email'] }}" class="text-forest-700 hover:underline break-all">{{ $f['secretariat']['email'] }}</a></p>
            </div>

            <div>
                <h2 class="text-xl font-display font-semibold text-gray-900">Government permits</h2>
                <ul class="mt-3 space-y-2">
                    @foreach($f['permits'] as [$agency, $when])
                    <li class="flex gap-2"><x-icon name="check" class="w-4 h-4 mt-1 text-forest-600 shrink-0" /><span><span class="font-medium text-gray-900">{{ $agency }}</span>. {{ $when }}</span></li>
                    @endforeach
                </ul>
            </div>

            <div>
                <h2 class="text-xl font-display font-semibold text-gray-900">Good to know</h2>
                <ul class="mt-3 list-disc pl-5 space-y-1.5">
                    @foreach($f['notes'] as $note)<li>{{ $note }}</li>@endforeach
                </ul>
            </div>

            <p class="text-sm">Questions? <a href="{{ route('enquiry.create') }}" class="text-forest-700 font-medium hover:underline">Send us an enquiry</a> or contact <a href="mailto:{{ config('site.contact.email') }}" class="text-forest-700 hover:underline">{{ config('site.contact.email') }}</a>.</p>
        </div>
    </div>
</section>

@endsection
