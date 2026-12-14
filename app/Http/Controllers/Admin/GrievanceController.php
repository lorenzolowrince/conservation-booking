<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ConservationArea;
use App\Models\Grievance;
use App\Models\GrievanceAttachment;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\GrievanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Admin > Grievance / Complaints (docs/grievances.md). Complaints are
 * area-scoped: every action checks the complaint's area (complaints with no
 * area need "All areas"). There is no delete.
 */
class GrievanceController extends Controller
{
    private const SORTS = [
        'reference' => 'reference', 'name' => 'name', 'subject' => 'subject', 'category' => 'category',
        'area' => 'conservation_area_id', 'submitted' => 'created_at', 'officer' => 'assigned_to',
        'priority' => 'priority', 'status' => 'status',
    ];

    /** Summary cards: label => statuses counted. */
    public const SUMMARY = [
        'total' => ['Total Complaints', null],
        'new' => ['New', [Grievance::SUBMITTED]],
        'pending' => ['Pending', [Grievance::UNDER_REVIEW, Grievance::AWAITING_INFO]],
        'in_progress' => ['In Progress', [Grievance::IN_PROGRESS]],
        'resolved' => ['Resolved', [Grievance::RESOLVED]],
        'closed' => ['Closed', [Grievance::CLOSED]],
    ];

    public function index(Request $request, AccessControl $access)
    {
        $user = $request->user();
        $f = [
            'q' => trim((string) $request->q),
            'category' => array_key_exists((string) $request->category, Grievance::CATEGORIES) ? $request->category : null,
            'area' => $request->area === 'none' ? 'none' : ((int) $request->area ?: null),
            'status' => array_key_exists((string) $request->status, Grievance::STATUSES) || array_key_exists((string) $request->status, self::SUMMARY) ? $request->status : null,
            'from' => $this->date($request->from),
            'to' => $this->date($request->to),
            'assigned' => in_array($request->assigned, ['me', 'none'], true) ? $request->assigned : null,
        ];
        $sort = array_key_exists((string) $request->sort, self::SORTS) ? $request->sort : 'submitted';
        $dir = $request->dir === 'asc' ? 'asc' : 'desc';

        $visible = fn () => Grievance::query()->visibleTo($user);
        $counts = $visible()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $summary = collect(self::SUMMARY)->map(fn ($s) => [
            'label' => $s[0],
            'count' => $s[1] === null ? (int) $counts->sum() : (int) collect($s[1])->sum(fn ($st) => $counts[$st] ?? 0),
        ]);

        $tz = \App\Services\SystemStatus::DISPLAY_TIMEZONE;
        $grievances = $visible()
            ->when($f['q'] !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('reference', 'like', "%{$f['q']}%")->orWhere('name', 'like', "%{$f['q']}%")))
            ->when($f['category'], fn ($q) => $q->where('category', $f['category']))
            ->when($f['area'] === 'none', fn ($q) => $q->whereNull('conservation_area_id'))
            ->when(is_int($f['area']), fn ($q) => $q->where('conservation_area_id', $f['area']))
            ->when($f['status'] && isset(self::SUMMARY[$f['status']]) && self::SUMMARY[$f['status']][1], fn ($q) => $q->whereIn('status', self::SUMMARY[$f['status']][1]))
            ->when($f['status'] && isset(Grievance::STATUSES[$f['status']]), fn ($q) => $q->where('status', $f['status']))
            ->when($f['from'], fn ($q) => $q->where('created_at', '>=', \Illuminate\Support\Carbon::parse($f['from'], $tz)->startOfDay()->utc()))
            ->when($f['to'], fn ($q) => $q->where('created_at', '<=', \Illuminate\Support\Carbon::parse($f['to'], $tz)->endOfDay()->utc()))
            ->when($f['assigned'] === 'me', fn ($q) => $q->where('assigned_to', $user->id))
            ->when($f['assigned'] === 'none', fn ($q) => $q->whereNull('assigned_to'))
            ->with(['conservationArea:id,short_name', 'officer:id,name'])
            ->when($sort === 'priority',
                fn ($q) => $q->orderByRaw("CASE priority WHEN 'urgent' THEN 4 WHEN 'high' THEN 3 WHEN 'normal' THEN 2 ELSE 1 END {$dir}"),
                fn ($q) => $q->orderBy(self::SORTS[$sort], $dir))
            ->orderByDesc('id')
            ->paginate(25)->withQueryString();

