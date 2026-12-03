<?php

namespace App\Support;

/**
 * Blok kalender harian yang saling tumpang tindih — jamnya berimpit DAN
 * bentangan kolomnya beririsan — berbagi lebar, bersebelahan. Tanpa itu satu
 * blok menutupi yang lain, dan acara yang ada terlihat hilang dari layar:
 * kegagalan yang jauh lebih buruk daripada tampilan yang sesak.
 *
 * Dipakai bersama BallroomTimeline dan CateringTimeline. Satu algoritma, bukan
 * dua salinan yang berangsur menggambar blok di tempat berbeda.
 *
 * Dikelompokkan bersambung (A berimpit B, B berimpit C → satu kelompok),
 * urutan di dalam kelompok mengikuti urutan larik — pemanggil menyerahkannya
 * sudah terurut menurut jam mulai.
 */
class TimelineLanes
{
    /**
     * @param  list<array<string, mixed>>  $acara  tiap item punya `awal`, `akhir` (menit), `kolom`, `rentang`; diisi `lebar`, `geser` (persen)
     */
    public static function bagi(array &$acara): void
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
                    if (! isset($sudah[$j]) && self::berimpit($acara[$k], $acara[$j])) {
                        $sudah[$j] = true;
                        $antrean[] = $j;
                    }
                }
            }

            sort($anggota);
            $lebar = 100 / count($anggota);

            foreach ($anggota as $urutan => $k) {
                $acara[$k]['lebar'] = $lebar;
                $acara[$k]['geser'] = $urutan * $lebar;
            }
        }
    }

    private static function berimpit(array $a, array $b): bool
    {
        $jamBerimpit = $a['awal'] < $b['akhir'] && $b['awal'] < $a['akhir'];
        $kolomBeririsan = $a['kolom'] <= $b['kolom'] + $b['rentang'] - 1
            && $b['kolom'] <= $a['kolom'] + $a['rentang'] - 1;

        return $jamBerimpit && $kolomBeririsan;
    }
}
