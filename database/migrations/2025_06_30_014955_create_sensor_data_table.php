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
        Schema::create('sensor_data', function (Blueprint $table) {
            $table->id();
            $table->foreignId('battery_pack_id')->constrained('battery_packs');
            $table->decimal('temperature', 5, 2); // 最高 999.99°C
            $table->enum('quality', ['good', 'bad', 'uncertain']);
            $table->timestamp('measured_at');
            $table->timestamps();
            
            $table->index(['battery_pack_id', 'measured_at']);
            $table->index('measured_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sensor_data');
    }
};
