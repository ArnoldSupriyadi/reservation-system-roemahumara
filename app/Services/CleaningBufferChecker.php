<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Models\Area;
use App\Models\Reservation;
use App\Support\CleaningBufferViolation;
use App\Support\Jam;
use Illuminate\Support\Collection;

/**
 * Jarak wajib antara dua acara di area yang menuntut waktu bersih-bersih.
 *
 * SENGAJA TERPISAH dari ConflictChecker, dan pemisahan itu bukan kerapian.
 * ConflictChecker menegakkan aturan #12: bentrok tidak dilarang, tapi menuntut
 * penjelasan di Remark. Aturan di sini menolak keras. Menggabungkan keduanya —
 * misalnya dengan melebarkan jendela di dalam ConflictChecker — akan membuat
 * aturan #12 ikut berubah untuk SEMUA area diam-diam, dan peringatan "Area
 * bentrok" mulai muncul untuk booking yang tidak tumpang tindih sama sekali.
 *
 * Area mana yang tunduk ditentukan DATA (areas.cleaning_buffer_minutes), bukan
 * daftar nama di dalam kode. Nama area di sistem ini sudah pernah berganti, dan
 * daftar nama yang diketik di tempat lain berhenti cocok tanpa bersuara.
 */
class CleaningBufferChecker
{
    /**
     * @return Collection<int, CleaningBufferViolation>
     */
    public function check(
        ?int $areaId,
        string $date,
        Jam|string $startTime,
        Jam|string|null $endTime,
        ?int $ignoreId = null
    ): Collection {
        if ($areaId === null) {
            return collect();
        }

        $area = Area::find($areaId);

        // Jam mulai yang tidak terbaca bukan urusan pemeriksa ini — menolaknya
        // tugas validasi form (lihat Jam::dari()). Tanpa penjagaan ini,
        // window() memanggil method pada null dan penyimpanan tumbang dengan
        // error PHP alih-alih pesan. Berbeda dari ConflictChecker, pemeriksa
        // ini berjalan pada SETIAP penyimpanan, bukan hanya saat Remark kosong.
        if ($area === null || Jam::dari($startTime) === null) {
            return collect();
        }

        [$start, $end] = $this->window($startTime, $endTime);

        // Area yang meliputinya ikut: GRAND BALLROOM memakai ruang BALLROOM 1
        // dan 2, jadi acara di salah satunya menuntut jeda di yang lain.
        $areaIds = $area->occupiedAreaIds();

        return Reservation::query()
            ->with(['area:id,name,cleaning_buffer_minutes'])
            ->whereIn('area_id', $areaIds)
            ->whereDate('reservation_date', $date)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            // Reservasi batal tidak memakai tempat, jadi tidak ada yang perlu
            // dibersihkan sesudahnya (sejalan aturan #9).
            ->where(fn ($q) => $q
                ->whereNull('status')
                ->orWhere('status', '!=', ReservationStatus::Cancelled->value))
            ->get()
            ->map(function (Reservation $other) use ($area, $start, $end) {
                // Jeda wajib = yang terbesar di antara kedua area. Dua-duanya
                // kosong berarti aturan ini tidak berlaku untuk pasangan ini.
                $jeda = max(
                    $area->cleaning_buffer_minutes ?? 0,
                    $other->area?->cleaning_buffer_minutes ?? 0,
                );

                if ($jeda === 0) {
                    return null;
                }

                [$otherStart, $otherEnd] = $this->window($other->start_time, $other->end_time);

                // Jarak antar-jendela. Negatif berarti tumpang tindih, dan itu
                // ikut tertolak — tumpang tindih lebih buruk daripada terlalu
                // rapat.
                $jarak = $otherStart >= $end
                    ? $otherStart - $end
                    : ($start >= $otherEnd ? $start - $otherEnd : -1);

                if ($jarak >= $jeda) {
                    return null;
                }

                $sesudahnya = $otherEnd <= $start;

                return new CleaningBufferViolation(
                    blocker: $other,
                    bufferMinutes: $jeda,
                    earliestStart: $sesudahnya ? Jam::dariMenit($otherEnd + $jeda) : null,
                    latestEnd: $sesudahnya ? null : Jam::dariMenit($otherStart - $jeda),
                );
            })
            ->filter()
            ->values();
    }

    /**
     * Rentang efektif sebuah reservasi dalam menit sejak tengah malam.
     * Reservasi tanpa end_time diasumsikan berdurasi default — perlakuan yang
     * sama persis dengan ConflictChecker.
     *
     * @return array{0: int, 1: int}
     */
    private function window(Jam|string $startTime, Jam|string|null $endTime): array
    {
        $start = Jam::dari($startTime)->menitSejakTengahMalam();
        $selesai = Jam::dari($endTime);

        $end = $selesai !== null
            ? $selesai->menitSejakTengahMalam()
            : $start + config('reservation.default_duration_minutes');

        return [$start, $end];
    }
}
