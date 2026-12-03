<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Menu yang dipesan sebuah catering, bentuknya sama dengan menu_reservation
 * (aturan #15): porsi per item, catatan per item untuk dapur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catering_menu', function (Blueprint $table) {
            $table->foreignId('catering_id')->constrained()->cascadeOnDelete();
            $table->foreignId('menu_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('pax');
            $table->text('remark')->nullable();

            $table->primary(['catering_id', 'menu_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catering_menu');
    }
};
