<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\ConservationArea;
use App\Models\Enquiry;
use App\Services\EnquiryMailer;
use App\Support\Destinations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * "Plan Your Journey" / "Make an Enquiry": the public enquiry form. Each
 * enquiry is stored, acknowledged to the visitor by email and sent to the
 * team, who handle it in Admin > Enquiries (docs/enquiries.md).
 */
class EnquiryController extends Controller
{
    /** Not sure yet: the last option of "Preferred destination". */
    public const ANY_DESTINATION = 'Not sure yet / several destinations';

    public function create(Request $request)
    {
        $destinations = self::destinationOptions();
        $types = config('site.enquiry_types');

        // Buttons elsewhere preselect the form: ?destination=community-based-tourism&type=transport
        $dest = config('site.destinations.'.$request->query('destination'));
        $area = $dest ? null : ConservationArea::active()->where('slug', (string) $request->query('destination'))->first();
        $preDestination = $dest['name'] ?? $area?->short_name;
        $preType = array_key_exists((string) $request->query('type'), $types) ? $request->query('type') : ($dest['enquiry'] ?? null);

        return view('enquiry.create', [
            'destinations' => $destinations,
            'types' => $types,
            'preDestination' => in_array($preDestination, $destinations, true) ? $preDestination : null,
            'preType' => $preType,
        ]);
    }

    public function store(Request $request, EnquiryMailer $mailer)
    {
        // Honeypot: a field people never see. Bots that fill it get the normal
        // thank-you page, and nothing is stored or sent.
        if (filled($request->input('website'))) {
            return redirect()->route('enquiry.sent')->with('enquiry_sent', ['reference' => null, 'email' => null]);
        }

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email:rfc|max:255',
            'phone' => ['required', 'string', 'max:50', 'regex:/^[0-9+()\-.\s]{6,}$/'],
            'nationality' => 'required|string|max:100',
            'destination' => ['required', 'string', Rule::in(self::destinationOptions())],
            'travel_date' => 'nullable|date|after_or_equal:today',
            'visitors' => 'required|integer|min:1|max:500',
            'type' => ['required', Rule::in(array_keys(config('site.enquiry_types')))],
            'message' => 'nullable|string|max:5000',
        ], [
            'phone.regex' => 'Please enter a contact number, using digits and + ( ) - only.',
            'travel_date.after_or_equal' => 'The preferred travel date cannot be in the past.',
        ], [
            'travel_date' => 'preferred travel date',
            'visitors' => 'number of visitors',
            'type' => 'type of enquiry',
            'destination' => 'preferred destination',
        ]);

        $enquiry = DB::transaction(function () use ($data) {
            $enquiry = Enquiry::create($data + ['reference' => Enquiry::nextReference(), 'status' => Enquiry::STATUS_NEW]);
            ActivityLog::record(ActivityLog::ACTION_ENQUIRY_RECEIVED, $enquiry, "Enquiry {$enquiry->reference} received from the website: {$enquiry->type_label}.");

            return $enquiry;
        }, 3);

        $mailer->received($enquiry);

        return redirect()->route('enquiry.sent')->with('enquiry_sent', ['reference' => $enquiry->reference, 'email' => $enquiry->email]);
    }

    /** The thank-you page, shown once after sending. */
    public function sent(Request $request)
    {
        $sent = $request->session()->get('enquiry_sent');
        if (! $sent) {
            return redirect()->route('enquiry.create');
        }

        return view('enquiry.sent', ['sent' => $sent]);
    }

    /**
     * "Preferred destination" choices: the destinations in config/site.php
     * (those whose area is switched off are left out), then any other active
     * conservation area, then "not sure yet".
     *
     * @return array<int, string>
     */
    public static function destinationOptions(): array
    {
        $fromConfig = Destinations::all()->pluck('name');
        $areaSlugs = collect(config('site.destinations'))->pluck('area')->filter();
        $others = ConservationArea::active()->whereNotIn('slug', $areaSlugs)->pluck('short_name');

        return $fromConfig->concat($others)->push(self::ANY_DESTINATION)->unique()->values()->all();
    }
}
