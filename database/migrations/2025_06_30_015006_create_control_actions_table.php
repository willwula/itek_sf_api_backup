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
        Schema::create('control_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alert_id')->constrained('alerts');
            $table->foreignId('battery_pack_id')->constrained('battery_packs');
            $table->enum('action_type', ['valve_open', 'valve_close']);
            $table->enum('trigger_type', ['automatic', 'manual']);
            $table->enum('status', ['pending', 'executed', 'failed']);
            $table->text('command_sent')->nullable();
            $table->text('response_received')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('control_actions');
    }
};
