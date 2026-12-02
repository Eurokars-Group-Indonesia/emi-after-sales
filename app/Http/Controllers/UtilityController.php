<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;


class UtilityController extends Controller
{

    

    public function start(Request $request)
    {
        $dataInsert['job_name'] = $request->job_name;
        $dataInsert['status'] = 'RUNNING';
        $dataInsert['start_time'] = now();

        DB::table('sync_logs')->insert($dataInsert);
    }

    public function finish(Request $request)
    {
        $log = DB::table('sync_logs')
                ->where('status', 'RUNNING')
                ->orderByDesc('start_time')
                ->first();

        if($log) {

            $dataUpdateLog['status'] = $request->status;
            $dataUpdateLog['end_time'] = now();
            $dataUpdateLog['message'] = $request->message;

            DB::table('sync_logs')->where('id', $log->id)->update($dataUpdateLog);
        }
        return response()->json(['status' => 'ok']);
    }

    public function status()
    {
        $running = DB::table('sync_logs')->where('status', 'RUNNING')->exists();

        return response()->json([
            'is_running' => $running
        ]);
    }

    public function sync_index()
    {
        $base  = DB::table('sync_logs');
        $since = now()->subDays(7);

        $summary = [
            'total'       => (clone $base)->count(),
            'last'        => (clone $base)->orderByDesc('start_time')->orderByDesc('id')->first(),
            'lastSuccess' => (clone $base)->where('status', 'SUCCESS')->orderByDesc('end_time')->first(),
            'running'     => (clone $base)->where('status', 'RUNNING')->count(),
            'last7'       => (clone $base)->where('start_time', '>=', $since)
                ->select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->pluck('total', 'status'),
        ];

        return view('aftersales.atpm.page_sync.sync_monitoring', [
            'summary' => $summary,
            'jobs'    => (clone $base)->whereNotNull('job_name')->distinct()->orderBy('job_name')->pluck('job_name'),
        ]);
    }

    public function sync_logs_datatable(Request $request)
    {
        $query = DB::table('sync_logs')->select(['id', 'job_name', 'status', 'start_time', 'end_time', 'message']);

        if ($request->filled('job_name')) {
            $query->where('job_name', $request->input('job_name'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($from = $this->parseDate($request->input('date_from'))) {
            $query->where('start_time', '>=', $from->startOfDay()->toDateTimeString());
        }
        if ($to = $this->parseDate($request->input('date_to'))) {
            $query->where('start_time', '<', $to->addDay()->startOfDay()->toDateTimeString());
        }

        return DataTables::of($query)
            ->editColumn('start_time', fn ($row) => $row->start_time ? date('d-m-Y H:i:s', strtotime($row->start_time)) : '-')
            ->editColumn('end_time', fn ($row) => $row->end_time ? date('d-m-Y H:i:s', strtotime($row->end_time)) : '-')
            ->addColumn('duration', function ($row) {
                if (!$row->start_time || !$row->end_time) return '-';
                $diff = strtotime($row->end_time) - strtotime($row->start_time);
                if ($diff < 60)   return $diff . 's';
                if ($diff < 3600) return floor($diff / 60) . 'm ' . ($diff % 60) . 's';
                return floor($diff / 3600) . 'h ' . floor(($diff % 3600) / 60) . 'm ' . ($diff % 60) . 's';
            })
            ->orderColumn('start_time', 'start_time $1, id $1')
            ->make(true);
    }

    private function parseDate($value): ?Carbon
    {
        if (!$value) return null;
        try {
            return Carbon::createFromFormat('Y-m-d', $value);
        } catch (\Throwable $e) {
            return null;
        }
    }


    public function sync_information()
    {
        return view('atpm.page_sync.sync_information');
    }




    
}
