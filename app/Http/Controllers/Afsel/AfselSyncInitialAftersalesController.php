<?php

namespace App\Http\Controllers\Afsel;

use App\Http\Controllers\Controller;
use App\Services\SyncInitialAftersales\SyncInitialAftersalesRunner as Runner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;
use Yajra\DataTables\Facades\DataTables;

/**
 * Monitoring & tombol Sync Initial After Sales (WRS After Sales → WRS Connect, TRUNCATE + INSERT).
 * Tombol hanya mengantrekan permintaan; eksekusi oleh scheduler (sync-initial-aftersales:run --queued).
 */
class AfselSyncInitialAftersalesController extends Controller
{
    public function __construct(private Runner $runner)
    {
    }

    public function index()
    {
        $steps = [];
        foreach ($this->runner->steps() as $code => $s) {
            $steps[] = [
                'code'   => $code,
                'label'  => $s['label'] ?? $code,
                'source' => $s['source'],
                'target' => $s['target'],
                'filter' => $this->runner->filterLabel($s),
                'count'  => $this->safeCount($s['target']),
            ];
        }

        $src = config('database.connections.' . $this->runner->connectionName(), []);

        return view('aftersales.atpm.page_sync_initial_aftersales.index', [
            'cfg'         => config('sync_initial_aftersales'),
            'steps'       => $steps,
            'source'      => ['name' => $this->runner->connectionName(), 'host' => $src['host'] ?? null, 'database' => $src['database'] ?? null],
            'targetDb'    => DB::connection()->getDatabaseName(),
            'summary'     => $this->summary(),
            'canRun'      => afsel_can('sync-initial-aftersales.run'),
        ]);
    }

    public function datatable(Request $request)
    {
        $query = DB::table(Runner::LOG)->select(['id', 'trigger_type', 'triggered_by', 'status', 'queued_at', 'started_at',
            'finished_at', 'duration_sec', 'total_source', 'total_read', 'total_inserted', 'total_failed', 'message', 'date_created']);

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        return DataTables::of($query)
            ->editColumn('started_at', fn ($r) => $this->fmt($r->started_at ?? $r->queued_at ?? $r->date_created))
            ->editColumn('finished_at', fn ($r) => $this->fmt($r->finished_at))
            ->editColumn('triggered_by', fn ($r) => $r->triggered_by ?? '-')
            ->addColumn('duration', fn ($r) => $this->duration($r->duration_sec))
            ->orderColumn('started_at', 'id $1')
            ->make(true);
    }

    public function show(int $id): JsonResponse
    {
        $log = DB::table(Runner::LOG)->where('id', $id)->first();
        if (!$log) {
            return response()->json(['status' => false, 'message' => 'Log tidak ditemukan.'], 404);
        }

        return response()->json(['status' => true, 'log' => $this->presentLog($log), 'steps' => $this->steps($id)]);
    }

    public function status(): JsonResponse
    {
        $summary = $this->summary();
        $active  = $summary['active'];

        return response()->json([
            'status'       => true,
            'active'       => $active ? $this->presentLog($active) : null,
            'steps'        => $active ? $this->steps($active->id) : [],
            'last_status'  => $summary['last']->status ?? null,
            'last_success' => $this->fmt($summary['lastSuccess']->finished_at ?? null),
            // count(*) tabel besar tidak dihitung tiap 5 detik selama proses berjalan; progres ada di steps
            'counts'       => $active ? (object) [] : collect($this->runner->steps())->mapWithKeys(fn ($s) => [$s['target'] => $this->safeCount($s['target'])]),
        ]);
    }

    public function run(Request $request): JsonResponse
    {
        if (strtoupper(trim((string) $request->input('confirm_text'))) !== 'TRUNCATE') {
            return response()->json(['status' => false, 'message' => 'Ketik TRUNCATE untuk konfirmasi.', 'errors' => ''], 422);
        }

        try {
            $id = $this->runner->requestManual((string) (session('user.id') ?: 'unknown'));
        } catch (RuntimeException $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage(), 'errors' => ''], 422);
        }

        return response()->json([
            'status'  => true,
            'message' => "Sync Initial After Sales masuk antrean (#{$id}). Scheduler akan menjalankannya dalam ±1 menit.",
            'errors'  => '',
        ]);
    }

    private function summary(): array
    {
        $base = fn () => DB::table(Runner::LOG);

        return [
            'active'      => $base()->whereIn('status', [Runner::RUNNING, Runner::QUEUED])->orderByDesc('id')->first(),
            'last'        => $base()->whereNotIn('status', [Runner::RUNNING, Runner::QUEUED])->orderByDesc('id')->first(),
            'lastSuccess' => $base()->where('status', Runner::SUCCESS)->orderByDesc('id')->first(),
        ];
    }

    private function steps(int $logId): array
    {
        return DB::table(Runner::DETAIL)->where('log_id', $logId)->orderBy('step_no')->get()
            ->map(function ($d) {
                $d->started_at    = $this->fmt($d->started_at);
                $d->finished_at   = $this->fmt($d->finished_at);
                $d->truncated_at  = $this->fmt($d->truncated_at);
                $d->duration      = $this->duration($d->duration_sec);
                $d->error_samples = $d->error_samples ? json_decode($d->error_samples, true) : [];

                return $d;
            })->all();
    }

    private function presentLog(object $log): object
    {
        $log = clone $log;
        unset($log->lock_owner);
        $log->duration    = $this->duration($log->duration_sec);
        $log->queued_at   = $this->fmt($log->queued_at);
        $log->started_at  = $this->fmt($log->started_at);
        $log->finished_at = $this->fmt($log->finished_at);

        return $log;
    }

    private function safeCount(string $table): ?int
    {
        try {
            return DB::table($table)->count();
        } catch (Throwable) {
            return null;
        }
    }

    private function fmt($value): ?string
    {
        return $value ? Carbon::parse($value)->format('d-m-Y H:i:s') : null;
    }

    private function duration(?int $sec): string
    {
        if ($sec === null) {
            return '-';
        }

        return $sec < 60 ? "{$sec}s" : ($sec < 3600
            ? intdiv($sec, 60) . 'm ' . ($sec % 60) . 's'
            : intdiv($sec, 3600) . 'h ' . intdiv($sec % 3600, 60) . 'm');
    }
}
