<?php

namespace App\Services\Afsel;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Activity Log After Sales (ATPM & Dealer) → tabel tr_afsel_activity_log.
 *
 *  - logRequest() : dipanggil middleware afsel.activity untuk setiap proses (POST/PUT/PATCH/DELETE & GET export).
 *  - log()        : dipanggil langsung untuk login, gagal login, logout, ganti role.
 *
 * Pencatatan tidak boleh mengganggu proses utama: semua error hanya di-log ke laravel.log.
 * Input yang mengandung password / token tidak disimpan; file hanya dicatat nama & ukurannya.
 */
class ActivityLogService
{
    public const TABLE = 'tr_afsel_activity_log';

    public const ACTIONS = [
        'LOGIN'        => 'Login',
        'LOGIN_FAILED' => 'Gagal Login',
        'LOGOUT'       => 'Logout',
        'SWITCH_ROLE'  => 'Ganti Role',
        'CREATE'       => 'Tambah',
        'UPDATE'       => 'Ubah',
        'DELETE'       => 'Hapus',
        'PROCESS'      => 'Proses',
        'EXPORT'       => 'Export / Download',
    ];

    /** Field input yang tidak pernah disimpan (dicocokkan sebagian, huruf kecil). */
    private const SECRET_KEYS = ['password', 'token', 'secret', 'api_key', 'apikey'];

    private const MAX_REQUEST_DATA = 20000;

    public function __construct(private AfselRbacService $rbac) {}

    /**
     * Catat proses dari request HTTP. Hanya dipanggil untuk request yang memang proses
     * (lihat shouldLog), sehingga halaman / datatable biasa tidak memenuhi log.
     */
    public function logRequest(Request $request, Response $response): void
    {
        $route     = $request->route();
        $routeName = $route?->getName();
        $action    = $this->actionFor($request, (string) $routeName);
        $type      = afsel_type();

        $params    = $route ? array_filter($route->parameters(), fn ($v) => is_scalar($v)) : [];
        $subjectId = $params ? (string) reset($params) : null;

        $this->log($action, [
            'module'       => $this->moduleFor($type, (string) $routeName),
            'route_name'   => $routeName,
            'subject_id'   => $subjectId,
            'description'  => $this->resultMessage($response),
            'request_data' => $this->sanitize($request->except(['_token', '_method']) + ($request->allFiles() ? ['_files' => $this->files($request->allFiles())] : [])),
            'status_code'  => $response->getStatusCode(),
        ]);
    }

    /** Request yang dicatat: semua selain GET/HEAD/OPTIONS, plus GET download (export / template). */
    public function shouldLog(Request $request): bool
    {
        if (!in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return true;
        }

        $name = (string) $request->route()?->getName();

        return $name !== '' && preg_match('/(export|template)/i', $name) === 1;
    }

    /**
     * Simpan satu baris log. Data user diambil dari session After Sales jika tidak diisi di $data.
     *
     * @param array $data kolom tr_afsel_activity_log (user_type, user_id, username, user_name, module, description, dst.)
     */
    public function log(string $action, array $data = []): void
    {
        try {
            // Request HTTP yang sedang diproses (di console hanya jika memang ada request ber-route, mis. test)
            $request = !app()->runningInConsole() || request()->route() ? request() : null;
            $type    = $data['user_type'] ?? afsel_type();
            $userId  = $data['user_id'] ?? (session()->has('user.id') ? (string) session('user.id') : null);

            $roleName = $data['role_name'] ?? null;
            if ($roleName === null && $type && $userId && $this->rbac->hasType($type)) {
                $roleName = $this->rbac->getActiveRole($type, $userId)?->name;
            }

            $row = [
                'user_type'    => $type,
                'user_id'      => $userId,
                'username'     => $data['username'] ?? session('user.username'),
                'user_name'    => $data['user_name'] ?? session('user.name'),
                'kd_dealer'    => $data['kd_dealer'] ?? session('user.kd_dealer'),
                'role_name'    => $roleName ?: null,
                'action'       => $action,
                'module'       => $data['module'] ?? null,
                'route_name'   => $data['route_name'] ?? $request?->route()?->getName(),
                'method'       => $request?->method(),
                'url'          => $request ? $request->fullUrl() : null,
                'subject_id'   => $data['subject_id'] ?? null,
                'description'  => $data['description'] ?? null,
                'request_data' => $data['request_data'] ?? null,
                'status_code'  => $data['status_code'] ?? null,
                'ip_address'   => $request?->ip(),
                'user_agent'   => $request?->userAgent(),
                'session_id'   => $request && $request->hasSession() ? $request->session()->getId() : null,
                'date_created' => now(),
            ];

            foreach (['username' => 100, 'user_name' => 150, 'role_name' => 100, 'module' => 200, 'route_name' => 150,
                         'url' => 500, 'subject_id' => 100, 'description' => 500, 'user_agent' => 500] as $col => $max) {
                if ($row[$col] !== null) {
                    $row[$col] = mb_substr((string) $row[$col], 0, $max);
                }
            }

            DB::table(self::TABLE)->insert($row);
        } catch (\Throwable $e) {
            Log::warning('[ActivityLog] gagal mencatat ' . $action . ': ' . $e->getMessage());
        }
    }

