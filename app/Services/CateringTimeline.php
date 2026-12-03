<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Models\Catering;
use App\Support\Jam;
use App\Support\TimelineLanes;
use Illuminate\Support\Collection;

/**
 * Data siap gambar untuk kalender catering satu hari, 00:00–24:00.
 *
 * Satu jalur, bukan kolom per ruangan: catering tidak punya ruangan. Catering
 * yang berimpit berbagi lebar lewat TimelineLanes, sama seperti kalender
 * ballroom. Dipakai CMS dan /kalender-ucr; Blade catering.timeline tidak
 * menghitung ulang apa pun.
 *
 * Satuan keluaran sama dengan BallroomTimeline: `atas`, `tinggi` dalam persen
 * sehari; `lebar`, `geser` dalam persen lebar jalur.
 */
class CateringTimeline
{
    private const MENIT_SEHARI = 1440;

    /**
     * @return array{tanggal: string, hari_ini: bool, sekarang: ?float, blok: list<array{catering_id: int, atas: float, tinggi: float, lebar: float, geser: float, tanpa_jam_selesai: bool, catering: Catering}>}
     */
    public function forDate(string $date, bool $publik = false): array
    {
        $acara = [];

        foreach ($this->catering($date, $publik) as $catering) {
            $mulai = Jam::dari($catering->start_time);

            // Baris yang jamnya tidak terbaca dilewati, tidak menumbangkan halaman.
            if ($mulai === null) {
                continue;
            }

            $awal = $mulai->menitSejakTengahMalam();
            $selesai = Jam::dari($catering->end_time);

            // Tanpa jam selesai: durasi tampilan bawaan, angka yang sama dengan
            // reservasi. Dipotong di 24:00 supaya blok tidak keluar dari hari.
            $akhir = $selesai !== null
                ? $selesai->menitSejakTengahMalam()
                : $awal + (int) config('reservation.default_duration_minutes');

            $acara[] = [
                'catering' => $catering,
                'awal' => $awal,
                'akhir' => min(self::MENIT_SEHARI, max($akhir, $awal)),
                'kolom' => 0,
                'rentang' => 1,
                'tanpa_jam_selesai' => $selesai === null,
                'lebar' => 100.0,
                'geser' => 0.0,
            ];
        }

        TimelineLanes::bagi($acara);

        $hariIni = $date === today()->toDateString();
        $sekarang = now();

        return [
            'tanggal' => $date,
            'hari_ini' => $hariIni,
            'sekarang' => $hariIni
                ? ($sekarang->hour * 60 + $sekarang->minute) / self::MENIT_SEHARI * 100
                : null,
            'blok' => array_map(fn (array $a) => [
                'catering_id' => $a['catering']->getKey(),
                'atas' => $a['awal'] / self::MENIT_SEHARI * 100,
                'tinggi' => ($a['akhir'] - $a['awal']) / self::MENIT_SEHARI * 100,
                'lebar' => $a['lebar'],
                'geser' => $a['geser'],
                'tanpa_jam_selesai' => $a['tanpa_jam_selesai'],
                'catering' => $a['catering'],
            ], $acara),
        ];
    }

    /** @return Collection<int, Catering> */
    private function catering(string $date, bool $publik): Collection
    {
        return Catering::query()
            // Permukaan publik: HANYA Catering::KOLOM_PUBLIK, ditegakkan di query
            // supaya kontak pribadi klien tidak pernah dimuat. Batal tidak pernah
            // tampil ke umum — disaring di sini, bukan di Blade.
            ->when($publik, fn ($q) => $q
                ->select(Catering::KOLOM_PUBLIK)
                ->where(fn ($q) => $q
                    ->whereNull('status')
                    ->orWhere('status', '!=', ReservationStatus::Cancelled->value)))
            ->with(['pic:id,name', 'menus' => fn ($q) => $q->inMenuOrder()])
            ->whereDate('event_date', $date)
            ->orderBy('start_time')
            ->orderBy('id')
            ->get();
    }
}
