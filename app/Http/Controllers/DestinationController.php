<?php

namespace App\Http\Controllers;

use App\Support\Destinations;

/** The Destinations and Services pages, and the pages of destinations that are not conservation areas. */
class DestinationController extends Controller
{
    public function index()
    {
        return view('destinations.index', ['destinations' => Destinations::all()]);
    }

    public function show(string $key)
    {
        $destination = Destinations::page($key);
        abort_unless($destination, 404);

        $others = Destinations::all()->reject(fn ($d) => $d['key'] === $key)->values();

        return view('destinations.show', compact('destination', 'others'));
    }

    public function services()
    {
        return view('services');
    }
}
