<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
  /**
   * Run the migrations.
   */
  public function up(): void
  {
    $tables = ['devices', 'users', 'groups', 'settings'];

    foreach($tables as $table) {
      if(!Schema::hasColumn($table, 'created_by')) {
        Schema::table($table, function (Blueprint $table) {
          $table->foreignId('created_by')->nullable()->constrained('users');
        });
      }

      if(!Schema::hasColumn($table, 'updated_by')) {
        Schema::table($table, function (Blueprint $table) {
          $table->foreignId('updated_by')->nullable()->constrained('users');
        });
      }
    }
  }

  /**
   * Reverse the migrations.
   */
  public function down(): void
  {
    Schema::table('tables', function (Blueprint $table) {
      //
    });
  }
};