    /** Jenis aksi dari method HTTP & nama route. */
    public function actionFor(Request $request, string $routeName): string
    {
        $method = $request->method();
        $last   = str_contains($routeName, '.') ? substr($routeName, strrpos($routeName, '.') + 1) : $routeName;

        return match (true) {
            $method === 'GET'                              => 'EXPORT',
            $method === 'DELETE' || $last === 'destroy'    => 'DELETE',
            in_array($method, ['PUT', 'PATCH'], true)      => 'UPDATE',
            in_array($last, ['store'], true)               => 'CREATE',
            (bool) preg_match('/(update|save|access)/', $last) => 'UPDATE',
            // menu-access.role.sync / menu-access.user.sync = simpan akses, bukan sync data
            (bool) preg_match('/menu-access\.(role|user)\.sync$/', $routeName) => 'UPDATE',
            default                                        => 'PROCESS',
        };
    }

    /**
     * Nama modul = jalur menu yang route-nya paling dekat dengan route proses.
     * Contoh: aftersales.atpm.category_vehicle_1.store → "Administration > Category Service > Cat Service Vehicle 1".
     */
    public function moduleFor(?string $type, string $routeName): ?string
    {
        if (!$type || !$this->rbac->hasType($type) || $routeName === '') {
            return null;
        }

        $routes = $this->menuRoutes($type);
        $parts  = explode('.', $routeName);

        // Cari dari nama route lengkap, lalu potong segmen terakhir satu per satu (minimal 3 segmen)
        for ($n = count($parts); $n >= 3; $n--) {
            $prefix = implode('.', array_slice($parts, 0, $n));

            if (isset($routes[$prefix])) {
                return $routes[$prefix];
            }
            foreach ($routes as $menuRoute => $path) {
                if (str_starts_with($menuRoute, $prefix . '.') || str_starts_with($menuRoute, $prefix . '_')) {
                    return $path;
                }
            }
        }

        return null;
    }

    /** [route_name => jalur label menu] (cache, ikut versi cache RBAC). */
    private function menuRoutes(string $type): array
    {
        $version = (int) Cache::get("afsel_rbac_version_{$type}", 0);

        return Cache::remember("afsel_activity_menu_routes_{$type}_v{$version}", 3600, function () use ($type) {
            $menus = DB::table($this->rbac->table($type, 'menus'))->get(['id', 'parent_id', 'label', 'route_name'])->keyBy('id');
            $result = [];

            foreach ($menus as $menu) {
                if (!$menu->route_name) {
                    continue;
                }
                $labels = [$menu->label];
                $id = (int) $menu->parent_id;
                $guard = 0;
                while ($id && isset($menus[$id]) && $guard++ < 50) {
                    array_unshift($labels, $menus[$id]->label);
                    $id = (int) $menus[$id]->parent_id;
                }
                $result[$menu->route_name] = implode(' > ', $labels);
            }

            return $result;
        });
    }

    /** Pesan hasil proses: message dari response JSON, atau flash / error session untuk redirect. */
    private function resultMessage(Response $response): ?string
    {
        $content = method_exists($response, 'getContent') ? $response->getContent() : null;
        $isJson  = str_contains((string) $response->headers->get('Content-Type'), 'json');

        if ($isJson && is_string($content) && $content !== '') {
            $json = json_decode($content, true);
            if (is_array($json) && isset($json['message']) && is_scalar($json['message'])) {
                return (string) $json['message'];
            }
        }

        // Flash / error session hanya relevan untuk response redirect (form biasa)
        if (!$response->isRedirection()) {
            return $response->getStatusCode() >= 400 ? 'HTTP ' . $response->getStatusCode() : null;
        }

        if (session()->has('errors')) {
            $errors = session('errors');
            if (is_object($errors) && method_exists($errors, 'first')) {
                return $errors->first() ?: null;
            }
        }

        foreach (['success', 'error', 'message', 'status'] as $key) {
            if (is_string(session($key))) {
                return session($key);
            }
        }

        return $response->getStatusCode() >= 400 ? 'HTTP ' . $response->getStatusCode() : null;
    }

    /** Hapus field rahasia (rekursif) lalu jadikan JSON. */
    private function sanitize(array $input): ?string
    {
        if (!$input) {
            return null;
        }

        $clean = function (array $data) use (&$clean) {
            foreach ($data as $key => $value) {
                $lower = strtolower((string) $key);
                foreach (self::SECRET_KEYS as $secret) {
                    if (str_contains($lower, $secret)) {
                        $data[$key] = '***';
                        continue 2;
                    }
                }
                if (is_array($value)) {
                    $data[$key] = $clean($value);
                }
            }

            return $data;
        };

        $json = json_encode($clean($input), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);

        return mb_strlen((string) $json) > self::MAX_REQUEST_DATA
            ? mb_substr($json, 0, self::MAX_REQUEST_DATA) . '…(dipotong)'
            : $json;
    }

    private function files(array $files): array
    {
        return array_map(function ($file) {
            if (is_array($file)) {
                return $this->files($file);
            }

            return method_exists($file, 'getClientOriginalName')
                ? $file->getClientOriginalName() . ' (' . number_format(((int) $file->getSize()) / 1024, 1) . ' KB)'
                : 'file';
        }, $files);
    }
}
