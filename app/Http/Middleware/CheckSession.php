<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckSession
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!session()->has('user.id')) {
            return redirect()->route($this->loginRoute($request))->withErrors([
                'login' => 'Silakan login terlebih dahulu.'
            ]);
        }

        return $next($request);
    }

    /**
     * Arahkan ke halaman login aplikasi yang sedang dibuka (After Sales / Sales),
     * selain itu ke halaman pilihan WRS.
     */
    private function loginRoute(Request $request): string
    {
        // After Sales: /aftersales/..., report ATPM /atpm/report/..., report & URL lama dealer /dealer/...
        if ($request->is('aftersales', 'aftersales/*', 'atpm/*', 'dealer/*')) {
            return 'loginAfterSales';
        }

        if ($request->is('sales', 'sales/*')) {
            return 'loginSales';
        }

        return 'wrs.connect';
    }
}
