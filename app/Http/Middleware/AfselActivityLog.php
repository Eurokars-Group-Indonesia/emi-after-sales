<?php

namespace App\Http\Middleware;

use App\Services\Afsel\ActivityLogService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Catat setiap proses user After Sales (ATPM & Dealer) ke Activity Log.
 * Pemakaian: dipasang di group route After Sales → ->middleware('afsel.activity')
 *
 * Yang dicatat: POST / PUT / PATCH / DELETE (tambah, ubah, hapus, sync, upload, jalankan, simpan akses)
 * dan GET download (route export / template). Halaman & datatable biasa tidak dicatat.
 * Request yang ditolak permission (403) atau gagal validasi (422) ikut tercatat beserta status-nya.
 */
class AfselActivityLog
{
    public function __construct(private ActivityLogService $activity) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($this->activity->shouldLog($request)) {
            $this->activity->logRequest($request, $response);
        }

        return $response;
    }
}
