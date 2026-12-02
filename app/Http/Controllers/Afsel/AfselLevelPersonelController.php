<?php

namespace App\Http\Controllers\Afsel;

use App\Http\Controllers\Controller;
use App\Models\Afsel\DealerLevelPersonel;
use App\Services\Afsel\AfselSyncConnectionException;
use App\Services\Afsel\LevelPersonelSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Master Level Personel After Sales (afsel_dealer_level_personel).
 * Tanpa hapus permanen: level yang tidak dipakai dinonaktifkan (is_active = false).
 */
class AfselLevelPersonelController extends Controller
{
    public function index(LevelPersonelSyncService $sync)
    {
        $levels = DealerLevelPersonel::query()
            ->orderByDesc('is_active')
            ->orderBy('dealer_level_personel')
            ->get();

        return view('aftersales.atpm.page_personel.level_personel', [
            'levels'    => $levels,
            'jenisList' => DealerLevelPersonel::JENIS,
            'canCreate' => afsel_can('level-personel.create'),
            'canEdit'   => afsel_can('level-personel.edit'),
            'canSync'   => afsel_can('level-personel.sync'),
            'lastSync'  => $sync->lastSync(),
        ]);
    }

    /** Cek koneksi ke WRS After Sales sebelum sync (dipanggil tombol Sync). */
    public function syncCheck(LevelPersonelSyncService $sync): JsonResponse
    {
        try {
            $total = $sync->sourceCount();
        } catch (AfselSyncConnectionException $e) {
            return $this->fail($e->getMessage(), [], 503);
        } catch (\Throwable $e) {
            report($e);
            return $this->fail('Data level personel di WRS After Sales tidak dapat dibaca. Silakan coba lagi.', [], 500);
        }

        return $this->ok('Terhubung ke WRS After Sales.', ['total' => $total]);
    }

    /** Sync dari WRS After Sales: insert data baru, update yang berubah, tanpa hapus data. */
    public function sync(LevelPersonelSyncService $sync): JsonResponse
    {
        try {
            $r = $sync->sync((string) session('user.id'));
        } catch (AfselSyncConnectionException $e) {
            return $this->fail($e->getMessage(), [], 503);
        } catch (\RuntimeException $e) {
            return $this->fail($e->getMessage(), [], 409);
        } catch (\Throwable $e) {
            report($e);
            return $this->fail('Sync gagal. Silakan coba lagi.', [], 500);
        }

        return $this->ok(sprintf(
            '%d baru, %d diperbarui, %d tidak berubah%s.',
            $r['inserted'], $r['updated'], $r['unchanged'],
            $r['skipped'] ? ', ' . count($r['skipped']) . ' dilewati' : ''
        ), ['result' => $r]);
    }

    public function store(Request $request): JsonResponse
    {
        $validator = $this->validator($request);
        if ($validator->fails()) {
            return $this->fail($validator->errors()->first(), $validator->errors()->toArray());
        }

        $data = $validator->validated();

        $id = DB::transaction(function () use ($data) {
            $id = DealerLevelPersonel::nextId();

            DealerLevelPersonel::create([
                'dealer_level_personel_id' => $id,
                'dealer_level_personel'    => $data['dealer_level_personel'],
                'jenis'                    => $data['jenis'] ?? null,
                'is_active'                => $data['is_active'] ?? true,
            ]);

            return $id;
        });

        return $this->ok('Level personel berhasil ditambahkan.', ['id' => $id]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $level = DealerLevelPersonel::find($id);
        if (!$level) {
            return $this->fail('Level personel tidak ditemukan.', [], 404);
        }

        $validator = $this->validator($request, $id);
        if ($validator->fails()) {
            return $this->fail($validator->errors()->first(), $validator->errors()->toArray());
        }

        $data = $validator->validated();

        $level->update([
            'dealer_level_personel' => $data['dealer_level_personel'],
            'jenis'                 => $data['jenis'] ?? null,
            'is_active'             => $data['is_active'] ?? $level->is_active,
        ]);

        return $this->ok('Level personel berhasil diubah.');
    }

    private function validator(Request $request, ?string $ignoreId = null)
    {
        $request->merge(['dealer_level_personel' => trim((string) $request->input('dealer_level_personel'))]);

        return Validator::make($request->all(), [
            'dealer_level_personel' => [
                'required', 'string', 'max:255',
                Rule::unique('afsel_dealer_level_personel', 'dealer_level_personel')
                    ->ignore($ignoreId, 'dealer_level_personel_id'),
            ],
            'jenis'     => ['nullable', Rule::in(DealerLevelPersonel::JENIS)],
            'is_active' => ['boolean'],
        ], [
            'dealer_level_personel.required' => 'Nama level personel wajib diisi.',
            'dealer_level_personel.unique'   => 'Nama level personel sudah ada.',
            'dealer_level_personel.max'      => 'Nama level personel maksimal 255 karakter.',
            'jenis.in'                       => 'Jenis harus Direct atau Indirect.',
        ]);
    }

    private function ok(string $message, array $extra = []): JsonResponse
    {
        return response()->json(['status' => true, 'message' => $message, 'errors' => ''] + $extra);
    }

    private function fail(string $message, array $errors = [], int $code = 422): JsonResponse
    {
        return response()->json(['status' => false, 'message' => $message, 'errors' => $errors], $code);
    }
}
