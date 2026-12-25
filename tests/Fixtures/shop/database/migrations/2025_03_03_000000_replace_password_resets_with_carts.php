<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('password_reset_tokens');

        Schema::create('carts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->timestamps();
        });

        Schema::table('carts', function (Blueprint $table) {
            $table->rename('shopping_carts');
        });

        Schema::dropColumns('sessions', ['ip_address', 'user_agent']);
    }
};
