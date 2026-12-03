<?php

namespace App\Support;

/**
 * Bersihkan data form catering sebelum disimpan.
 *
 * Kolom yang sama dengan reservasi (phone, email, status, remark, dan pemecahan
 * "10.00-12.00" di start_time) dirapikan ReservationInput — satu aturan, bukan
 * dua salinan. Di sini hanya kolom milik catering sendiri.
 */
class CateringInput
{
    public static function normalize(array $data): array
    {
        $data = ReservationInput::normalize($data);

        foreach (['client_name', 'contact_person', 'location'] as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = ReservationInput::teks($data[$key]);
            }
        }

        return $data;
    }
}
