<?php

namespace App\Http\Controllers\Admin\Rates;

use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\CustomisedItem;
use App\Models\Quotation;
use App\Models\RateCard;
use App\Models\VisitorCategory;
use App\Services\Rates\CustomisedTourPricer;
use App\Services\Rates\QuotationCalculator;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * D9: customised-tour quotations. Rates come from the selected rate card for
 * the chosen visitor category and are copied onto the quotation lines.
 */
class QuotationController extends RatesController
{
    public function index(Request $request)
    {
        $filterArea = $this->areaFilter($request, 'quotations.view');
        $quotations = $this->access()->scope(Quotation::query(), $request->user(), 'quotations.view')
            ->with('conservationArea:id,code,short_name', 'visitorCategory:id,code,name')
            ->when($filterArea, fn ($q) => $q->where('conservation_area_id', $filterArea->id))
            ->when($request->input('q'), fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('quotation_no', 'like', "%{$term}%")->orWhere('client_name', 'like', "%{$term}%")))
            ->orderByDesc('id')->paginate(25)->withQueryString();

        return view('admin.rates.quotations.index', compact('quotations', 'filterArea'));
    }

    public function create(Request $request)
    {
        // Default arrival: a month ahead, kept inside the chosen card's validity.
        $card = $this->card($request);
        $arrival = now()->addMonth()->startOfDay();
        if ($arrival->gt($card->valid_to) || $arrival->lt($card->valid_from)) {
            $arrival = $card->valid_from->copy()->max(now()->startOfDay())->min($card->valid_to->copy()->subDays(2));
        }

        return $this->form($request, new Quotation([
            'arrival_date' => $arrival,
            'departure_date' => $arrival->copy()->addDays(2),
            'adults' => 10,
            'children' => 0,
        ]));
    }

    public function store(Request $request, QuotationCalculator $calculator)
    {
        $quotation = $this->persist($request, new Quotation, $calculator);

        return redirect()->route('admin.rates.quotations.show', $quotation)->with('success', "Quotation {$quotation->quotation_no} saved.");
    }

    public function show(Request $request, Quotation $quotation)
    {
        $quotation->load('lines', 'conservationArea', 'visitorCategory', 'rateCard', 'booking', 'creator');

        return view($request->boolean('print') ? 'admin.rates.quotations.print' : 'admin.rates.quotations.show', compact('quotation'));
    }

    public function edit(Request $request, Quotation $quotation)
    {
        $request->merge(['card' => $request->input('card', $quotation->rate_card_id)]);

        return $this->form($request, $quotation->load('lines', 'booking'));
    }

    public function update(Request $request, Quotation $quotation, QuotationCalculator $calculator)
    {
        $this->persist($request, $quotation, $calculator);

        // A customised tour booked online follows its quotation until it is paid.
        $message = "Quotation {$quotation->quotation_no} updated.";
        $booking = $quotation->fresh('booking')->booking;
        if ($booking && $booking->booking_type === 'customised') {
            $message .= app(CustomisedTourPricer::class)->syncBooking($quotation->fresh())
                ? " Booking {$booking->booking_ref} now has the same total."
                : " Booking {$booking->booking_ref} was not changed (it has a payment, or is no longer active).";
        }

        return redirect()->route('admin.rates.quotations.show', $quotation)->with('success', $message);
    }

    public function destroy(Quotation $quotation)
    {
        $quotation->delete();

        return redirect()->route('admin.rates.quotations.index')->with('success', "Quotation {$quotation->quotation_no} deleted.");
    }

    private function form(Request $request, Quotation $quotation)
    {
        $card = $this->card($request);
        $areas = $this->areas();
        $withItems = CustomisedItem::where('rate_card_id', $card->id)->where('is_active', true)->distinct()->pluck('conservation_area_id');
        $areas = $withItems->isEmpty() ? $areas : $areas->whereIn('id', $withItems)->values();
        $area = $areas->firstWhere('id', (int) $request->input('area', $quotation->conservation_area_id)) ?? $areas->first();

        $items = CustomisedItem::with('rates')->where('rate_card_id', $card->id)->where('conservation_area_id', $area?->id)
            ->where('is_active', true)->orderBy('sort_order')->get()
            ->map(fn ($i) => [
                'id' => $i->id, 'section' => $i->section, 'name' => $i->name, 'unit' => $i->unit,
                'rates' => $i->rates->mapWithKeys(fn ($r) => [$r->visitor_category_id => $r->rate]),
            ]);

        return view('admin.rates.quotations.form', $this->viewData($request, $card, [
            'quotation' => $quotation,
            'areas' => $areas,
            'area' => $area,
            'items' => $items,
            'categories' => VisitorCategory::forUsage(VisitorCategory::CUSTOMISED)->get(),
        ]));
    }

    private function persist(Request $request, Quotation $quotation, QuotationCalculator $calculator): Quotation
    {
        $card = $this->card($request);
        $money = array_merge(['nullable'], Money::RULES);
        $data = $request->validate([
            'area' => ['required', 'exists:conservation_areas,id'],
            'client_name' => ['required', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'arrival_date' => ['required', 'date'],
            'departure_date' => ['required', 'date', 'after_or_equal:arrival_date'],
            'visitor_type' => ['nullable', 'string', 'max:120'],
            'visitor_category_id' => ['required', Rule::exists('visitor_categories', 'id')->where('usage_type', VisitorCategory::CUSTOMISED)],
            'adults' => ['required', 'integer', 'min:0', 'max:999'],
            'children' => ['required', 'integer', 'min:0', 'max:999'],
            'intl_pax' => ['nullable', 'integer', 'min:0', 'max:999'],
            'ttx_rooms' => ['nullable', 'integer', 'min:0', 'max:999'],
            'guides' => ['nullable', 'integer', 'min:0', 'max:999'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.customised_item_id' => ['required', 'integer'],
            'lines.*.visitor_category_id' => ['nullable', 'integer'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0', 'max:99999', 'decimal:0,2'],
            'discount_amount' => $money,
            'discount_reference' => ['nullable', 'required_unless:discount_amount,null,0,0.0,0.00', 'string', 'max:255'],
            'deposit' => $money,
            'booking_ref' => ['nullable', 'string', 'exists:bookings,booking_ref'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'lines.required' => 'Add at least one item.',
            'discount_reference.required_unless' => 'A discount needs the official letter reference.',
            'booking_ref.exists' => 'No booking has that reference.',
        ], ['lines.*.qty' => 'quantity', 'visitor_category_id' => 'visitor category', 'intl_pax' => 'international guests', 'ttx_rooms' => 'rooms']);

        $pax = (int) $data['adults'] + (int) $data['children'];
        if ($pax < 1) {
            throw ValidationException::withMessages(['adults' => 'Enter at least one visitor.']);
        }
        $arrival = Carbon::parse($data['arrival_date']);
        if ($card->status === RateCard::ARCHIVED || $arrival->lt($card->valid_from) || $arrival->gt($card->valid_to)) {
            throw ValidationException::withMessages(['arrival_date' => "\"{$card->name}\" ({$card->status}) does not cover this arrival date. Choose the card valid for {$arrival->format('d M Y')} at the top."]);
        }

        $category = VisitorCategory::findOrFail($data['visitor_category_id']);
        $categories = VisitorCategory::forUsage(VisitorCategory::CUSTOMISED)->get()->keyBy('id');
        $items = CustomisedItem::with('rates')->where('rate_card_id', $card->id)->where('conservation_area_id', $data['area'])
            ->where('is_active', true)->get()->keyBy('id');

        $lines = [];
        foreach (array_values($data['lines']) as $i => $line) {
            $item = $items->get((int) $line['customised_item_id']);
            // A line may be priced at its own category (a mixed group), else the quotation's.
            $lineCategory = $categories->get((int) ($line['visitor_category_id'] ?? 0)) ?? $category;
            $rate = $item?->rates->firstWhere('visitor_category_id', $lineCategory->id)?->rate;
            if ($rate === null) {
                throw ValidationException::withMessages(["lines.{$i}.customised_item_id" => ($item?->name ?? 'This item').' is not offered to '.$lineCategory->name.'.']);
            }
            $lines[] = ['item' => $item, 'qty' => $line['qty'], 'rate' => $rate, 'category' => $lineCategory];
        }

        $nights = (int) $arrival->diffInDays(Carbon::parse($data['departure_date']));
        $discount = $data['discount_amount'] ?? 0;
        $deposit = $data['deposit'] ?? 0;
        // Tourism tax: the international guests (blank: everyone, when the category is foreign).
        $intl = isset($data['intl_pax']) ? min((int) $data['intl_pax'], $pax) : ($category->market === 'INTL' ? $pax : 0);
        // Tourism tax is per room: the rooms they use (blank: two to a room), never more than one each.
        $rooms = $intl > 0 ? min(isset($data['ttx_rooms']) ? (int) $data['ttx_rooms'] : (int) ceil($intl / 2), $intl) : 0;
        $t = $calculator->calculate($lines, $discount, $card->admin_charge_pct, $card->sst_pct,
            $card->ttx_per_night_intl, $nights, $rooms, $intl > 0, $deposit);

        // Compulsory fees and direct costs are never discounted (Customized Tour sheet).
        $discountable = 0;
        foreach ($lines as $i => $line) {
            if ($line['item']->isDiscountable()) {
                $discountable += Money::cents($t['lines'][$i]);
            }
        }
        if (Money::cents($discount) > $discountable) {
            throw ValidationException::withMessages(['discount_amount' => 'The discount cannot be more than RM '.Money::format($discountable)
                .', the total of the items that can be discounted (compulsory fees and direct costs cannot).']);
        }

        DB::transaction(function () use ($quotation, $data, $card, $category, $lines, $t, $nights, $pax, $rooms, $discount, $deposit) {
            $quotation->fill([
                'rate_card_id' => $card->id,
                'conservation_area_id' => $data['area'],
                'booking_id' => empty($data['booking_ref']) ? null : Booking::where('booking_ref', $data['booking_ref'])->value('id'),
                'client_name' => $data['client_name'],
                'contact_name' => $data['contact_name'] ?? null,
                'contact_phone' => $data['contact_phone'] ?? null,
                'contact_email' => $data['contact_email'] ?? null,
                'arrival_date' => $data['arrival_date'],
                'departure_date' => $data['departure_date'],
                'nights' => $nights,
                'visitor_type' => $data['visitor_type'] ?? null,
                'visitor_category_id' => $category->id,
                'adults' => $data['adults'],
                'children' => $data['children'],
                'intl_pax' => $data['intl_pax'] ?? null,
                'ttx_rooms' => $rooms ?: null,
                'guides' => $data['guides'] ?? (int) ceil($pax / 6),
                'subtotal' => $t['subtotal'],
                'discount_amount' => Money::normalize($discount) ?? '0.00',
                'discount_reference' => Money::cents($discount) > 0 ? $data['discount_reference'] : null,
                'admin_charge_pct' => $card->admin_charge_pct,
                'admin_charge' => $t['admin_charge'],
                'total_before_sst' => $t['total_before_sst'],
                'sst_pct' => $card->sst_pct,
                'sst_amount' => $t['sst_amount'],
                'ttx_amount' => $t['ttx_amount'],
                'total' => $t['total'],
                'deposit' => Money::normalize($deposit) ?? '0.00',
                'balance' => $t['balance'],
                'notes' => $data['notes'] ?? null,
            ]);

            if (! $quotation->exists) {
                $quotation->quotation_no = Quotation::nextNumber((int) Carbon::parse($data['arrival_date'])->year);
                $quotation->created_by = auth()->id();
            }
            $quotation->save();

            $quotation->lines()->delete();
            foreach ($lines as $i => $line) {
                $quotation->lines()->create([
                    'customised_item_id' => $line['item']->id,
                    'visitor_category_id' => $line['category']->id === $category->id ? null : $line['category']->id,
                    'section' => $line['item']->section,
                    'description' => $line['item']->name,
                    'unit' => $line['item']->unit,
                    'qty' => $line['qty'],
                    'rate' => $line['rate'],
                    'amount' => $t['lines'][$i],
                    'sort_order' => $i,
                ]);
            }
        });

        return $quotation;
    }
}
