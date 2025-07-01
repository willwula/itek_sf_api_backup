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
        Schema::create('storage_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('container_id')->constrained('containers');
            $table->string('unit_id');
            $table->string('plc_id');
            $table->string('plc_host');
            $table->integer('plc_port')->default(502);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            
            $table->unique(['container_id', 'unit_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('storage_units');
    }
};
