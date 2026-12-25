<?php

use App\Models\Post;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained(indexName: 'subscriptions_owner_fk');
            $table->foreignId('author_id')->constrained(table: 'users', indexName: 'subscriptions_author_fk');
            $table->foreignIdFor(column: 'article_id', model: Post::class)->constrained();
            $table->string(length: 20, column: 'plan');
            $table->string('referrer_email')->nullable();
            $table->foreign('referrer_email', 'subscriptions_referrer_fk')->references('email')->on('users');
        });

        Schema::table('comments', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });

        Schema::table('post_tag', function (Blueprint $table) {
            $table->dropForeign('post_tag_tag_id_foreign');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropForeign('subscriptions_owner_fk');
            $table->dropForeign('subscriptions_unknown_fk');
        });

        Schema::rename('albums', 'galleries');
    }
};
