<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Enquiry;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Admin > Enquiries: enquiries sent from the website's enquiry form (docs/enquiries.md). */
class EnquiryController extends Controller
{
    public function index(Request $request)
    {
        // Default "open": new and in progress. Or one status, or "all".
        $status = array_key_exists((string) $request->status, Enquiry::STATUSES) || $request->status === 'all' ? $request->status : 'open';
        $type = array_key_exists((string) $request->type, config('site.enquiry_types')) ? $request->type : null;
        $search = trim((string) $request->q);

        $enquiries = Enquiry::query()
            ->when($status === 'open', fn ($q) => $q->where('status', '!=', Enquiry::STATUS_CLOSED))
            ->when(isset(Enquiry::STATUSES[$status]), fn ($q) => $q->where('status', $status))
            ->when($type, fn ($q) => $q->where('type', $type))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('reference', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")))
            ->with('handler:id,name')
            ->latest()->orderByDesc('id')
            ->paginate(30)->withQueryString();

        $counts = Enquiry::selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('admin.enquiries.index', compact('enquiries', 'counts', 'status', 'type', 'search'));
    }

    public function show(Enquiry $enquiry)
    {
        $enquiry->load('handler:id,name');
        $history = ActivityLog::where('subject_type', Enquiry::class)->where('subject_id', $enquiry->id)
            ->with('user:id,name')->orderByDesc('created_at')->orderByDesc('id')->get();

        return view('admin.enquiries.show', compact('enquiry', 'history'));
    }

    /** Change the status and the team's note. */
    public function update(Request $request, Enquiry $enquiry)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(Enquiry::STATUSES))],
            'staff_note' => 'nullable|string|max:5000',
        ]);
        $data['staff_note'] = filled($data['staff_note'] ?? null) ? $data['staff_note'] : null;

        $before = $enquiry->only(['status', 'staff_note']);
        $enquiry->fill($data);
        if (! $enquiry->isDirty()) {
            return back()->with('success', 'No changes to save.');
        }

        $enquiry->handled_by = $request->user()->id;
        $enquiry->handled_at = now();
        $enquiry->save();

        $changes = collect($data)->filter(fn ($v, $k) => $before[$k] !== $v)
            ->map(fn ($v, $k) => ['from' => $before[$k], 'to' => $v])->all();
        $what = isset($changes['status'])
            ? 'status '.(Enquiry::STATUSES[$before['status']] ?? $before['status']).' → '.$enquiry->status_label
            : 'note updated';
        ActivityLog::record(ActivityLog::ACTION_ENQUIRY_UPDATED, $enquiry, "Enquiry {$enquiry->reference}: {$what}.", $changes);

        return back()->with('success', 'Enquiry updated.');
    }

    public function destroy(Enquiry $enquiry)
    {
        ActivityLog::record(ActivityLog::ACTION_ENQUIRY_DELETED, $enquiry, "Enquiry {$enquiry->reference} from {$enquiry->name} deleted.");
        $enquiry->delete();

        return redirect()->route('admin.enquiries.index')->with('success', "Enquiry {$enquiry->reference} deleted.");
    }
}
