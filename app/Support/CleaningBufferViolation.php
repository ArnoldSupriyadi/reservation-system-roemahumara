<?php

namespace App\Support;

use App\Models\Reservation;
use Illuminate\Support\HtmlString;

/**
 * Satu booking yang menghalangi karena jaraknya kurang dari jeda wajib.
 *
 * Membawa jam yang boleh dipakai, bukan hanya fakta bahwa ada penghalang:
 * pesan "ditolak" tanpa menyebut jam berapa yang boleh membuat staf mencoba
 * satu per satu sampai kebetulan diterima.
 *
 * Tepat satu dari earliestStart dan latestEnd terisi. Penghalang yang berakhir
 * SEBELUM booking baru menentukan jam mulai paling awal; penghalang yang mulai
 * SESUDAHNYA menentukan jam selesai paling lambat. Penghalang yang tumpang
 * tindih diperlakukan sebagai yang kedua.
 */
final readonly class CleaningBufferViolation
{
    public function __construct(
        public Reservation $blocker,
        public int $bufferMinutes,
        public ?Jam $earliestStart = null,
        public ?Jam $latestEnd = null,
    ) {}

    /**
     * Kalimat untuk ReservationWriter (seeder, tinker) — teks biasa.
     */
    public function teks(): string
    {
        $p = $this->bagian();

        return sprintf(
            '%s dipakai %s (%s, %s). Jeda bersih-bersih %d menit — %s %s.',
            $p['area'],
            $p['dipakai'],
            $p['nomor'],
            $p['tamu'],
            $p['jeda'],
            $p['batas_label'],
            $p['batas_jam'],
        );
    }

    /**
     * Kalimat untuk form — HTML, dengan area, jam terpakai, dan jam yang boleh
     * ditebalkan: tiga hal yang dibutuhkan staf untuk memilih jam baru. Nama tamu
     * tetap biasa, sebagai rujukan.
     *
     * Nomor reservasi TIDAK ditampilkan di sini (permintaan pemilik sistem,
     * 2026-09-14): nama tamu dan jamnya sudah cukup menunjuk acaranya. teks()
     * untuk writer tetap memuatnya — di seeder dan tinker, nomor itulah yang
     * paling cepat ditelusuri.
     *
     * SETIAP nilai di-escape sebelum dibungkus tag. Pesan ini dirender apa
     * adanya (allowHtmlValidationMessages di kolom Jam mulai), dan nama tamu
     * adalah isian pengguna — tanpa e(), nama berisi tag menyisipkan markup ke
     * halaman staf.
     */
    public function html(): HtmlString
    {
        $p = $this->bagian();

        // Label ringkas untuk staf: "mulai jam" / "selesai jam", bukan "paling
        // awal mulai" / "paling lambat selesai" (permintaan pemilik sistem,
        // 2026-09-14). teks() untuk writer tetap memakai label panjang.
        $label = $this->earliestStart !== null ? 'mulai jam' : 'selesai jam';

        return new HtmlString(sprintf(
            '<strong>%s</strong> dipakai <strong>%s</strong> · %s<br>Jeda bersih-bersih %d menit — %s <strong>%s</strong>',
            e($p['area']),
            e($p['dipakai']),
            e($p['tamu']),
            $p['jeda'],
            $label,
            e($p['batas_jam']),
        ));
    }

    /**
     * Potongan data kalimat, dirakit SEKALI untuk teks() dan html() — dua salinan
     * kalimat yang sama berangsur berbeda, dan pesan di form tidak lagi sama
     * dengan pesan di writer.
     *
     * @return array{area: string, dipakai: string, nomor: string, tamu: string, jeda: int, batas_label: string, batas_jam: string}
     */
    private function bagian(): array
    {
        $b = $this->blocker;

        return [
            'area' => $b->area?->name ?? 'Area',
            // Satu ekspresi, supaya rentang jam tetap satu teks utuh (aturan #18).
            'dipakai' => $b->end_time !== null
                ? $b->start_time.'–'.$b->end_time
                : $b->start_time.' (tanpa jam selesai)',
            'nomor' => (string) $b->reservation_number,
            'tamu' => (string) $b->guest_name,
            'jeda' => $this->bufferMinutes,
            'batas_label' => $this->earliestStart !== null ? 'paling awal mulai' : 'paling lambat selesai',
            'batas_jam' => (string) ($this->earliestStart ?? $this->latestEnd),
        ];
    }
}
