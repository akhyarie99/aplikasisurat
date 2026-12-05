<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Correspondence;
use App\Models\Disposition;
use App\Models\NotificationLog;
use App\Models\Unit;
use App\Support\WorkingHoursHelper;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

class AnalyticsReportController extends Controller
{
    public function dashboard(): JsonResponse
    {
        $tz = config('correspondence.quiet_hours.timezone', 'Asia/Jakarta');
        $dbTz = config('app.timezone', 'UTC');
        $now = now($tz);

        $data = Cache::remember('analytics.dashboard.summary', 60, function () use ($now, $dbTz) {
            $monthStart = $now->copy()->startOfMonth()->timezone($dbTz);
            $lastMonthStart = $now->copy()->subMonthNoOverflow()->startOfMonth()->timezone($dbTz);
            $lastMonthEnd = $now->copy()->subMonthNoOverflow()->endOfMonth()->timezone($dbTz);
            $todayStart = $now->copy()->startOfDay()->timezone($dbTz);
            $todayEnd = $now->copy()->endOfDay()->timezone($dbTz);

            $incomingThisMonth = Correspondence::where('type', Correspondence::TYPE_INCOMING)
                ->where('created_at', '>=', $monthStart)->count();
            $incomingLastMonth = Correspondence::where('type', Correspondence::TYPE_INCOMING)
                ->whereBetween('created_at', [$lastMonthStart, $lastMonthEnd])->count();
            $outgoingTotal = Correspondence::where('type', Correspondence::TYPE_OUTGOING)->count();

            $waitingLeader = Correspondence::where('type', Correspondence::TYPE_INCOMING)
                ->whereIn('status', [Correspondence::STATUS_SUBMITTED_TO_LEADER, Correspondence::STATUS_READ_BY_LEADER])
                ->count();

            $activeDispositions = Disposition::where('status', '!=', Disposition::STATUS_COMPLETED)->count();
            $dueToday = Disposition::where('status', '!=', Disposition::STATUS_COMPLETED)
                ->whereBetween('due_at', [$todayStart, $todayEnd])->count();
            $totalOverdue = Disposition::where('status', '!=', Disposition::STATUS_COMPLETED)
                ->whereNotNull('due_at')
                ->where('due_at', '<', now())->count();

            // SLA Compliance Rate for completed dispositions
            $completedDispositions = Disposition::where('status', Disposition::STATUS_COMPLETED)
                ->whereNotNull('due_at')
                ->whereNotNull('completed_at')
                ->get();
            $onTimeCount = $completedDispositions->filter(fn ($d) => $d->completed_at->lte($d->due_at))->count();
            $slaRate = $completedDispositions->isNotEmpty()
                ? round(($onTimeCount / $completedDispositions->count()) * 100, 1)
                : 100.0;

            // Average Turnaround Time (working hours)
            $leaderAttSamples = Correspondence::where('type', Correspondence::TYPE_INCOMING)
                ->whereNotNull('submitted_at')
                ->with(['dispositions' => fn ($q) => $q->orderBy('created_at')])
                ->get()
                ->filter(fn ($c) => $c->dispositions->isNotEmpty())
                ->map(fn ($c) => WorkingHoursHelper::workingHoursBetween($c->submitted_at, $c->dispositions->first()->created_at));

            $unitAttSamples = $completedDispositions->map(
                fn ($d) => WorkingHoursHelper::workingHoursBetween($d->created_at, $d->completed_at)
            );

            $attLeaderHours = $leaderAttSamples->isNotEmpty() ? round($leaderAttSamples->avg(), 2) : 0.0;
            $attUnitHours = $unitAttSamples->isNotEmpty() ? round($unitAttSamples->avg(), 2) : 0.0;

            // Monthly SLA Compliance Trend (last 6 months)
            $trend = [];
            for ($i = 5; $i >= 0; $i--) {
                $m = $now->copy()->subMonthsNoOverflow($i);
                $mStart = $m->copy()->startOfMonth()->timezone($dbTz);
                $mEnd = $m->copy()->endOfMonth()->timezone($dbTz);
                $inMonth = $completedDispositions->filter(fn ($d) => $d->completed_at->between($mStart, $mEnd));
                $onTime = $inMonth->filter(fn ($d) => $d->completed_at->lte($d->due_at))->count();
                $late = $inMonth->count() - $onTime;
                $trend[] = [
                    'month' => $m->format('M Y'),
                    'on_time' => $onTime,
                    'late' => $late,
                ];
            }

            // Bottleneck & Workload per Unit
            $unitWorkload = Unit::all()->map(function ($u) {
                $active = Disposition::where('to_unit_id', $u->id)
                    ->where('status', '!=', Disposition::STATUS_COMPLETED)->count();
                $overdue = Disposition::where('to_unit_id', $u->id)
                    ->where('status', '!=', Disposition::STATUS_COMPLETED)
                    ->whereNotNull('due_at')
                    ->where('due_at', '<', now())->count();
                return [
                    'unit' => $u->code,
                    'name' => $u->name,
                    'active' => $active,
                    'overdue' => $overdue,
                ];
            })->values();

            // Priority distribution
            $priorityDist = [];
            foreach (Correspondence::PRIORITIES as $p) {
                $priorityDist[$p] = Correspondence::where('priority', $p)->count();
            }

            // Notification stats
            $notifStats = [
                'wa_sent' => NotificationLog::where('channel', 'wa')->where('status', 'sent')->count(),
                'wa_failed' => NotificationLog::where('channel', 'wa')->where('status', 'failed')->count(),
                'email_sent' => NotificationLog::where('channel', 'email')->where('status', 'sent')->count(),
                'email_failed' => NotificationLog::where('channel', 'email')->where('status', 'failed')->count(),
            ];

            return [
                'kpis' => [
                    'incoming_this_month' => $incomingThisMonth,
                    'incoming_last_month' => $incomingLastMonth,
                    'outgoing_total' => $outgoingTotal,
                    'waiting_leader' => $waitingLeader,
                    'active_dispositions' => $activeDispositions,
                    'due_today' => $dueToday,
                    'total_overdue' => $totalOverdue,
                    'sla_compliance_rate' => $slaRate,
                    'att_leader_hours' => $attLeaderHours,
                    'att_unit_hours' => $attUnitHours,
                ],
                'sla_trend' => $trend,
                'unit_workload' => $unitWorkload,
                'priority_distribution' => $priorityDist,
                'notification_stats' => $notifStats,
            ];
        });

        return response()->json(['data' => $data]);
    }

