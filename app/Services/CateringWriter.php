<?php

namespace App\Services;

use App\Exceptions\InvalidCateringException;
use App\Exceptions\StaleCateringException;
use App\Models\Catering;
use App\Models\User;
use App\Support\Jam;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya jalan menyimpan catering — padanan ReservationWriter (aturan #5).
 *
 * Membawa idempotency, optimistic lock lewat `version` (aturan #6), dan nomor
 * UCR-n dari NumberSequence di dalam transaksi (aturan #11).
 *
 * Yang SENGAJA tidak diperiksa: jam operasional venue, bentrok, dan jeda
 * bersih-bersih. Catering berlangsung di luar venue, dan dua catering di jam
 * yang sama sah (keputusan Arnold 2026-12-03 — fungsinya pencatat).
 */
class CateringWriter
{
    private const DUPLICATE_ERROR = 1062;

    private const IDEMPOTENCY_INDEX = 'caterings_idempotency_key_unique';

    /** Kolom wajib dan labelnya untuk pesan. */
    private const WAJIB = [
        'event_date' => 'Tanggal',
        'start_time' => 'Jam mulai',
        'client_name' => 'Klien',
        'location' => 'Lokasi',
        'pax' => 'Pax',
        'pic_id' => 'PIC',
    ];

    public function __construct(private readonly NumberSequence $sequence) {}

    public function create(array $data, string $idempotencyKey, User $actor): Catering
    {
        $existing = Catering::where('idempotency_key', $idempotencyKey)->first();

        if ($existing) {
            return $existing;
        }

        $this->guardRules($data, null);

        $menus = $this->pullMenus($data);

        try {
            return DB::transaction(function () use ($data, $menus, $idempotencyKey, $actor) {
                $catering = new Catering;
                $catering->fill($data);
                $catering->catering_number = Catering::NUMBER_PREFIX.$this->sequence->next('catering');
                $catering->idempotency_key = $idempotencyKey;
                $catering->created_by = $actor->id;
                $catering->version = 1;
                $catering->save();

                $catering->menus()->sync($menus ?? []);

                return $catering;
            });
        } catch (QueryException $e) {
            // Submit kedua yang tiba bersamaan dengan yang pertama.
            if ($this->violates($e, self::IDEMPOTENCY_INDEX)) {
                return Catering::where('idempotency_key', $idempotencyKey)->firstOrFail();
            }

            throw $e;
        }
    }

    public function update(Catering $catering, array $data, int $expectedVersion, User $actor): Catering
    {
        $menus = $this->pullMenus($data);

        return DB::transaction(function () use ($catering, $data, $menus, $expectedVersion, $actor) {
            $fresh = Catering::whereKey($catering->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($fresh->version !== $expectedVersion) {
                throw new StaleCateringException;
            }

            $this->guardRules($data, $fresh);

            $fresh->fill($data);
            $fresh->version = $fresh->version + 1;
            $fresh->updated_by = $actor->id;
            $fresh->save();

            // null = kunci menu_items tidak dikirim (jangan sentuh menu);
            // larik kosong = pengguna menghapus semua menunya (aturan #15).
            if ($menus !== null) {
                $fresh->menus()->sync($menus);
            }

            return $fresh;
        });
    }

    /**
     * Bentuknya sama dengan ReservationWriter::pullMenus(): dikeluarkan dari
     * data supaya tidak ikut fill(), lalu diubah jadi bentuk sync().
     *
     * @return array<int, array{pax: int, remark: ?string}>|null
     */
    private function pullMenus(array &$data): ?array
    {
        if (! array_key_exists('menu_items', $data)) {
            return null;
        }

        $items = $data['menu_items'];
        unset($data['menu_items']);

        return collect($items ?? [])
            ->filter(fn ($baris) => filled($baris['menu_id'] ?? null))
            ->mapWithKeys(fn ($baris) => [
                (int) $baris['menu_id'] => [
                    'pax' => max(1, (int) ($baris['pax'] ?? 1)),
                    'remark' => filled($baris['remark'] ?? null) ? trim($baris['remark']) : null,
                ],
            ])
            ->all();
    }

    /**
     * Diperiksa terhadap keadaan HASIL perubahan: update() menerima larik
     * parsial, jadi menaikkan pax saja tetap bisa merusak rentang pax.
     */
    private function guardRules(array $data, ?Catering $current): void
    {
        $state = $this->effectiveState($data, $current);

        foreach (self::WAJIB as $kolom => $label) {
            if (blank($state[$kolom])) {
                throw InvalidCateringException::missingField($kolom, $label);
            }
        }

        $mulai = Jam::dari($state['start_time']);
        $selesai = Jam::dari($state['end_time']);

        // Hari yang sama: jam selesai di bawah jam mulai bukan "lewat tengah
        // malam", melainkan salah ketik — kalender tidak bisa menggambarnya.
        if ($mulai !== null && $selesai !== null && ! $mulai->sebelum($selesai)) {
            throw InvalidCateringException::endNotAfterStart((string) $mulai, (string) $selesai);
        }

        $bawah = (int) $state['pax'];
        $atas = $state['pax_max'] === null ? null : (int) $state['pax_max'];

        if ($atas !== null && $atas <= $bawah) {
            throw InvalidCateringException::invalidPaxRange($bawah, $atas);
        }
    }

    /** @return array<string, mixed> */
    private function effectiveState(array $data, ?Catering $current): array
    {
        $pick = fn (string $key) => array_key_exists($key, $data) ? $data[$key] : $current?->getAttribute($key);

        $state = [];

        foreach ([...array_keys(self::WAJIB), 'end_time', 'pax_max'] as $kolom) {
            $state[$kolom] = $pick($kolom);
        }

        if ($state['event_date'] instanceof CarbonInterface) {
            $state['event_date'] = $state['event_date']->toDateString();
        }

        foreach (['client_name', 'location'] as $teks) {
            $state[$teks] = is_string($state[$teks]) ? trim($state[$teks]) : $state[$teks];
        }

        $state['start_time'] = $state['start_time'] === null ? null : (string) $state['start_time'];
        $state['end_time'] = $state['end_time'] === null ? null : (string) $state['end_time'];

        return $state;
    }

    private function violates(QueryException $e, string $index): bool
    {
        return ($e->errorInfo[1] ?? null) === self::DUPLICATE_ERROR
            && str_contains($e->getMessage(), $index);
    }
}
