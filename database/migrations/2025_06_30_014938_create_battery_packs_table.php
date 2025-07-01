<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('battery_packs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('storage_unit_id')->constrained('storage_units');
            $table->integer('pack_number'); // 1-22
            $table->integer('temperature_register'); // Modbus 暫存器地址
            $table->integer('valve_coil'); // 電磁閥線圈地址
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            
            $table->unique(['storage_unit_id', 'pack_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('battery_packs');
    }
};
