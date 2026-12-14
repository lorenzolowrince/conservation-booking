<?php

namespace App\Http\Controllers\Admin;

use App\Exports\ChangelogExport;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ChangelogEntry;
use App\Services\ChangelogReport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Admin > System Changelog (docs/system-changelog.md): every change made to
 * the system, from the git history (synced on deploy) and entered by hand.
 * changelog.view: see and download; changelog.edit: add, edit, hide, delete.
 */
class ChangelogController extends Controller
{
    public function index(Request $request)
    {
        $canEdit = $request->user()->can('changelog.edit');
        $report = ChangelogReport::fromRequest($request, $canEdit);

        $entries = $report->query()->orderByDesc('committed_at')->orderByDesc('id')
            ->paginate(config('changelog.per_page', 100))->withQueryString();

        return view('admin.changelog.index', [
            'report' => $report,
            'tiles' => ChangelogReport::tiles(),
            'summary' => $report->summary(),
            'breakdown' => $report->breakdown(),
            'entries' => $entries,
            'groups' => $this->group($entries->getCollection(), $report->group),
            'canEdit' => $canEdit,
            'hiddenCount' => $canEdit ? (clone $report->query())->where('hidden', true)->count() : 0,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['nullable', 'date_format:H:i'],
            'summary' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(array_keys(ChangelogEntry::CATEGORIES))],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);

        $at = Carbon::createFromFormat('Y-m-d H:i', $data['date'] . ' ' . (($data['time'] ?? null) ?: '09:00'), ChangelogEntry::DISPLAY_TIMEZONE)->utc();
        $entry = ChangelogEntry::create([
            'source' => ChangelogEntry::SOURCE_MANUAL,
            'committed_at' => $at,
            'title' => $data['summary'],
            'summary' => $data['summary'],
            'description' => $data['description'] ?? null,
            'category' => $data['category'],
            'category_edited' => true,
            'author_name' => $request->user()->name,
        ]);

        ActivityLog::record(ActivityLog::ACTION_CHANGELOG_CREATED, $entry, "Changelog entry added: {$entry->summary}",
            changes: ['after' => $entry->only(['committed_at', 'summary', 'category', 'description'])]);

        return redirect()->route('admin.changelog.index', ['period' => 'day', 'date' => $data['date']])
            ->with('success', 'Changelog entry added.');
    }

    public function update(Request $request, ChangelogEntry $entry)
    {
        $data = $request->validate([
            'summary' => [$entry->isManual() ? 'required' : 'nullable', 'string', 'max:255'],
            'category' => ['required', Rule::in(array_keys(ChangelogEntry::CATEGORIES))],
            'description' => ['nullable', 'string', 'max:5000'],
            'hidden' => ['nullable', 'boolean'],
        ]);

        $entry->fill([
            'summary' => ($data['summary'] ?? null) ?: null,
            'category' => $data['category'],
            'description' => ($data['description'] ?? null) ?: null,
            'hidden' => $request->boolean('hidden'),
        ]);
        if ($entry->isManual() && $entry->isDirty('summary')) {
            $entry->title = $entry->summary;
        }
        if ($entry->isDirty('category')) {
            $entry->category_edited = true;
        }

        $changed = array_diff(array_keys($entry->getDirty()), ['title', 'category_edited']);
        if (! $changed) {
            return back()->with('success', 'No changes to save.');
        }
        $before = array_intersect_key($entry->getOriginal(), array_flip($changed));
        $entry->save();

        ActivityLog::record(ActivityLog::ACTION_CHANGELOG_UPDATED, $entry, 'Changelog entry updated: ' . mb_substr($entry->display_title, 0, 150),
            changes: ['before' => $before, 'after' => $entry->only($changed)]);

        return back()->with('success', 'Changelog entry saved.');
    }

    public function destroy(ChangelogEntry $entry)
    {
        abort_unless($entry->isManual(), 403, 'Entries from the code history cannot be deleted. Hide them instead.');

        ActivityLog::record(ActivityLog::ACTION_CHANGELOG_DELETED, $entry, "Changelog entry deleted: {$entry->display_title}",
            changes: ['before' => $entry->only(['committed_at', 'summary', 'category', 'description'])]);
        $entry->delete();

        return back()->with('success', 'Changelog entry deleted.');
    }

    public function export(Request $request, string $format)
    {
        abort_unless(in_array($format, ['xlsx', 'pdf'], true), 404);
        $report = ChangelogReport::fromRequest($request, $request->user()->can('changelog.edit'));
        $entries = $report->query()->orderByDesc('committed_at')->orderByDesc('id')->get();

        ActivityLog::record(ActivityLog::ACTION_CHANGELOG_DOWNLOADED, null,
            'System Changelog downloaded as ' . strtoupper($format) . ' (' . $report->label() . ').',
            changes: ['filters' => $report->params(), 'rows' => $entries->count()]);

        if ($format === 'xlsx') {
            return Excel::download(new ChangelogExport($entries), $report->fileName('xlsx'));
        }

        return Pdf::loadView('admin.changelog.pdf', [
            'report' => $report,
            'summary' => $report->summary(),
            'breakdown' => $report->breakdown(),
            'groups' => $this->group($entries, 'day'),
            'printedBy' => $request->user()->name,
            'printedAt' => now(ChangelogEntry::DISPLAY_TIMEZONE),
        ])->setPaper('a4')->download($report->fileName('pdf'));
    }

    /** Entries grouped by day (display time) or by deploy, newest first. */
    private function group($entries, string $by): array
    {
        $groups = [];
        foreach ($entries as $e) {
            if ($by === 'deploy') {
                $key = $e->deploy_batch ?? '_none';
                $groups[$key] ??= ['label' => $e->deploy_batch ? 'Deployed ' . $e->local_deployed_at?->format('D j M Y, H:i') : 'Not deployed yet / before deploy tracking', 'entries' => []];
            } else {
                $key = $e->local_committed_at->toDateString();
                $groups[$key] ??= ['label' => $e->local_committed_at->format('l, j F Y'), 'entries' => []];
            }
            $groups[$key]['entries'][] = $e;
        }

        return array_values($groups);
    }
}
