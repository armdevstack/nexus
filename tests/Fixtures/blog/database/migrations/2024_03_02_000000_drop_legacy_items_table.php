<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('legacy_items');
        Schema::rename('password_reset_tokens', 'password_resets');
        Schema::table('settings', function ($table) {
            $table->string('value')->nullable();
        });
    }
};
