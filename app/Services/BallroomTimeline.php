<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Http\Controllers\PublicCalendarController;
use App\Models\Area;
use App\Models\Reservation;
use App\Support\Jam;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Data siap gambar untuk kalender ballroom satu hari, 00:00–24:00.
 *
 * Geometri dihitung SEKALI di sini dan dipakai CMS maupun halaman publik —
 * pelajaran yang sama dengan paxLabel() dan App\Support\Jam: dua salinan
 * perhitungan akan berangsur berbeda, dan yang satu menggambar blok di tempat
 * yang tidak sama dengan yang lain. Blade tidak menghitung ulang apa pun.
 *
 * Satuan keluaran:
 * - `atas`, `tinggi`: persen dari tinggi sehari penuh (1440 menit).
 * - `kolom`: indeks kolom PALING KIRI yang ditutupi blok, mulai 0.
 * - `rentang_kolom`: jumlah kolom yang dibentangi.
 * - `lebar`, `geser`: persen dari lebar bentangan blok itu sendiri — hanya
 *   kurang dari 100 kalau ada blok lain yang tumpang tindih di bentangan yang
 *   sama (data lama; aturan jeda berlaku saat menyimpan, bukan saat membaca).
 */
class BallroomTimeline
{
    private const MENIT_SEHARI = 1440;

    /**
     * Tanggal dari URL (`?tanggal=2026-09-11`), atau hari ini kalau tidak terbaca.
     *
     * Tidak pernah melempar: parameter ini datang dari URL yang bisa diketik
     * sembarangan, dan halaman publik tidak boleh tumbang karenanya. Larik
     * (`?tanggal[]=x`) dan tanggal yang "melimpah" (`2026-13-45`, `2026-02-30`)
     * sama-sama jatuh ke hari ini — yang kedua bukan digeser diam-diam ke bulan
     * berikutnya seperti kebiasaan parser tanggal PHP.
     *
     * Di sini, bukan di halaman: CMS dan halaman publik membaca parameter yang
     * sama, dan dua salinan penjagaan akan berangsur berbeda.
     */
    public static function tanggal(mixed $masukan): string
    {
        $hariIni = today()->toDateString();

        if (! is_string($masukan) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $masukan) !== 1) {
            return $hariIni;
        }

        [$tahun, $bulan, $hari] = array_map('intval', explode('-', $masukan));

