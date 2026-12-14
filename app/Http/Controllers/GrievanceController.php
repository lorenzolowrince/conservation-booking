<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\Grievance;
use App\Services\GrievanceService;
use App\Services\ReceiptStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Grievance / Complaints: the public complaint form (docs/grievances.md).
 * Each complaint is registered with a GRV reference, acknowledged by email
 * and handled by staff in Admin > Grievance / Complaints.
 */
class GrievanceController extends Controller
{
    /** "Conservation Area / Destination" value for complaints not about one area. */
    public const NO_AREA = 'none';

    public function create(Request $request)
    {
        return view('grievance.create', [
            'areas' => ConservationArea::active()->get(['id', 'name', 'short_name']),
            'categories' => Grievance::CATEGORIES,
            'maxFiles' => GrievanceService::MAX_FILES,
            'maxMb' => GrievanceService::MAX_KB / 1024,
            'preBooking' => strtoupper(trim((string) $request->query('booking'))) ?: null,
        ]);
    }

    public function store(Request $request, GrievanceService $service)
    {
        // Honeypot: bots that fill the hidden field see the normal result, and nothing is stored or sent.
        if (filled($request->input('website'))) {
            return redirect()->route('grievance.submitted')->with('grievance_submitted', ['reference' => null]);
        }

        $request->merge(['booking_ref' => strtoupper(trim((string) $request->input('booking_ref'))) ?: null]);

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|email:rfc|max:255',
            'phone' => ['required', 'string', 'max:50', 'regex:/^[0-9+()\-.\s]{6,}$/'],
            'category' => ['required', Rule::in(array_keys(Grievance::CATEGORIES))],
            'area' => ['required', Rule::in(ConservationArea::active()->pluck('id')->map(fn ($id) => (string) $id)->push(self::NO_AREA)->all())],
            'booking_ref' => 'nullable|string|max:30',
            'visit_date' => 'nullable|date|after_or_equal:2000-01-01|before_or_equal:'.now()->addYears(2)->toDateString(),
            'subject' => 'required|string|max:200',
            'description' => 'required|string|min:20|max:10000',
            'expected_resolution' => 'nullable|string|max:5000',
            'attachments' => 'nullable|array|max:'.GrievanceService::MAX_FILES,
            'attachments.*' => 'file|max:'.GrievanceService::MAX_KB,
            'declaration' => 'accepted',
        ], [
            'phone.regex' => 'Please enter a contact number, using digits and + ( ) - only.',
            'area.required' => 'Please choose the conservation area, or "Not specific to a conservation area".',
            'attachments.max' => 'You can attach up to '.GrievanceService::MAX_FILES.' files.',
            'attachments.*.max' => 'Each file must be '.(GrievanceService::MAX_KB / 1024).' MB or smaller.',
            'attachments.*.file' => 'A file could not be uploaded. Please try again.',
            'declaration.accepted' => 'Please confirm that the information provided is accurate and complete.',
            'description.min' => 'Please describe your complaint in a little more detail (at least 20 characters).',
        ], [
            'category' => 'complaint category',
            'area' => 'conservation area / destination',
            'booking_ref' => 'booking reference number',
            'subject' => 'complaint subject',
            'description' => 'complaint description',
            'expected_resolution' => 'expected resolution',
        ]);

        $validator->after(function ($v) use ($request) {
            // The type comes from the file's content, never its name.
            foreach ((array) $request->file('attachments', []) as $i => $file) {
                if ($file && $file->isValid() && ! ReceiptStore::detectType($file)) {
                    $v->errors()->add("attachments.$i", "\"{$file->getClientOriginalName()}\" is not a JPG, PNG or PDF file.");
                }
            }
            if (filled($request->input('booking_ref')) && ! Booking::where('booking_ref', $request->input('booking_ref'))->exists()) {
                $v->errors()->add('booking_ref', 'We could not find a booking with this reference. Please check it, or leave it blank.');
            }
        });

        $data = $validator->validate();
        $data['conservation_area_id'] = $data['area'] === self::NO_AREA ? null : (int) $data['area'];

        $grievance = $service->submit($data, array_values((array) $request->file('attachments', [])), $request->user());

        return redirect()->route('grievance.submitted')->with('grievance_submitted', [
            'reference' => $grievance->reference,
            'email' => $grievance->email,
        ]);
    }

    /** The confirmation page, shown once after submitting. */
    public function submitted(Request $request)
    {
        $submitted = $request->session()->get('grievance_submitted');
        if (! $submitted) {
            return redirect()->route('grievance.create');
        }

        return view('grievance.submitted', ['submitted' => $submitted]);
    }

    public function privacy()
    {
        return view('privacy');
    }
}
