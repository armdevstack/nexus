<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', fn (Blueprint $table) => $table->string('subtitle')->nullable()->after('title'));

        Schema::table('posts', function (Blueprint $table) {
            $table->renameColumn('body', 'content');
            $table->foreignId('category_id')->nullable()->constrained('post_categories');
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->text('content')->nullable()->change();
            $table->dropColumn(['status']);
        });
    }
};
