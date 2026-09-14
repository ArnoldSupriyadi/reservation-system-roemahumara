<?php

namespace App\Filament\Resources\Reservations\Concerns;

use App\Services\CleaningBufferChecker;
use App\Support\CleaningBufferViolation;
use App\Services\ReservationWriter;
use Illuminate\Validation\ValidationException;

/**
 * Jeda bersih-bersih di lapisan form, dipakai bersama Create dan Edit.
 *
 * Disatukan di sini karena aturannya harus berperilaku sama persis di kedua
 * halaman — alasan yang sama dengan ChecksAreaConflicts. Salinan per halaman
 * berangsur berbeda, dan menghasilkan larangan yang berlaku saat membuat tapi
 * diam saat mengubah.
 *
 * Lapis ini untuk PESANNYA, bukan untuk keamanannya: penjagaan sebenarnya ada
 * di ReservationWriter, yang juga berlaku untuk seeder, tinker, dan impor. Yang
 * ditambahkan di sini adalah error yang menempel pada kolom Jam mulai, sehingga
 * staf melihat penyebabnya di tempat yang harus ia betulkan.
 *
 * Kalimat pesannya dari CleaningBufferViolation::html(), bukan dirakit ulang di
 * sini — writer memakai teks() dari potongan data yang sama, sehingga kedua
 * kalimat tidak berangsur berbeda.
 */
trait ChecksCleaningBuffer
{
    /**
     * Dipanggil SEBELUM requireRemarkWhenAreaConflicts(). Aturan keras lebih
     * dulu: tumpang tindih di ballroom melanggar keduanya, dan kalau pesan
     * "tulis alasannya di Remark" yang muncul duluan, staf menulis alasan lalu
     * tetap ditolak.
     */
    protected function requireCleaningBuffer(array $data, ?int $ignoreId = null): void
    {
        // Kembaran persis juga terbaca melanggar jeda karena jamnya sama.
        // Menyingkir supaya pesan duplikat dari ReservationWriter yang muncul,
        // di kolom Nama tamu — sama seperti ChecksAreaConflicts.
        if (app(ReservationWriter::class)->findDuplicate($data, $ignoreId) !== null) {
            return;
        }

        $pelanggaran = app(CleaningBufferChecker::class)->check(
            $data['area_id'] ?? null,
            (string) ($data['reservation_date'] ?? ''),
            (string) ($data['start_time'] ?? ''),
            $data['end_time'] ?? null,
            $ignoreId,
        );

        if ($pelanggaran->isEmpty()) {
            return;
        }

        // Satu pesan per acara penghalang — Filament merendernya sebagai daftar
        // (showAllValidationMessages di kolom Jam mulai), bukan satu paragraf
        // panjang. HTML-nya dari CleaningBufferViolation::html(), yang sudah
        // meng-escape setiap nilai.
        throw ValidationException::withMessages([
            'data.start_time' => $pelanggaran
                ->map(fn (CleaningBufferViolation $v): string => $v->html()->toHtml())
                ->all(),
        ]);
    }
}
