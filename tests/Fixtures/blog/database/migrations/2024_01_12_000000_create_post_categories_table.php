<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreatePostCategoriesTable extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('post_categories')) {
            Schema::create('post_categories', fn (Blueprint $table) => $table->id());
        }

        Schema::table('post_categories', function ($table) {
            $table->string('name');
        });

        Schema::create('legacy_items', function (Blueprint $table) {
            $table->increments('id');
            $table->string('title');
        });
    }
}
