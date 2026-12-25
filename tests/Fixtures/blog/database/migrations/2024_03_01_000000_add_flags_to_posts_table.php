<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['is_featured', 'is_pinned'] as $flag) {
            Schema::table('posts', function (Blueprint $table) use ($flag) {
                $table->boolean($flag)->default(false);
            });
        }

        Schema::table('posts', function (Blueprint $table) {
            $table->money('price');
        });
    }
};
