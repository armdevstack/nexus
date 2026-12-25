<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array ARCHIVED = ['posts', 'comments'];

    protected $table = 'tags';

    /**
     * @var list<string>
     */
    private static array $audited = ['comments'];

    /**
     * @var array<string, list<string>>
     */
    private array $translated = [
        'posts' => ['title_en', 'title_hy'],
        'tags' => ['name_en'],
    ];

    public function up(): void
    {
        foreach (self::ARCHIVED as $archived) {
            Schema::table($archived, function (Blueprint $table) {
                $table->timestamp('archived_at')->nullable();
            });
        }

        foreach ($this->translated as $name => $columns) {
            Schema::table($name, function (Blueprint $table) use ($columns) {
                foreach ($columns as $column) {
                    $table->string($column)->nullable();
                }
            });
        }

        foreach ([['users', 'nickname'], ['photos', 'caption']] as [$name, $column]) {
            Schema::table($name, fn (Blueprint $table) => $table->string($column)->nullable());
        }

        $addColor = function (Blueprint $table) {
            $table->string('color')->nullable();
        };

        Schema::table($this->table, $addColor);

        $this->addCounter('posts', column: 'views');

        foreach ($this->tablesFromConfig() as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->boolean('is_hidden')->default(false);
            });
        }

        foreach (self::$audited as $name) {
            Schema::table($name, function (Blueprint $table) {
                foreach ($this->auditSteps() as $step) {
                    $table->unsignedBigInteger($step . '_by')->nullable();
                }
            });
        }

        foreach (['users' => 'locale', 'posts' => ['seo_title', 'seo_description']] as $name => $columns) {
            if (is_string($columns)) {
                $columns = [$columns];
            }

            Schema::table($name, function (Blueprint $table) use ($columns) {
                foreach ($columns as $column) {
                    $table->string($column)->nullable();
                }
            });
        }

        $tagTable = 'tags';

        if ($this->usesLegacyNames()) {
            $tagTable = 'legacy_tags';
        }

        Schema::table($tagTable, function (Blueprint $table) {
            $table->string('legacy_code')->nullable();
        });
    }

    private function addCounter(string $table, string $column = 'count'): void
    {
        Schema::table($table, function (Blueprint $blueprint) use ($column) {
            $blueprint->unsignedInteger($column)->default(0);
        });
    }

    /**
     * @return list<string>
     */
    private function auditSteps(): array
    {
        return ['approved', 'rejected'];
    }

    private function usesLegacyNames(): bool
    {
        return (bool) config('blog.legacy_names');
    }

    /**
     * @return list<string>
     */
    private function tablesFromConfig(): array
    {
        return config('archive.tables', []);
    }
};