        return checkdate($bulan, $hari, $tahun) ? $masukan : $hariIni;
    }

    /** Tanggal lain, bergeser sejumlah hari — untuk tautan kemarin/besok. */
    public static function geser(string $tanggal, int $hari): string
    {
        return CarbonImmutable::parse($tanggal)->addDays($hari)->toDateString();
    }

    /**
     * @return array{tanggal: string, hari_ini: bool, sekarang: ?float, kolom: list<array{id: int, nama: string, jeda: int}>, blok: list<array<string, mixed>>}
     */
    public function forDate(string $date, bool $publik = false): array
    {
        $areas = $this->kolom();
        $bentang = $this->bentang($areas);

        $acara = [];

        foreach ($this->reservasi($areas, $date, $publik) as $reservasi) {
            $mulai = Jam::dari($reservasi->start_time);

            // Baris lama yang jamnya tidak terbaca dilewati, tidak menumbangkan
            // halaman — sikap yang sama dengan Jam::dari() sendiri.
            if ($mulai === null) {
                continue;
            }

            $awal = $mulai->menitSejakTengahMalam();
            $selesai = Jam::dari($reservasi->end_time);

            // Tanpa jam selesai: durasi bawaan, sama seperti ConflictChecker dan
            // CleaningBufferChecker.
            $akhir = $selesai !== null
                ? $selesai->menitSejakTengahMalam()
                : $awal + (int) config('reservation.default_duration_minutes');

            $akhir = min(self::MENIT_SEHARI, max($akhir, $awal));

            $area = $areas[$reservasi->area_id];
            $reservasi->setRelation('area', $area);

            [$kolom, $rentang] = $bentang[$area->id];

            $acara[] = [
                'reservasi' => $reservasi,
                'awal' => $awal,
                'akhir' => $akhir,
                'kolom' => $kolom,
                'rentang' => $rentang,
                'jeda' => (int) $area->cleaning_buffer_minutes,
                'lebar' => 100.0,
                'geser' => 0.0,
            ];
        }

        $this->bagiLebar($acara);

        $blok = [];

        foreach ($acara as $a) {
            $blok[] = $this->blok($a, $a['awal'], $a['akhir'], 'acara');

            // Reservasi batal tidak memakai tempat, jadi tidak ada yang perlu
            // dibersihkan — sejalan dengan CleaningBufferChecker.
            if ($a['jeda'] <= 0 || $a['reservasi']->status === ReservationStatus::Cancelled) {
                continue;
            }

            // Kedua sisi, bukan hanya sesudah: zona terlindung sebuah acara
            // adalah [mulai − jeda, selesai + jeda]. Tanpa pita di depan, booking
            // yang berakhir tepat saat acara lain mulai ditolak tanpa sebab yang
            // terlihat di layar.
            $sebelum = [max(0, $a['awal'] - $a['jeda']), $a['awal']];
            $sesudah = [$a['akhir'], min(self::MENIT_SEHARI, $a['akhir'] + $a['jeda'])];

            foreach ([$sebelum, $sesudah] as [$dari, $sampai]) {
                if ($sampai > $dari) {
                    $blok[] = $this->blok(
                        ['reservasi' => null, 'kolom' => $a['kolom'], 'rentang' => $a['rentang'], 'lebar' => 100.0, 'geser' => 0.0]
                            + ['reservation_id' => $a['reservasi']->getKey()],
                        $dari,
                        $sampai,
                        'bersih',
                    );
                }
            }
        }

        // Jam venue (APP_TIMEZONE), bukan jam komputer pembaca. Ini hanya titik
        // awal; Blade menggerakkannya dengan teknik TodayWidget.
        $hariIni = $date === today()->toDateString();
        $sekarang = now();

        return [
            'tanggal' => $date,
            'hari_ini' => $hariIni,
            'sekarang' => $hariIni
                ? ($sekarang->hour * 60 + $sekarang->minute) / self::MENIT_SEHARI * 100
                : null,
            'kolom' => $areas
                ->map(fn (Area $area) => [
                    'id' => $area->id,
                    'nama' => $area->name,
                    'jeda' => (int) $area->cleaning_buffer_minutes,
                ])
                ->values()
                ->all(),
            'blok' => $blok,
        ];
    }

    /**
     * Kolom = area yang punya aturan jeda, diurutkan id.
     *
     * Diambil dari DATA, bukan daftar nama ballroom — sehingga kalender ini
     * otomatis benar kalau kelak jeda dipasang di area lain, dan tidak berhenti
     * cocok tanpa bersuara kalau nama area berganti.
     *
     * @return Collection<int, Area> dikunci id
     */
    private function kolom(): Collection
    {
        return Area::query()
            ->whereNotNull('cleaning_buffer_minutes')
            ->orderBy('id')
            ->with(['overlaps' => fn ($q) => $q->select('areas.id')])
            ->get(['id', 'name', 'cleaning_buffer_minutes'])
            ->keyBy('id');
    }

    /**
     * Kolom paling kiri dan jumlah kolom yang dibentangi tiap area.
     *
     * area_overlaps disimpan DUA ARAH (aturan #12), jadi tabel itu sendiri
     * tidak mengatakan siapa meliputi siapa: BALLROOM 1 "beririsan" dengan GRAND
     * sama seperti GRAND dengan BALLROOM 1. Memakai occupiedAreaIds() apa adanya
     * akan membuat blok BALLROOM 1 ikut membentang tiga kolom.
     *
     * Aturannya: X membentang ke kolom Y bila keduanya beririsan DAN X punya
     * lebih banyak pasangan irisan daripada Y. Keseluruhan beririsan dengan
     * setiap bagiannya (GRAND: dua), sedangkan bagian hanya dengan
     * keseluruhannya (BALLROOM 1: satu). Kalau kelak ada bagian yang masuk dua
     * keseluruhan sekaligus, aturan ini perlu ditinjau ulang.
     *
     * @param  Collection<int, Area>  $areas
     * @return array<int, array{0: int, 1: int}>
     */
    private function bentang(Collection $areas): array
    {
        $indeks = $areas->keys()->flip()->all();
        $hasil = [];

        foreach ($areas as $area) {
            $tercakup = [$indeks[$area->id]];

            foreach ($area->overlaps as $lain) {
                if (! isset($indeks[$lain->id])) {
                    continue;
                }

                if ($area->overlaps->count() > $areas[$lain->id]->overlaps->count()) {
                    $tercakup[] = $indeks[$lain->id];
                }
            }

            $hasil[$area->id] = [min($tercakup), max($tercakup) - min($tercakup) + 1];
        }

        return $hasil;
    }

    /**
     * @param  Collection<int, Area>  $areas
     * @return Collection<int, Reservation>
     */
    private function reservasi(Collection $areas, string $date, bool $publik): Collection
    {
        return Reservation::query()
            // Permukaan publik: HANYA kolom yang boleh dilihat umum, ditegakkan
            // di query supaya phone dan email tidak pernah dimuat (aturan #10).
            // Daftarnya milik PublicCalendarController, bukan salinan di sini.
            ->when($publik, fn ($q) => $q
                ->select(PublicCalendarController::KOLOM_PUBLIK)
                // Reservasi batal tidak pernah tampil ke umum (aturan #9) —
                // disaring di query, bukan di Blade.
                ->where(fn ($q) => $q
                    ->whereNull('status')
                    ->orWhere('status', '!=', ReservationStatus::Cancelled->value)))
            ->with(['pic:id,name', 'eventType:id,name'])
            ->whereIn('area_id', $areas->keys()->all())
            ->whereDate('reservation_date', $date)
            ->orderBy('start_time')
            ->orderBy('id')
            ->get();
    }

    /**
     * Blok yang saling tumpang tindih — jamnya berimpit DAN bentangan kolomnya
     * beririsan — berbagi lebar, bersebelahan. Tanpa itu satu blok menutupi yang
     * lain, dan acara yang ada terlihat hilang dari layar: kegagalan yang jauh
     * lebih buruk daripada tampilan yang sesak.
     *
     * Dikelompokkan bersambung (A berimpit B, B berimpit C → satu kelompok),
     * urutan di dalam kelompok mengikuti jam mulai.
     *
     * @param  list<array<string, mixed>>  $acara
     */
    private function bagiLebar(array &$acara): void
    {
        $sudah = [];

        foreach (array_keys($acara) as $i) {
            if (isset($sudah[$i])) {
                continue;
            }

            $sudah[$i] = true;
            $antrean = [$i];
            $anggota = [];

            while ($antrean !== []) {
                $k = array_pop($antrean);
                $anggota[] = $k;

                foreach (array_keys($acara) as $j) {
                    if (! isset($sudah[$j]) && $this->berimpit($acara[$k], $acara[$j])) {
                        $sudah[$j] = true;
                        $antrean[] = $j;
                    }
                }
            }

            // Indeks larik sudah mengikuti urutan jam mulai dari query.
            sort($anggota);
            $lebar = 100 / count($anggota);

            foreach ($anggota as $urutan => $k) {
                $acara[$k]['lebar'] = $lebar;
                $acara[$k]['geser'] = $urutan * $lebar;
            }
        }
    }

    private function berimpit(array $a, array $b): bool
    {
        $jamBerimpit = $a['awal'] < $b['akhir'] && $b['awal'] < $a['akhir'];
        $kolomBeririsan = $a['kolom'] <= $b['kolom'] + $b['rentang'] - 1
            && $b['kolom'] <= $a['kolom'] + $a['rentang'] - 1;

        return $jamBerimpit && $kolomBeririsan;
    }

    /**
     * @param  array<string, mixed>  $sumber
     * @return array<string, mixed>
     */
    private function blok(array $sumber, int $dari, int $sampai, string $jenis): array
    {
        return [
            'reservation_id' => $sumber['reservation_id'] ?? $sumber['reservasi']?->getKey(),
            'kolom' => $sumber['kolom'],
            'rentang_kolom' => $sumber['rentang'],
            'atas' => $dari / self::MENIT_SEHARI * 100,
            'tinggi' => ($sampai - $dari) / self::MENIT_SEHARI * 100,
            'lebar' => $sumber['lebar'],
            'geser' => $sumber['geser'],
            'jenis' => $jenis,
            'reservasi' => $sumber['reservasi'],
        ];
    }
}
