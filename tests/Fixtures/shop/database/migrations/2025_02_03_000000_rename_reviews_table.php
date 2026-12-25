<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('reviews', 'product_reviews');

        Schema::table('product_reviews', function (Blueprint $table) {
            $table->boolean('is_verified')->default(false);
        });
    }
};
