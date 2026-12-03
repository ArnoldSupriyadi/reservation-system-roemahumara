<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Master klien catering. Nama unik — collation utf8mb4_unicode_ci membuat
 * "Pertamina" dan "PERTAMINA" dianggap sama, jadi satu klien tidak bisa tercatat
 * dua kali dengan ejaan huruf berbeda.
 *
 * Kontak di sini adalah kontak BAWAAN: form catering menyalinnya ke pesanan saat
 * klien dipilih, dan pesanan boleh punya kontak sendiri (keputusan Arnold
 * 2026-12-04, pilihan a).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->string('contact_person', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->text('address')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clients');
    }
};
