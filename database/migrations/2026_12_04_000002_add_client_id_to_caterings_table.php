<?php

use App\Support\ReservationInput;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Menghubungkan catering yang sudah tercatat ke master klien.
 *
 * Langkah pertama dari dua: kolom client_id ditambahkan BOLEH KOSONG, lalu setiap
 * nama klien teks dijadikan baris klien. Migrasi berikutnya baru mewajibkannya
 * dan membuang client_name — dipisah supaya bila pengisian gagal di server hidup,
 * kolom lama belum hilang.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('caterings', function (Blueprint $table) {
            $table->foreignId('client_id')->nullable()->after('catering_number')
                ->constrained('clients')->restrictOnDelete();
        });

        $this->hubungkan(
            DB::table('caterings')
                ->select('id', 'client_name', 'contact_person', 'phone', 'email')
                ->orderBy('id')
                ->get()
        );
    }

    /**
     * Nama yang sama — abaikan spasi di tepi dan huruf besar — jadi satu klien.
     * Kontak klien diambil dari baris pertama yang punya isi; kontak per pesanan
     * tetap di pesanannya.
     *
     * Publik supaya bisa diuji tanpa menjalankan up() (aturan #21).
     *
     * @param  iterable<object{id: int, client_name: ?string, contact_person: ?string, phone: ?string, email: ?string}>  $baris
     */
    public function hubungkan(iterable $baris): void
    {
        foreach ($baris as $b) {
            $nama = ReservationInput::teks($b->client_name) ?? 'Tanpa nama';

            $klien = DB::table('clients')->where('name', $nama)->first();

            if ($klien === null) {
                $id = DB::table('clients')->insertGetId([
                    'name' => $nama,
                    'contact_person' => $b->contact_person,
                    'phone' => $b->phone,
                    'email' => $b->email,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                $id = $klien->id;

                // Lengkapi kontak yang masih kosong, jangan timpa yang sudah ada.
                $isi = array_filter([
                    'contact_person' => $klien->contact_person === null ? $b->contact_person : null,
                    'phone' => $klien->phone === null ? $b->phone : null,
                    'email' => $klien->email === null ? $b->email : null,
                ], fn ($v) => $v !== null);

                if ($isi !== []) {
                    DB::table('clients')->where('id', $id)->update($isi);
                }
            }

            DB::table('caterings')->where('id', $b->id)->update(['client_id' => $id]);
        }
    }

    public function down(): void
    {
        Schema::table('caterings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('client_id');
        });
    }
};