    public function traffic(Request $request): JsonResponse
    {
        $tz = config('correspondence.quiet_hours.timezone', 'Asia/Jakarta');
        $dbTz = config('app.timezone', 'UTC');
        $now = now($tz);

        $period = in_array($request->query('period'), ['daily', 'weekly', 'monthly', 'yearly'], true)
            ? $request->query('period')
            : 'monthly';

        $scope = in_array($request->query('destination_scope'), ['today', 'week', 'month', 'year', 'all'], true)
            ? $request->query('destination_scope')
            : 'all';

        // 1. Multi-horizon snapshots (Today, Week, Month, Year) converted to DB storage timezone
        $ranges = [
            'today' => [$now->copy()->startOfDay()->timezone($dbTz), $now->copy()->endOfDay()->timezone($dbTz)],
            'this_week' => [$now->copy()->startOfWeek()->timezone($dbTz), $now->copy()->endOfWeek()->timezone($dbTz)],
            'this_month' => [$now->copy()->startOfMonth()->timezone($dbTz), $now->copy()->endOfMonth()->timezone($dbTz)],
            'this_year' => [$now->copy()->startOfYear()->timezone($dbTz), $now->copy()->endOfYear()->timezone($dbTz)],
        ];

        $snapshots = [];
        foreach ($ranges as $key => [$start, $end]) {
            $snapshots[$key] = [
                'incoming' => Correspondence::where('type', Correspondence::TYPE_INCOMING)
                    ->whereBetween('created_at', [$start, $end])->count(),
                'outgoing' => Correspondence::where('type', Correspondence::TYPE_OUTGOING)
                    ->whereBetween('created_at', [$start, $end])->count(),
            ];
        }

        // 2. Time-series buckets for chosen period
        $series = [];
        if ($period === 'daily') {
            for ($i = 13; $i >= 0; $i--) {
                $day = $now->copy()->subDays($i);
                $start = $day->copy()->startOfDay()->timezone($dbTz);
                $end = $day->copy()->endOfDay()->timezone($dbTz);
                $series[] = [
                    'label' => $day->format('d/m'),
                    'incoming' => Correspondence::where('type', Correspondence::TYPE_INCOMING)->whereBetween('created_at', [$start, $end])->count(),
                    'outgoing' => Correspondence::where('type', Correspondence::TYPE_OUTGOING)->whereBetween('created_at', [$start, $end])->count(),
                ];
            }
        } elseif ($period === 'weekly') {
            for ($i = 11; $i >= 0; $i--) {
                $wk = $now->copy()->subWeeks($i);
                $start = $wk->copy()->startOfWeek()->timezone($dbTz);
                $end = $wk->copy()->endOfWeek()->timezone($dbTz);
                $series[] = [
                    'label' => 'Mgg ' . $wk->copy()->startOfWeek()->format('d/m'),
                    'incoming' => Correspondence::where('type', Correspondence::TYPE_INCOMING)->whereBetween('created_at', [$start, $end])->count(),
                    'outgoing' => Correspondence::where('type', Correspondence::TYPE_OUTGOING)->whereBetween('created_at', [$start, $end])->count(),
                ];
            }
        } elseif ($period === 'monthly') {
            for ($i = 11; $i >= 0; $i--) {
                $m = $now->copy()->subMonthsNoOverflow($i);
                $start = $m->copy()->startOfMonth()->timezone($dbTz);
                $end = $m->copy()->endOfMonth()->timezone($dbTz);
                $series[] = [
                    'label' => $m->format('M Y'),
                    'incoming' => Correspondence::where('type', Correspondence::TYPE_INCOMING)->whereBetween('created_at', [$start, $end])->count(),
                    'outgoing' => Correspondence::where('type', Correspondence::TYPE_OUTGOING)->whereBetween('created_at', [$start, $end])->count(),
                ];
            }
        } else {
            for ($i = 4; $i >= 0; $i--) {
                $y = $now->copy()->subYears($i);
                $start = $y->copy()->startOfYear()->timezone($dbTz);
                $end = $y->copy()->endOfYear()->timezone($dbTz);
                $series[] = [
                    'label' => $y->format('Y'),
                    'incoming' => Correspondence::where('type', Correspondence::TYPE_INCOMING)->whereBetween('created_at', [$start, $end])->count(),
                    'outgoing' => Correspondence::where('type', Correspondence::TYPE_OUTGOING)->whereBetween('created_at', [$start, $end])->count(),
                ];
            }
        }

        // 3. Outgoing destinations breakdown ("keluar ke mana saja")
        $destQuery = Correspondence::with('contact:id,name,organization,phone,email')
            ->where('type', Correspondence::TYPE_OUTGOING)
            ->orderByDesc('id');

        if ($scope === 'today') {
            $destQuery->whereBetween('created_at', $ranges['today']);
        } elseif ($scope === 'week') {
            $destQuery->whereBetween('created_at', $ranges['this_week']);
        } elseif ($scope === 'month') {
            $destQuery->whereBetween('created_at', $ranges['this_month']);
        } elseif ($scope === 'year') {
            $destQuery->whereBetween('created_at', $ranges['this_year']);
        }

        if ($search = trim((string) $request->query('destination_search', ''))) {
            $destQuery->where(function ($q) use ($search) {
                $q->where('letter_number', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%")
                    ->orWhereHas('contact', fn ($c) => $c->where('name', 'like', "%{$search}%")->orWhere('organization', 'like', "%{$search}%"));
            });
        }

        $grouped = $destQuery->get()
            ->groupBy(fn ($c) => $c->contact_id ? ('c:' . $c->contact_id) : 'internal')
            ->map(function ($items, $key) {
                $first = $items->first();
                $destName = $first->contact?->organization ?: ($first->contact?->name ?: 'Tujuan Internal / Belum Dipilih');
                $approvedOrSent = $items->whereIn('status', [
                    Correspondence::STATUS_APPROVED,
                    Correspondence::STATUS_SENT,
                    Correspondence::STATUS_ARCHIVED,
                ])->count();

                return [
                    'destination_key' => $key,
                    'contact_id' => $first->contact_id,
                    'destination_name' => $destName,
                    'contact_person' => $first->contact?->name,
                    'contact_phone' => $first->contact?->phone,
                    'total_letters' => $items->count(),
                    'approved_or_sent' => $approvedOrSent,
                    'latest_letter_number' => $first->letter_number ?: '(Draft)',
                    'latest_subject' => $first->subject,
                    'latest_status' => $first->status,
                    'latest_date' => $first->created_at?->toIso8601String(),
                ];
            })
            ->sortByDesc('total_letters')
            ->values();

        $totalDest = $grouped->count();
        $perPage = max(5, min(50, (int) $request->query('per_page', 10)));
        $lastPage = max(1, (int) ceil($totalDest / $perPage));
        $page = max(1, min($lastPage, (int) $request->query('page', 1)));
        $offset = ($page - 1) * $perPage;

        return response()->json([
            'data' => [
                'period' => $period,
                'destination_scope' => $scope,
                'snapshots' => $snapshots,
                'series' => $series,
                'outgoing_destinations' => [
                    'data' => $grouped->slice($offset, $perPage)->values(),
                    'current_page' => $page,
                    'last_page' => $lastPage,
                    'per_page' => $perPage,
                    'total' => $totalDest,
                    'from' => $totalDest > 0 ? $offset + 1 : 0,
                    'to' => min($offset + $perPage, $totalDest),
                ],
            ],
        ]);
    }

    public function export(Request $request): Response
    {
        $reportType = $request->query('report_type', 'agenda');
        $format = $request->query('format', 'json');

        if ($reportType === 'audit' && ! $request->user()->hasRole(['super_admin', 'pimpinan'])) {
            return response()->json(['message' => 'Hanya Pimpinan dan Super Admin yang dapat mengakses audit dokumen rahasia.'], 403);
        }

        [$title, $headers, $rows] = match ($reportType) {
            'sla' => $this->buildSlaReport($request),
            'aging' => $this->buildAgingReport($request),
            'audit' => $this->buildSecretAuditReport($request),
            default => $this->buildAgendaReport($request),
        };

        if ($format === 'json') {
            $total = count($rows);
            $perPage = max(5, min(100, (int) $request->query('per_page', 10)));
            $lastPage = max(1, (int) ceil($total / $perPage));
            $page = max(1, min($lastPage, (int) $request->query('page', 1)));
            $offset = ($page - 1) * $perPage;
            $pagedRows = array_slice($rows, $offset, $perPage);

            return response()->json([
                'title' => $title,
                'headers' => $headers,
                'rows' => array_values($pagedRows),
                'meta' => [
                    'total' => $total,
                    'page' => $page,
                    'per_page' => $perPage,
                    'last_page' => $lastPage,
                    'from' => $total > 0 ? $offset + 1 : 0,
                    'to' => min($offset + $perPage, $total),
                ],
            ]);
        }

        if ($format === 'pdf') {
            $pdf = Pdf::loadView('pdf.report_table', [
                'title' => $title,
                'headers' => $headers,
                'rows' => $rows,
            ])->setPaper('a4', 'landscape');

            return response($pdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "attachment; filename=\"{$reportType}-report.pdf\"",
            ]);
        }

        if ($format === 'csv') {
            $stream = fopen('php://temp', 'r+');
            fputcsv($stream, $headers);
            foreach ($rows as $r) {
                fputcsv($stream, $r);
            }
            rewind($stream);
            $csv = stream_get_contents($stream);
            fclose($stream);

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$reportType}-report.csv\"",
            ]);
        }

        // Excel (.xlsx) via PhpSpreadsheet
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray($headers, null, 'A1');
        if ($rows !== []) {
            $sheet->fromArray($rows, null, 'A2');
        }

        $writer = new Xlsx($spreadsheet);
        ob_start();
        $writer->save('php://output');
        $xlsxBinary = ob_get_clean();

        return response($xlsxBinary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$reportType}-report.xlsx\"",
        ]);
    }

    protected function buildAgendaReport(Request $request): array
    {
        $query = Correspondence::with('contact')->orderByDesc('id');
        if ($from = $request->query('date_from')) {
            $query->whereDate('created_at', '>=', $from);
        }
        if ($to = $request->query('date_to')) {
            $query->whereDate('created_at', '<=', $to);
        }
        if ($type = $request->query('type')) {
            $query->where('type', $type);
        }
        if ($priority = $request->query('priority')) {
            $query->where('priority', $priority);
        }
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('agenda_number', 'like', "%{$search}%")
                    ->orWhere('letter_number', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%")
                    ->orWhereHas('contact', fn ($c) => $c->where('name', 'like', "%{$search}%")->orWhere('organization', 'like', "%{$search}%"));
            });
        }

        $rows = $query->get()->map(fn ($c) => [
            $c->type === 'incoming' ? 'Masuk' : 'Keluar',
            $c->agenda_number ?: '-',
            $c->letter_number ?: '-',
            $c->subject,
            $c->contact?->organization ?: ($c->contact?->name ?: '-'),
            strtoupper($c->priority),
            $c->status,
            $c->created_at?->format('Y-m-d H:i') ?? '-',
        ])->all();

        return [
            'Buku Agenda Surat Masuk & Keluar',
            ['Jenis', 'No. Agenda', 'No. Surat', 'Perihal', 'Kontak/Instansi', 'Sifat', 'Status', 'Tanggal'],
            $rows,
        ];
    }

    protected function buildSlaReport(Request $request): array
    {
        $unitsQuery = Unit::query()->orderBy('code');
        if ($search = trim((string) $request->query('search', ''))) {
            $unitsQuery->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%");
            });
        }

        $rows = $unitsQuery->get()->map(function ($u) use ($request) {
            $dispQuery = Disposition::where('to_unit_id', $u->id);
            if ($from = $request->query('date_from')) {
                $dispQuery->whereDate('created_at', '>=', $from);
            }
            if ($to = $request->query('date_to')) {
                $dispQuery->whereDate('created_at', '<=', $to);
            }

            $all = $dispQuery->get();
            $completed = $all->where('status', Disposition::STATUS_COMPLETED);
            $onTime = $completed->filter(fn ($d) => $d->due_at && $d->completed_at && $d->completed_at->lte($d->due_at))->count();
            $escalations = (int) $all->sum('escalation_level');

            return [
                $u->code,
                $u->name,
                $all->count(),
                $completed->count(),
                $onTime,
                $all->where('status', '!=', Disposition::STATUS_COMPLETED)->where('due_at', '<', now())->count(),
                $escalations,
            ];
        })->all();

        return [
            'Laporan Kinerja SLA & Disposisi per Unit',
            ['Kode', 'Unit', 'Total Tugas', 'Selesai', 'Tepat Waktu', 'Overdue Saat Ini', 'Total Eskalasi'],
            $rows,
        ];
    }

    protected function buildAgingReport(Request $request): array
    {
        $query = Correspondence::where('type', Correspondence::TYPE_INCOMING)
            ->whereNotIn('status', [Correspondence::STATUS_COMPLETED, Correspondence::STATUS_ARCHIVED])
            ->with('contact')
            ->orderByDesc('id');

        if ($from = $request->query('date_from')) {
            $query->whereDate('created_at', '>=', $from);
        }
        if ($to = $request->query('date_to')) {
            $query->whereDate('created_at', '<=', $to);
        }
        if ($priority = $request->query('priority')) {
            $query->where('priority', $priority);
        }
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('agenda_number', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%");
            });
        }

        $rows = $query->get()->map(function ($c) {
            $ageDays = (int) Carbon::parse($c->created_at)->diffInDays(now());
            $bucket = match (true) {
                $ageDays <= 3 => '0-3 hari',
                $ageDays <= 7 => '4-7 hari',
                default => '> 7 hari',
            };

            return [
                $c->agenda_number ?: 'DRAF',
                $c->subject,
                strtoupper($c->priority),
                $c->status,
                $ageDays . ' hari',
                $bucket,
            ];
        })->all();

        return [
            'Aging Report — Follow-Up Surat Terbuka',
            ['No. Agenda', 'Perihal', 'Sifat', 'Status', 'Usia', 'Kelompok Usia'],
            $rows,
        ];
    }

    protected function buildSecretAuditReport(Request $request): array
    {
        $secretIds = Correspondence::where('priority', Correspondence::PRIORITY_RAHASIA)->pluck('id');

        $query = AuditLog::with('user:id,name,role')
            ->where('auditable_type', Correspondence::class)
            ->whereIn('auditable_id', $secretIds)
            ->whereIn('action', ['document.signed_url_issued', 'document.downloaded', 'document.access_denied', 'correspondence.read_by_leader'])
            ->orderByDesc('id');

        if ($from = $request->query('date_from')) {
            $query->whereDate('created_at', '>=', $from);
        }
        if ($to = $request->query('date_to')) {
            $query->whereDate('created_at', '<=', $to);
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('action', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('role', 'like', "%{$search}%"));
            });
        }

        $rows = $query->get()->map(fn ($l) => [
            $l->created_at?->format('Y-m-d H:i:s') ?? '-',
            $l->user?->name ?: 'System',
            $l->user?->role ?: '-',
            $l->action,
            'Surat #' . $l->auditable_id,
            $l->ip_address ?: '-',
        ])->all();

        return [
            'Laporan Audit Trail — Akses Dokumen Rahasia',
            ['Waktu', 'Pengguna', 'Role', 'Aksi', 'Dokumen', 'IP Address'],
            $rows,
        ];
    }
}
