@extends('layouts.app')

@section('title', 'Destinations — Borneo Refugia Adventure')
@section('meta_description', 'Kawag Danum Rainforest Lodge, Danum Valley, Maliau Basin, Imbak Canyon and community-based tourism in Sabah, Borneo, with Borneo Refugia Adventure.')

@section('content')

<x-page-header eyebrow="Sabah, Borneo" title="Our Destinations"
    lead="From our flagship rainforest lodge on the edge of Danum Valley to Sabah's protected conservation areas and the communities who live alongside them." />

@php
    $destSlugs = $destinations->pluck('area.slug')->filter();
    $moreAreas = \App\Models\ConservationArea::active()->whereNotIn('slug', $destSlugs)->get();
@endphp
@include('partials.brasb.destinations', ['destinations' => $destinations, 'moreAreas' => $moreAreas])

@include('partials.brasb.enquiry-cta')

@endsection