        return view('admin.grievances.index', [
            'grievances' => $grievances,
            'summary' => $summary,
            'f' => $f,
            'sort' => $sort,
            'dir' => $dir,
            'areas' => $access->areas($user, 'grievances.view'),
            'noAreaVisible' => $user->role === User::ROLE_SUPER_ADMIN || ($user->all_areas && $access->allows($user, 'grievances.view')),
        ]);
    }

    public function show(Request $request, Grievance $grievance, AccessControl $access)
    {
        $this->authorizeFor($request, 'grievances.view', $grievance);
        $user = $request->user();

        $grievance->load(['conservationArea', 'booking', 'officer:id,name,email', 'attachments', 'updates.user:id,name']);
        $emails = ActivityLog::where('subject_type', Grievance::class)->where('subject_id', $grievance->id)
            ->whereIn('action', [ActivityLog::ACTION_EMAIL_SENT, ActivityLog::ACTION_EMAIL_FAILED])
            ->orderByDesc('created_at')->orderByDesc('id')->get();

        $canApprove = Grievance::userMay($user, 'grievances.approve', $grievance);

        return view('admin.grievances.show', [
            'g' => $grievance,
            'emails' => $emails,
            'canEdit' => Grievance::userMay($user, 'grievances.edit', $grievance),
            'canApprove' => $canApprove,
            'canSeeBooking' => $grievance->booking && $access->allows($user, 'bookings.view', $grievance->booking),
            'officers' => $canApprove ? $this->officersFor($grievance) : collect(),
            'assignAreas' => $canApprove ? $access->areas($user, 'grievances.approve') : collect(),
            'canClearArea' => $user->role === User::ROLE_SUPER_ADMIN || ($user->all_areas && $access->allows($user, 'grievances.approve')),
        ]);
    }

    /** Change the status (review statuses with edit; resolved/closed/reopening with approve). */
    public function status(Request $request, Grievance $grievance, GrievanceService $service)
    {
        $this->authorizeFor($request, 'grievances.edit', $grievance);

        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(Grievance::STATUSES))],
            'message' => 'nullable|string|max:5000',
            'notify' => 'nullable|boolean',
        ], [], ['message' => 'message to the complainant']);

        $status = $data['status'];
        if ($status === Grievance::RESOLVED) {
            return back()->withErrors(['status' => 'Use "Resolve complaint" to record the resolution and send the final response.']);
        }
        if ($status === Grievance::SUBMITTED) {
            return back()->withErrors(['status' => 'A complaint cannot be moved back to Submitted.']);
        }
        // Closing, and reopening a finished complaint, are for those who manage complaints.
        if (($status === Grievance::CLOSED || $grievance->isFinished()) && ! Grievance::userMay($request->user(), 'grievances.approve', $grievance)) {
            abort(403, 'Only officers who manage complaints can close or reopen one.');
        }
        if ($status === $grievance->status) {
            return back()->with('success', 'No change: the complaint is already '.$grievance->status_label.'.');
        }

        $notify = $request->boolean('notify');
        $service->changeStatus($grievance, $request->user(), $status, $data['message'] ?? null, $notify);

        return back()->with('success', "Status changed to {$grievance->status_label}".($notify ? ' and the complainant emailed.' : '.'));
    }

    public function assign(Request $request, Grievance $grievance, AccessControl $access, GrievanceService $service)
    {
        $this->authorizeFor($request, 'grievances.approve', $grievance);
        $user = $request->user();

        $data = $request->validate([
            'assigned_to' => 'nullable|integer|exists:users,id',
            'assigned_department' => 'nullable|string|max:120',
            'area' => 'required|string',
            'priority' => ['required', Rule::in(array_keys(Grievance::PRIORITIES))],
            'remark' => 'nullable|string|max:5000',
        ], [], ['assigned_to' => 'assigned officer', 'assigned_department' => 'department', 'remark' => 'internal remarks']);

        // The area decides who can see the complaint: only areas where the user manages complaints.
        if ($data['area'] === 'none') {
            abort_unless($user->role === User::ROLE_SUPER_ADMIN || ($user->all_areas && $access->allows($user, 'grievances.approve')), 403);
            $data['conservation_area_id'] = null;
        } else {
            $areaId = (int) $data['area'];
            abort_unless(ConservationArea::whereKey($areaId)->exists() && $access->allows($user, 'grievances.approve', $areaId), 403);
            $data['conservation_area_id'] = $areaId;
        }

        // The officer must be able to work on the complaint in its (new) area.
        if (! empty($data['assigned_to'])) {
            $probe = (clone $grievance)->forceFill(['conservation_area_id' => $data['conservation_area_id']]);
            if (! $this->officersFor($probe)->contains('id', (int) $data['assigned_to'])) {
                return back()->withErrors(['assigned_to' => 'This person cannot work on complaints in that conservation area. Choose someone with access to it.'])->withInput();
            }
        }

        $changed = $service->assign($grievance, $user, $data);

        return back()->with('success', $changed ? 'Assignment saved.' : 'No changes to save.');
    }

    public function remark(Request $request, Grievance $grievance, GrievanceService $service)
    {
        $this->authorizeFor($request, 'grievances.edit', $grievance);

        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(Grievance::REMARK_KINDS))],
            'body' => 'required|string|max:10000',
        ], [], ['body' => 'remark']);

        $service->remark($grievance, $request->user(), $data['kind'], $data['body']);

        return back()->with('success', 'Internal remark added.');
    }

    public function resolve(Request $request, Grievance $grievance, GrievanceService $service)
    {
        $this->authorizeFor($request, 'grievances.approve', $grievance);

        $data = $request->validate([
            'resolution_summary' => 'required|string|max:5000',
            'action_taken' => 'required|string|max:5000',
            'final_response' => 'required|string|max:10000',
        ], [], ['final_response' => 'final response to the complainant']);

        if ($grievance->status === Grievance::CLOSED) {
            return back()->withErrors(['resolution_summary' => 'This complaint is closed. Reopen it first.']);
        }

        $service->resolve($grievance, $request->user(), $data);

        return back()->with('success', 'Complaint resolved and the final response emailed to the complainant.');
    }

    /** Attachments are never public: this is the only way to open one. */
    public function attachment(Request $request, Grievance $grievance, GrievanceAttachment $attachment, GrievanceService $service)
    {
        $this->authorizeFor($request, 'grievances.view', $grievance);
        abort_unless($attachment->grievance_id === $grievance->id, 404);

        $path = $service->attachmentPath($attachment);
        abort_unless($path, 404, 'The file is missing.');

        ActivityLog::record(ActivityLog::ACTION_GRIEVANCE_ATTACHMENT_OPENED, $grievance,
            "Complaint {$grievance->reference}: attachment \"{$attachment->original_name}\" opened.");

        $inline = $request->boolean('inline') && $attachment->isImage();

        return response()->file($path, [
            'Content-Type' => $attachment->mime,
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.addcslashes($attachment->original_name, '"\\').'"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    // ---- helpers --------------------------------------------------------------

    private function authorizeFor(Request $request, string $permission, Grievance $grievance): void
    {
        if (! Grievance::userMay($request->user(), $permission, $grievance)) {
            abort(403);
        }
    }

    /** Active staff who can work on this complaint (grievances.edit in its area). */
    private function officersFor(Grievance $grievance): Collection
    {
        return User::where('is_active', true)
            ->whereIn('role', DB::table('roles')->where('admin_panel', true)->pluck('key')->all() ?: User::ADMIN_PANEL_ROLES)
            ->orderBy('name')->get(['id', 'name', 'email', 'role', 'all_areas', 'is_active'])
            ->filter(fn (User $u) => Grievance::userMay($u, 'grievances.edit', $grievance))
            ->values();
    }

    private function date($value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }
}
