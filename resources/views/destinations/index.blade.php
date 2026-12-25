@extends('layouts.app')

@section('title', 'Destinations — Borneo Refugia Adventure')
@section('meta_description', 'Danum Valley, Maliau Basin, Imbak Canyon, Sabah\'s other conservation areas and restoration projects, and community-based tourism in Sabah, Borneo, with Borneo Refugia Adventure.')

@section('content')

<x-page-header photo eyebrow="Sabah, Borneo" title="Our Destinations"
    lead="Sabah's protected rainforests, conservation areas and restoration projects, and the communities who live alongside them." />

@include('partials.brasb.destinations', ['destinations' => $destinations])

@include('partials.brasb.enquiry-cta')

@endsection
