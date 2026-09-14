<?php

namespace App\Support;

use App\Models\Reservation;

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
}
