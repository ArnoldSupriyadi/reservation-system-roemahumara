<?php

namespace App\Exceptions;

use Exception;

/**
 * Aturan isi catering yang ditegakkan CateringWriter.
 *
 * Form Filament memeriksa hal yang sama lebih dulu dengan pesan yang menunjuk
 * kolom. Exception ini untuk jalur di luar form (seeder, tinker), dan membawa
 * nama kolomnya supaya halaman bisa memetakan sisa kasus ke kolom yang benar.
 */
class InvalidCateringException extends Exception
{
    private function __construct(string $message, public readonly string $kolom)
    {
        parent::__construct($message);
    }

    public static function missingField(string $kolom, string $label): self
    {
        return new self("{$label} wajib diisi.", $kolom);
    }

    public static function endNotAfterStart(string $mulai, string $selesai): self
    {
        return new self(
            "Jam selesai {$selesai} harus lebih lambat daripada jam mulai {$mulai}.",
            'end_time',
        );
    }

    public static function invalidPaxRange(int $bawah, int $atas): self
    {
        return new self(
            "Pax maksimal ({$atas}) harus lebih besar daripada pax ({$bawah}). "
            .'Kosongkan kalau jumlahnya sudah pasti.',
            'pax_max',
        );
    }
}
