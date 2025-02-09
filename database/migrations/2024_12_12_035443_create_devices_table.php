<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
  /**
   * Run the migrations.
   */
  public function up(): void {
    Schema::create('devices', function (Blueprint $table) {
      $table->id();
      $table->foreignId('group_id')->constrained();
      $table->string('model');
      $table->string('serial_no');
      $table->string('lat');
      $table->string('lon');
      $table->boolean('is_online')->default(false);
      $table->dateTime('last_sync')->nullable();
      $table->dateTime('last_activity')->nullable();
      $table->string('logo_url')->nullable();
      $table->boolean('manual_time_entry')->default(false);
      $table->boolean('check_in')->default(false);
      $table->boolean('check_out')->default(false);
      $table->boolean('break_in')->default(false);
      $table->boolean('break_out')->default(false);
      $table->boolean('overtime_in')->default(false);
      $table->boolean('overtime_out')->default(false);
      $table->string('push_status')->default('off');
      $table->string('pull_status')->default('off');
      $table->json('metadata')->nullable();
      $table->softDeletes();
      $table->timestamps();
    });
  }

  /**
   * Reverse the migrations.
   */
  public function down(): void
  {
    Schema::dropIfExists('devices');
  }
};
