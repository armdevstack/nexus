<?php

use App\Models\Category;
use App\Support\AuditColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Category::class)->constrained();
            $this->addAuditColumns($table);
            AuditColumns::addTo($table);
        });

        Schema::whenTableDoesntHaveColumn('orders', 'note', function (Blueprint $table) {
            $table->text('note')->nullable();
        });

        Schema::table('settings', function (Blueprint $table) {
            $table->rename('preferences');
        });

        Schema::table('galleries', function (Blueprint $table) {
            $table->renameColumn('id', 'gallery_id');
        });

        Schema::rename('missing_table', 'found_table');
    }

    private function addAuditColumns(Blueprint $blueprint): void
    {
        $blueprint->foreignId('created_by')->nullable()->constrained('users');
        $this->addAuditColumns($blueprint);
    }
};
