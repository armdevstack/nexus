<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->renameColumn('name', 'title');
            $table->string('subtitle')->nullable()->after('title');
            $table->dropColumn('stock');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->text('description')->change();
        });
    }
};
