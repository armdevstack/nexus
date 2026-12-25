<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array ARCHIVED = ['orders', 'products'];

    public function up(): void
    {
        foreach (self::ARCHIVED as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->timestamp('archived_at')->nullable();
            });
        }

        $this->addCounter('product_reviews', 'helpful_votes');

        Schema::whenTableDoesntHaveColumn('users', 'locale', function (Blueprint $table) {
            $table->string('locale', 5)->default('en');
        });
    }

    private function addCounter(string $table, string $column): void
    {
        Schema::table($table, function (Blueprint $blueprint) use ($column) {
            $blueprint->unsignedInteger($column)->default(0);
        });
    }
};
