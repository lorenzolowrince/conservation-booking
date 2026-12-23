A system update on {{ config('app.url') }} failed.

Started: {{ $update->started_at->toMalaysia()->format('d M Y H:i') }} by {{ $update->started_by_label }}
Failed:  {{ $update->finished_at?->toMalaysia()->format('d M Y H:i') }}
(Times are Malaysia time.)
Outcome: {{ $update->outcome }}

Public booking is paused and visitors see a maintenance message. Admin
booking changes are paused too.

When the problem is fixed, a super admin verifies the system and restores
normal operation on Admin > System Status:
{{ rtrim(config('app.url'), '/') }}/admin/system-status

(A later update that completes successfully also restores it.)
