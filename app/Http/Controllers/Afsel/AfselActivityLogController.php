<?php

namespace App\Http\Controllers\Afsel;

use App\Http\Controllers\Controller;
use App\Services\Afsel\ActivityLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

/**
 * System Setup > Activity Log (ATPM After Sales).
 * Log login & proses seluruh user ATPM dan Dealer After Sales (tr_afsel_activity_log), hanya lihat.
 * Permission: activity-log.view (default hanya Super Admin).
 */
class AfselActivityLogController extends Controller
{
    private const TABLE = ActivityLogService::TABLE;

    public function index()
    {
        $today = now()->startOfDay();

        return view('aftersales.atpm.page_activity_log.index', [
            'actions'     => ActivityLogService::ACTIONS,
            'defaultFrom' => now()->subDays(6)->toDateString(),
            'defaultTo'   => now()->toDateString(),
            'stats'       => [
                'today'        => DB::table(self::TABLE)->where('date_created', '>=', $today)->count(),
                'users_today'  => DB::table(self::TABLE)->where('date_created', '>=', $today)->whereNotNull('user_id')
                    ->distinct()->count(DB::raw("CONCAT(COALESCE(user_type, ''), ':', user_id)")),
                'failed_login' => DB::table(self::TABLE)->where('date_created', '>=', $today)->where('action', 'LOGIN_FAILED')->count(),
                'failed_today' => DB::table(self::TABLE)->where('date_created', '>=', $today)->where('status_code', '>=', 400)->count(),
            ],
        ]);
    }

    public function datatable(Request $request)
    {
        $query = DB::table(self::TABLE)->select([
            'id', 'date_created', 'user_type', 'user_id', 'username', 'user_name', 'kd_dealer', 'role_name',
            'action', 'module', 'route_name', 'method', 'subject_id', 'description', 'status_code', 'ip_address',
        ]);

        if ($from = $this->parseDate($request->input('date_from'))) {
            $query->where('date_created', '>=', $from->startOfDay());
        }
        if ($to = $this->parseDate($request->input('date_to'))) {
            $query->where('date_created', '<', $to->addDay()->startOfDay());
        }
        if (in_array($request->input('user_type'), ['atpm', 'dealer'], true)) {
            $query->where('user_type', $request->input('user_type'));
        }
        if (array_key_exists((string) $request->input('action'), ActivityLogService::ACTIONS)) {
            $query->where('action', $request->input('action'));
        }
        if ($request->input('result') === 'ok') {
            $query->where(fn ($q) => $q->whereNull('status_code')->orWhere('status_code', '<', 400))->where('action', '!=', 'LOGIN_FAILED');
        } elseif ($request->input('result') === 'fail') {
            $query->where(fn ($q) => $q->where('status_code', '>=', 400)->orWhere('action', 'LOGIN_FAILED'));
        }
        if ($user = trim((string) $request->input('user'))) {
            $kw = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $user) . '%';
            $query->where(fn ($q) => $q->where('username', 'like', $kw)->orWhere('user_name', 'like', $kw)->orWhere('user_id', 'like', $kw));
        }

        return DataTables::of($query)
            ->filter(function ($q) use ($request) {
                $search = trim((string) $request->input('search.value'));
                if ($search === '') {
                    return;
                }
                $kw = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
                $q->where(function ($w) use ($kw) {
                    foreach (['username', 'user_name', 'module', 'description', 'route_name', 'subject_id', 'ip_address', 'role_name', 'kd_dealer'] as $col) {
                        $w->orWhere($col, 'like', $kw);
                    }
                });
            })
            ->editColumn('date_created', fn ($r) => Carbon::parse($r->date_created)->format('Y-m-d H:i:s'))
            ->addColumn('action_label', fn ($r) => ActivityLogService::ACTIONS[$r->action] ?? $r->action)
            // Waktu sama (detik yang sama) tetap urut sesuai id
            ->orderColumn('date_created', 'date_created $1, id $1')
            ->make(true);
    }

    public function show(int $id)
    {
        $row = DB::table(self::TABLE)->where('id', $id)->first();
        abort_unless($row, 404);

        $row->action_label = ActivityLogService::ACTIONS[$row->action] ?? $row->action;
        $row->request_data = $row->request_data ? (json_decode($row->request_data, true) ?? $row->request_data) : null;

        return response()->json(['status' => true, 'data' => $row]);
    }

    private function parseDate($value): ?Carbon
    {
        try {
            return $value ? Carbon::createFromFormat('Y-m-d', (string) $value) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
