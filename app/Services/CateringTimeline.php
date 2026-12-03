<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Models\Catering;
use App\Support\Jam;
use App\Support\MonthGrid;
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

        foreach ($this->catering($date, $date, $publik) as $catering) {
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

    /**
     * Catering sebulan untuk tampilan bulanan, dikelompokkan per tanggal dan
     * terurut jam. Query yang sama dengan tampilan harian, jadi batas kolom
     * publik dan saringan batal berlaku tanpa salinan.
     *
     * $bulan dinormalkan di sini: nilai asing jatuh ke bulan berjalan.
     *
     * @return array{bulan: string, label: string, sebelum: string, sesudah: string, sel: array<int, array{day: ?int, iso: ?string}>, perTanggal: array<string, list<Catering>>, total: int}
     */
    public function forMonth(?string $bulan, bool $publik = false): array
    {
        $bulan = MonthGrid::normalize($bulan);
        $dari = $bulan.'-01';
        $sampai = date('Y-m-t', strtotime($dari));

        $catering = $this->catering($dari, $sampai, $publik);

        return [
            'bulan' => $bulan,
            'label' => MonthGrid::label($bulan),
            'sebelum' => MonthGrid::shift($bulan, -1),
            'sesudah' => MonthGrid::shift($bulan, 1),
            'sel' => MonthGrid::cells($bulan),
            'perTanggal' => $catering
                ->groupBy(fn (Catering $c) => $c->event_date->toDateString())
                ->map(fn (Collection $hari) => $hari->values()->all())
                ->all(),
            'total' => $catering->count(),
        ];
    }

    /** @return Collection<int, Catering> */
    private function catering(string $dari, string $sampai, bool $publik): Collection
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
            // client hanya id dan nama: tabel clients juga menyimpan kontak pribadi.
            ->with(['client:id,name', 'pic:id,name', 'menus' => fn ($q) => $q->inMenuOrder()])
            ->whereDate('event_date', '>=', $dari)
            ->whereDate('event_date', '<=', $sampai)
            ->orderBy('event_date')
            ->orderBy('start_time')
            ->orderBy('id')
            ->get();
    }
}
