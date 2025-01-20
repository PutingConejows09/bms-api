<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
  /**
   * Run the migrations.
   */
  public function up(): void {
    Schema::create('users', function (Blueprint $table) {
      $table->id();
      $table->foreignId('group_id');
      $table->string('role');
      $table->string('first_name');
      $table->string('last_name');
      $table->string('middle_name')->nullable();
      $table->string('email')->unique();
      $table->string('phone_number')->unique();
      $table->date('birth_date');
      $table->string('gender');
      $table->string('emergency_contact_name');
      $table->string('emergency_contact_no');
      $table->string('address1');
      $table->string('address2')->nullable();
      $table->string('barangay');
      $table->string('municipality');
      $table->string('zip_code');
      $table->string('province');
      $table->string('password');
      $table->boolean('is_synced')->default(false);
      $table->string('status')->default('active');
      $table->string('created_by')->nullable();
      $table->string('updated_by')->nullable();
      $table->rememberToken();
      $table->timestamps();
    });

    Schema::create('password_reset_tokens', function (Blueprint $table) {
      $table->string('email')->primary();
      $table->string('token');
      $table->timestamp('created_at')->nullable();
    });

    Schema::create('sessions', function (Blueprint $table) {
      $table->string('id')->primary();
      $table->foreignId('user_id')->nullable()->index();
      $table->string('ip_address', 45)->nullable();
      $table->text('user_agent')->nullable();
      $table->longText('payload');
      $table->integer('last_activity')->index();
    });
  }

  /**
   * Reverse the migrations.
   */
  public function down(): void
  {
    Schema::dropIfExists('groups');
    Schema::dropIfExists('users');
    Schema::dropIfExists('password_reset_tokens');
    Schema::dropIfExists('sessions');
  }
};
