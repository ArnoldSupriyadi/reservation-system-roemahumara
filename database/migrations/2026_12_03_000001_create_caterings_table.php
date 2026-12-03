<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Pesanan catering: acara di LUAR venue, dicatat terpisah dari reservasi.
 *
 * Tabel sendiri, bukan baris reservasi berarea khusus — aturan yang lahir dari
 * ruangan (area wajib, bentrok area, jeda ballroom, jam operasional) tidak
 * berlaku di sini, dan menempelkan pengecualian di tiap aturan itu rawan bocor.
 * Lihat claude/2026-12-03-catering-ucr-design.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('caterings', function (Blueprint $table) {
            $table->id();
            $table->string('catering_number', 20)->unique();

            $table->date('event_date');
            $table->time('start_time');
            $table->time('end_time')->nullable();

            $table->string('client_name', 150);
            $table->string('contact_person', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->text('location');

            $table->unsignedInteger('pax');
            $table->unsignedInteger('pax_max')->nullable();

            $table->foreignId('pic_id')->constrained('users')->restrictOnDelete();

            // VARCHAR, bukan ENUM MySQL (aturan #19 dan #21); dijaga enum
            // App\Enums\ReservationStatus di PHP.
            $table->string('status', 20)->nullable();
            $table->text('remark')->nullable();

            $table->unsignedInteger('version')->default(1);
            $table->char('idempotency_key', 36)->nullable()->unique();

            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();

            $table->softDeletes();
            $table->timestamps();

            $table->index('event_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('caterings');
    }
};
