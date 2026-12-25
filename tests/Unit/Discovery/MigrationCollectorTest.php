<?php

declare(strict_types=1);

use Nexus\Analysis\AnalysisContext;
use Nexus\Diagnostics\Diagnostics;
use Nexus\Graph\EdgeKind;
use Nexus\Graph\Graph;
use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;

/**
 * Replays one migration whose class holds the given members, `up()` among them.
 */
function replayedMigration(string $members): AnalysisContext
{
    $root = temporaryProject(['database/migrations/2024_01_01_000000_change_the_schema.php' => <<<PHP
        <?php

        use Illuminate\\Database\\Migrations\\Migration;
        use Illuminate\\Database\\Schema\\Blueprint;
        use Illuminate\\Support\\Facades\\Schema;

        return new class extends Migration
        {
        {$members}
        };
        PHP]);

    try {
        $context = analysisContext(services()->projectLoader()->load($root));
        migrationCollector()->collect($context);

        return $context;
    } finally {
        removeDirectory($root);
    }
}

/**
 * Replays one migration whose class holds the given members, `up()` among them.
 *
 * @return array{array<string, array<string, string>>, list<string>} the columns of each table
 *                                                                   with their types, and the
 *                                                                   diagnostics
 */
function replayMigration(string $members): array
{
    $context = replayedMigration($members);
    $tables = [];

    foreach ($context->graph->nodes(NodeKind::Table) as $table) {
        $tables[$table->label] = columnsOf($context->graph, $table->label);
    }

    return [$tables, describeDiagnostics($context->diagnostics->all())];
}

it('replays created, renamed, changed and dropped columns into the final schema', function (): void {
    expect(columnsOf(collectInto('blog', migrationCollector())->graph, 'posts'))->toEqual([
        'id' => 'bigIncrements',
        'user_id' => 'foreignId',
        'title' => 'string',
        'subtitle' => 'string?',
        'content' => 'text?',
        'created_at' => 'timestamp?',
        'updated_at' => 'timestamp?',
        'deleted_at' => 'timestamp?',
        'category_id' => 'foreignId?',
        'is_featured' => 'boolean',
        'is_pinned' => 'boolean',
        'archived_at' => 'timestamp?',
        'title_en' => 'string?',
        'title_hy' => 'string?',
        'views' => 'unsignedInteger',
        'seo_title' => 'string?',
        'seo_description' => 'string?',
    ]);
});

/**
 * @return list<string> each dropped column as `table.column`, with the name a rename gave it,
 *                      and the line that dropped or renamed it
 */
function droppedColumnsOf(Graph $graph): array
{
    return array_map(
        static fn(Node $column): string => $column->label
            . ($column->attributes['renamed_to'] === null ? '' : " renamed to {$column->attributes['renamed_to']}")
            . " at {$column->location}",
        $graph->nodes(NodeKind::DroppedColumn),
    );
}

it('records the columns migrations drop or rename, with the line that does it', function (): void {
    $graph = collectInto('blog', migrationCollector())->graph;

    expect(droppedColumnsOf($graph))->toBe([
        'galleries.id renamed to gallery_id at database/migrations/2024_05_02_000000_reshape_tables.php:29',
        'posts.body renamed to content at database/migrations/2024_02_01_000000_change_posts_table.php:14',
        'posts.status at database/migrations/2024_02_01_000000_change_posts_table.php:20',
    ])->and(array_map(static fn($edge): string => (string) $edge->target, $graph->edgesFrom(NodeId::table('posts'), EdgeKind::HadColumn)))
        ->toBe(['dropped_column:posts.body', 'dropped_column:posts.status']);
});

it('keeps a column dropped only while no later migration adds it back', function (string $up, array $dropped): void {
    $graph = replayedMigration("public function up(): void\n{\n    Schema::create('posts', function (Blueprint \$table) {\n        \$table->id();\n        \$table->string('title');\n        \$table->string('status');\n        \$table->timestamps();\n    });\n{$up}\n}")->graph;

    expect(array_map(static fn(string $column): string => explode(' at ', $column)[0], droppedColumnsOf($graph)))->toBe($dropped);
})->with([
    'dropped, then added back' => ["    Schema::table('posts', fn (Blueprint \$table) => \$table->dropColumn('status'));\n    Schema::table('posts', fn (Blueprint \$table) => \$table->string('status')->nullable());", []],
    'renamed, then renamed back' => ["    Schema::table('posts', fn (Blueprint \$table) => \$table->renameColumn('title', 'name'));\n    Schema::table('posts', fn (Blueprint \$table) => \$table->renameColumn('name', 'title'));", ['posts.name renamed to title']],
    'renamed twice' => ["    Schema::table('posts', fn (Blueprint \$table) => \$table->renameColumn('title', 'name'));\n    Schema::table('posts', fn (Blueprint \$table) => \$table->renameColumn('name', 'heading'));", ['posts.name renamed to heading', 'posts.title renamed to name']],
    'dropped by a shortcut' => ["    Schema::table('posts', fn (Blueprint \$table) => \$table->dropTimestamps());", ['posts.created_at', 'posts.updated_at']],
    'dropped by Schema::dropColumns()' => ["    Schema::dropColumns('posts', ['status', 'title']);", ['posts.status', 'posts.title']],
    'dropped, though the table never had it' => ["    Schema::table('posts', fn (Blueprint \$table) => \$table->dropColumn('summary'));", ['posts.summary']],
    'dropped from a table renamed later' => ["    Schema::table('posts', fn (Blueprint \$table) => \$table->dropColumn('status'));\n    Schema::rename('posts', 'articles');", ['articles.status']],
    'dropped from a table dropped and created again' => ["    Schema::table('posts', fn (Blueprint \$table) => \$table->dropColumn('status'));\n    Schema::drop('posts');\n    Schema::create('posts', fn (Blueprint \$table) => \$table->id());", []],
]);

it('expands timestamps, remember tokens and morphs into their columns', function (): void {
    $graph = collectInto('blog', migrationCollector())->graph;

    expect(columnsOf($graph, 'users'))->toEqual([
        'id' => 'bigIncrements',
        'name' => 'string',
        'email' => 'string',
        'email_verified_at' => 'timestamp?',
        'password' => 'string',
        'remember_token' => 'string?',
        'created_at' => 'timestamp?',
        'updated_at' => 'timestamp?',
        'nickname' => 'string?',
        'locale' => 'string?',
    ])->and(columnsOf($graph, 'comments'))->toEqual([
        'id' => 'bigIncrements',
        'commentable_type' => 'string',
        'commentable_id' => 'unsignedBigInteger',
        'user_id' => 'foreignId',
        'body' => 'text',
        'location' => 'point?',
        'created_at' => 'timestamp?',
        'updated_at' => 'timestamp?',
        'archived_at' => 'timestamp?',
        'approved_by' => 'unsignedBigInteger?',
        'rejected_by' => 'unsignedBigInteger?',
    ]);
});

it('drops removed tables and follows renamed ones', function (): void {
    $graph = collectInto('blog', migrationCollector())->graph;

    expect(array_map(static fn($node): string => $node->label, $graph->nodes(NodeKind::Table)))->toBe([
        'comments',
        'galleries',
        'orders',
        'password_resets',
        'photos',
        'post_categories',
        'post_tag',
        'posts',
        'preferences',
        'sessions',
        'subscriptions',
        'tags',
        'users',
    ])->and(columnsOf($graph, 'password_resets'))->toEqual([
        'email' => 'string',
        'token' => 'string',
        'created_at' => 'timestamp?',
    ]);
});

it('records foreign keys with the confidence of how they were declared', function (): void {
    expect(describeEdges(collectInto('blog', migrationCollector())->graph, EdgeKind::References))->toBe([
        'column:orders.category_id -> column:post_categories.id (inferred)',
        'column:orders.created_by -> column:users.id (certain)',
        'column:photos.album_id -> column:galleries.gallery_id (inferred)',
        'column:post_tag.post_id -> column:posts.id (certain)',
        'column:posts.category_id -> column:post_categories.id (certain)',
        'column:posts.user_id -> column:users.id (inferred)',
        'column:subscriptions.article_id -> column:posts.id (inferred)',
        'column:subscriptions.author_id -> column:users.id (certain)',
        'column:subscriptions.referrer_email -> column:users.email (certain)',
    ]);
});

it('links each table to the migrations that create and alter it', function (): void {
    $graph = collectInto('blog', migrationCollector())->graph;
    $touching = array_map(
        static fn($edge): string => "{$edge->kind->value} {$edge->source}",
        array_values(array_filter(
            [...$graph->edges(EdgeKind::Creates), ...$graph->edges(EdgeKind::Alters)],
            static fn($edge): bool => $edge->target->equals(NodeId::table('posts')),
        )),
    );

    expect($touching)->toBe([
        'creates migration:2024_01_10_000000_create_posts_table',
        'alters migration:2024_02_01_000000_change_posts_table',
        'alters migration:2024_03_01_000000_add_flags_to_posts_table',
        'alters migration:2024_05_03_000000_add_archive_and_translation_columns',
    ]);
});

it('points tables and columns at the lines that define them', function (): void {
    $graph = collectInto('blog', migrationCollector())->graph;
    $migration = 'database/migrations/0001_01_01_000000_create_users_table.php';

    expect((string) $graph->node(NodeId::table('users'))?->location)->toBe("{$migration}:11")
        ->and((string) $graph->node(NodeId::column('users', 'email'))?->location)->toBe("{$migration}:14");
});

it('reports what it cannot read instead of failing', function (): void {
    expect(describeDiagnostics(collectInto('blog', migrationCollector())->diagnostics->all()))->toBe([
        'migrations database/migrations/2024_03_01_000000_add_flags_to_posts_table.php:18: '
            . 'Unknown blueprint method money(); a macro or a newer Laravel feature.',
        'migrations database/migrations/2024_03_02_000000_drop_legacy_items_table.php:12: '
            . 'Table preferences is altered by migrations, but no migration creates it.',
        'migrations database/migrations/2024_03_03_000000_broken_migration.php:9: '
            . "PHP syntax error: Syntax error, unexpected '}'",
        'migrations database/migrations/2024_05_01_000000_rework_foreign_keys.php:32: '
            . 'Foreign key subscriptions_unknown_fk is dropped, but subscriptions has no foreign key with that name.',
        'migrations database/migrations/2024_05_02_000000_reshape_tables.php:17: '
            . 'The blueprint is passed to code that Nexus does not follow; the changes made there are not read.',
        'migrations database/migrations/2024_05_02_000000_reshape_tables.php:32: '
            . 'Table missing_table is renamed to found_table, but no earlier migration creates it.',
        'migrations database/migrations/2024_05_03_000000_add_archive_and_translation_columns.php:55: '
            . 'The table name passed to Schema::table() cannot be read from the source.',
        'migrations database/migrations/2024_05_03_000000_add_archive_and_translation_columns.php:86: '
            . 'The table name passed to Schema::table() cannot be read from the source.',
    ]);
});

it('reads names from loops, constants, properties, methods, variables and helper arguments', function (): void {
    $graph = collectInto('blog', migrationCollector())->graph;

    expect(columnsOf($graph, 'posts'))->toMatchArray([
        'is_featured' => 'boolean',
        'is_pinned' => 'boolean',
        'archived_at' => 'timestamp?',
        'title_en' => 'string?',
        'title_hy' => 'string?',
        'views' => 'unsignedInteger',
    ])
        ->and(columnsOf($graph, 'comments'))->toMatchArray([
            'archived_at' => 'timestamp?',
            'approved_by' => 'unsignedBigInteger?',
            'rejected_by' => 'unsignedBigInteger?',
        ])
        ->and(columnsOf($graph, 'tags'))->toMatchArray(['name_en' => 'string?', 'color' => 'string?'])
        ->and(columnsOf($graph, 'users'))->toMatchArray(['nickname' => 'string?', 'locale' => 'string?'])
        ->and(columnsOf($graph, 'posts'))->toMatchArray(['seo_title' => 'string?', 'seo_description' => 'string?'])
        ->and(columnsOf($graph, 'photos'))->toMatchArray(['caption' => 'string?']);
});

it('forgets a variable that a branch it cannot decide may change', function (): void {
    $context = collectInto('blog', migrationCollector());

    expect(columnsOf($context->graph, 'tags'))->not->toHaveKey('legacy_code')
        ->and(describeDiagnostics($context->diagnostics->all()))->toContain(
            'migrations database/migrations/2024_05_03_000000_add_archive_and_translation_columns.php:86: '
                . 'The table name passed to Schema::table() cannot be read from the source.',
        );
});

it('follows helper methods that up() calls, in call order', function (): void {
    $graph = collectInto('blog', migrationCollector())->graph;

    expect(columnsOf($graph, 'photos'))->toEqual(['id' => 'bigIncrements', 'album_id' => 'foreignId', 'caption' => 'string?'])
        ->and(describeEdges($graph, EdgeKind::References))
        ->toContain('column:photos.album_id -> column:galleries.gallery_id (inferred)');
});

it('reads named arguments by their parameter names', function (): void {
    $graph = collectInto('blog', migrationCollector())->graph;

    expect(columnsOf($graph, 'subscriptions'))->toEqual([
        'id' => 'bigIncrements',
        'user_id' => 'foreignId',
        'author_id' => 'foreignId',
        'article_id' => 'foreignId',
        'plan' => 'string',
        'referrer_email' => 'string?',
    ])->and(describeEdges($graph, EdgeKind::References))->toContain(
        'column:subscriptions.author_id -> column:users.id (certain)',
        'column:subscriptions.article_id -> column:posts.id (inferred)',
        'column:subscriptions.referrer_email -> column:users.email (certain)',
    );
});

it('drops foreign keys by their columns, their conventional name or their explicit name', function (): void {
    $context = collectInto('blog', migrationCollector());
    $references = describeEdges($context->graph, EdgeKind::References);

    expect($references)->not->toContain('column:comments.user_id -> column:users.id (inferred)')
        ->and($references)->not->toContain('column:post_tag.tag_id -> column:tags.id (inferred)')
        ->and($references)->not->toContain('column:subscriptions.user_id -> column:users.id (inferred)')
        ->and(describeDiagnostics($context->diagnostics->all()))->toContain(
            'migrations database/migrations/2024_05_01_000000_rework_foreign_keys.php:32: '
                . 'Foreign key subscriptions_unknown_fk is dropped, but subscriptions has no foreign key with that name.',
        );
});

it('keeps foreign keys pointing at tables and columns after they are renamed', function (): void {
    expect(describeEdges(collectInto('blog', migrationCollector())->graph, EdgeKind::References))
        ->toContain('column:photos.album_id -> column:galleries.gallery_id (inferred)');
});

it('applies table commands and conditional changes made inside a blueprint', function (): void {
    $graph = collectInto('blog', migrationCollector())->graph;

    expect($graph->hasNode(NodeId::table('preferences')))->toBeTrue()
        ->and($graph->hasNode(NodeId::table('settings')))->toBeFalse()
        ->and(columnsOf($graph, 'orders'))->toEqual([
            'id' => 'bigIncrements',
            'category_id' => 'foreignId',
            'created_by' => 'foreignId?',
            'note' => 'text?',
        ]);
});

it('records which migration renamed a table', function (): void {
    expect(describeEdges(collectInto('blog', migrationCollector())->graph, EdgeKind::Alters))->toContain(
        'migration:2024_05_01_000000_rework_foreign_keys -> table:galleries (certain)',
    );
});

it('does not read a migration that links to a file outside the project', function (): void {
    $outside = temporaryDirectory();
    file_put_contents("{$outside}/secrets.php", <<<'PHP'
        <?php

        use Illuminate\Database\Migrations\Migration;
        use Illuminate\Database\Schema\Blueprint;
        use Illuminate\Support\Facades\Schema;

        return new class extends Migration
        {
            public function up(): void
            {
                Schema::create('secrets', function (Blueprint $table) {
                    $table->id();
                });
            }
        };
        PHP);
    $root = temporaryProject(['database/migrations/.keep' => '']);
    symlink("{$outside}/secrets.php", "{$root}/database/migrations/2024_01_01_000000_create_secrets_table.php");

    try {
        $context = analysisContext(services()->projectLoader()->load($root));
        migrationCollector()->collect($context);

        expect($context->graph->nodes())->toBe([])
            ->and(describeDiagnostics($context->diagnostics->all()))->toBe([
                'migrations: database/migrations/2024_01_01_000000_create_secrets_table.php links to a file outside the project and is not read.',
            ]);
    } finally {
        removeDirectory($root);
        removeDirectory($outside);
    }
});

it('stops expanding nested loops that would repeat a statement too often, and reports it once', function (): void {
    $names = var_export(array_map(static fn(int $index): string => "table_{$index}", range(1, 20)), true);
    $root = temporaryProject(['database/migrations/2024_01_01_000000_touch_every_table.php' => <<<PHP
        <?php

        use Illuminate\\Database\\Migrations\\Migration;
        use Illuminate\\Database\\Schema\\Blueprint;
        use Illuminate\\Support\\Facades\\Schema;

        return new class extends Migration
        {
            private const array NAMES = {$names};

            public function up(): void
            {
                foreach (self::NAMES as \$first) {
                    foreach (self::NAMES as \$second) {
                        foreach (self::NAMES as \$third) {
                            Schema::table(\$third, function (Blueprint \$table) {
                                \$table->string('touched');
                            });
                        }
                    }
                }
            }
        };
        PHP]);

    try {
        $context = analysisContext(services()->projectLoader()->load($root));
        migrationCollector()->collect($context);

        expect($context->graph->nodes(NodeKind::Table))->toBe([])
            ->and(describeDiagnostics($context->diagnostics->all()))->toBe([
                'migrations database/migrations/2024_01_01_000000_touch_every_table.php:37: '
                    . 'The table name passed to Schema::table() cannot be read from the source.',
            ]);
    } finally {
        removeDirectory($root);
    }
});

it('reads a value in the scope it was written in, not in a helper with a variable of the same name', function (): void {
    expect(replayMigration(<<<'PHP'
        public function up(): void
        {
            Schema::create('posts', function (Blueprint $table) {
                $table->id();
                $table->string('legacy_id');
                $table->string('slug');
            });
            $name = 'legacy_id';
            $this->dropColumns('posts', [$name]);

            foreach (config('tenants') as $prefix) {
                $this->createLog($prefix . '_logs');
            }
        }

        private function dropColumns(string $table, array $columns, string $name = 'slug'): void
        {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn($columns));
        }

        private function createLog(string $table, string $prefix = 'audit'): void
        {
            Schema::create($table, fn (Blueprint $blueprint) => $blueprint->id());
        }
        PHP))->toBe([
        ['posts' => ['id' => 'bigIncrements', 'slug' => 'string']],
        ['migrations database/migrations/2024_01_01_000000_change_the_schema.php:31: The table name passed to Schema::create() cannot be read from the source.'],
    ]);
});

it('reports a name that refers to itself instead of following it forever', function (string $members, int $line): void {
    expect(replayMigration($members)[1])->toBe([
        "migrations database/migrations/2024_01_01_000000_change_the_schema.php:{$line}: The table name passed to Schema::dropIfExists() cannot be read from the source.",
    ]);
})->with([
    'a constant' => ["private const string TABLE = self::TABLE . '_old';\n\npublic function up(): void\n{\n    Schema::dropIfExists(self::TABLE);\n}", 13],
    'an element of itself' => ["private const array TABLES = [self::TABLES[0]];\n\npublic function up(): void\n{\n    Schema::dropIfExists(self::TABLES[0]);\n}", 13],
    'two methods' => ["private function first() { return \$this->second(); }\n\nprivate function second() { return \$this->first(); }\n\npublic function up(): void\n{\n    Schema::dropIfExists(\$this->first());\n}", 15],
]);

it('does not build a name longer than 64 KiB, as constants that double a long string would', function (): void {
    $part = str_repeat('x', 40_000);

    expect(replayMigration("private const string PART = '{$part}';\n\npublic function up(): void\n{\n    Schema::dropIfExists(self::PART . self::PART);\n}")[1])->toBe([
        'migrations database/migrations/2024_01_01_000000_change_the_schema.php:13: The table name passed to Schema::dropIfExists() cannot be read from the source.',
    ]);
});

it('follows elements set on a known array, and forgets a variable changed in a way it does not follow', function (): void {
    [$tables, $diagnostics] = replayMigration(<<<'PHP'
        public function up(): void
        {
            Schema::create('posts', function (Blueprint $table) {
                $columns = ['title'];
                $columns[] = 'body';
                $columns['summary'] = 'excerpt';
                $columns['summary'] = 'summary';

                foreach ($columns as $column) {
                    $table->string($column);
                }
            });

            $tables = [];

            foreach (['tags', 'categories'] as $name) {
                $tables[] = $name;
            }

            foreach ($tables as $name) {
                Schema::create($name, fn (Blueprint $table) => $table->id());
            }

            $legacy = ['legacy_posts', 'legacy_tags'];
            sort($legacy);
            Schema::drop($legacy[0]);
        }
        PHP);

    expect($tables)->toBe(['posts' => ['body' => 'string', 'summary' => 'string', 'title' => 'string']])
        ->and($diagnostics)->toBe([
            'migrations database/migrations/2024_01_01_000000_change_the_schema.php:29: The table name passed to Schema::create() cannot be read from the source.',
            'migrations database/migrations/2024_01_01_000000_change_the_schema.php:34: The table name passed to Schema::drop() cannot be read from the source.',
        ]);
});

it('stops reading a migration whose helpers run too many statements, and warns about it', function (): void {
    $helpers = implode("\n\n", array_map(
        static fn(int $level): string => "private function level{$level}(): void\n{\n    \$this->level" . ($level + 1) . "();\n    \$this->level" . ($level + 1) . "();\n}",
        range(0, 23),
    ));
    $started = microtime(true);
    [$tables, $diagnostics] = replayMigration(<<<PHP
        public function up(): void
        {
            Schema::create('posts', fn (Blueprint \$table) => \$table->id());
            \$this->level0();
        }

        {$helpers}

        private function level24(): void
        {
            Schema::table('posts', fn (Blueprint \$table) => \$table->string('touched'));
        }
        PHP);

    expect(microtime(true) - $started)->toBeLessThan(10.0)
        ->and($tables)->toBe(['posts' => ['id' => 'bigIncrements', 'touched' => 'string']])
        ->and($diagnostics)->toBe([
            'migrations database/migrations/2024_01_01_000000_change_the_schema.php:9: up() runs more than 20,000 statements through its loops and helper methods; '
                . 'Nexus stopped reading there, so the schema changes after that point are missing.',
        ]);
});

it('gives foreignIdFor() the column type of the key the model has', function (): void {
    $model = static fn(string $name, string $body): string => "<?php\n\nnamespace App\\Models;\n\nuse Illuminate\\Database\\Eloquent\\Model;\n\nclass {$name} extends Model\n{\n{$body}\n}\n";
    $root = temporaryProject([
        'app/Models/User.php' => $model('User', ''),
        'app/Models/Team.php' => $model('Team', '    use \Illuminate\Database\Eloquent\Concerns\HasUuids;'),
        'app/Models/Order.php' => $model('Order', '    use \Illuminate\Database\Eloquent\Concerns\HasUlids;'),
        'app/Models/Plan.php' => $model('Plan', "    protected \$keyType = 'string';"),
        'database/migrations/2024_01_01_000000_create_members_table.php' => <<<'PHP'
            <?php

            use App\Models\Order;
            use App\Models\Plan;
            use App\Models\Team;
            use App\Models\User;
            use Illuminate\Database\Migrations\Migration;
            use Illuminate\Database\Schema\Blueprint;
            use Illuminate\Support\Facades\Schema;

            return new class extends Migration
            {
                public function up(): void
                {
                    Schema::create('members', function (Blueprint $table) {
                        $table->foreignIdFor(User::class);
                        $table->foreignIdFor(Team::class);
                        $table->foreignIdFor(Order::class);
                        $table->foreignIdFor(Plan::class);
                    });
                }
            };
            PHP,
    ]);

    try {
        expect(columnsOf(collectIn($root, migrationCollector())->graph, 'members'))->toBe([
            'order_id' => 'foreignUlid',
            'plan_id' => 'foreignUuid',
            'team_id' => 'foreignUuid',
            'user_id' => 'foreignId',
        ]);
    } finally {
        removeDirectory($root);
    }
});

it('reads Schema and Blueprint methods in any case, and every way to add a column', function (): void {
    expect(replayMigration(<<<'PHP'
        public function up(): void
        {
            SCHEMA::Create('places', function (Blueprint $table) {
                $table->ID();
                $table->addColumn('string', 'name');
                $table->rawColumn('location', 'geography(point, 4326)');
                $table->tsVector('search');
                $table->nullableTimestampsTz();
                $table->foreignUuidFor(Place::class, 'parent_id');
                $table->vectorIndex('search');
            });
        }
        PHP))->toBe([
        ['places' => [
            'created_at' => 'timestampTz?',
            'id' => 'bigIncrements',
            'location' => 'raw',
            'name' => 'string',
            'parent_id' => 'foreignUuid',
            'search' => 'tsvector',
            'updated_at' => 'timestampTz?',
        ]],
        [],
    ]);
});

it('follows the schema builder of a connection kept in a variable', function (): void {
    expect(replayMigration(<<<'PHP'
        public function up(): void
        {
            $schema = Schema::connection($this->getConnection());
            $schema->create('telescope_entries', function (Blueprint $table) {
                $table->bigIncrements('sequence');
            });

            $connection = config('logging.connection');
            $logs = Schema::connection($connection);
            $logs->create('logs', fn (Blueprint $table) => $table->id());

            $schema = new ArrayObject();
            $schema->create('not_a_table', fn (Blueprint $table) => $table->id());
        }

        public function getConnection(): ?string
        {
            return config('telescope.storage.database.connection');
        }
        PHP))->toBe([
        ['logs' => ['id' => 'bigIncrements'], 'telescope_entries' => ['sequence' => 'bigIncrements']],
        [],
    ]);
});

it('sets a column with the calls before constrained(), and declares a key only on a foreign id column', function (): void {
    $root = temporaryProject(['database/migrations/2024_01_01_000000_create_posts_table.php' => <<<'PHP'
        <?php

        use Illuminate\Database\Migrations\Migration;
        use Illuminate\Database\Schema\Blueprint;
        use Illuminate\Support\Facades\Schema;

        return new class extends Migration
        {
            public function up(): void
            {
                Schema::create('users', fn (Blueprint $table) => $table->id());
                Schema::create('teams', fn (Blueprint $table) => $table->uuid('uuid'));
                Schema::create('categories', fn (Blueprint $table) => $table->id());
                Schema::create('posts', function (Blueprint $table) {
                    $table->foreignId('author_id')->constrained('users')->nullable();
                    $table->foreignId('editor_id')->nullable()->constrained('users');
                    $table->foreignUuid('team_id')->references('uuid')->on('teams')->nullable();
                    $table->unsignedBigInteger('category_id')->references('id')->on('categories');
                });
            }
        };
        PHP]);

    try {
        $context = collectIn($root, migrationCollector());

        expect(columnsOf($context->graph, 'posts'))->toBe([
            'author_id' => 'foreignId',
            'category_id' => 'unsignedBigInteger',
            'editor_id' => 'foreignId?',
            'team_id' => 'foreignUuid',
        ])->and(describeEdges($context->graph, EdgeKind::References))->toBe([
            'column:posts.author_id -> column:users.id (certain)',
            'column:posts.editor_id -> column:users.id (certain)',
            'column:posts.team_id -> column:teams.uuid (certain)',
        ])->and(describeDiagnostics($context->diagnostics->all()))->toBe([
            'migrations database/migrations/2024_01_01_000000_create_posts_table.php:18: unsignedBigInteger(\'category_id\') declares no foreign key: '
                . 'Laravel keeps constrained(), references() and on() of a column that is not a foreign id as plain attributes. Use foreignId() or $table->foreign().',
        ]);
    } finally {
        removeDirectory($root);
    }
});

it('reads references() as Laravel does after a foreign id and after foreign()', function (): void {
    $root = temporaryProject(['database/migrations/2024_01_01_000000_create_posts_table.php' => <<<'PHP'
        <?php

        use Illuminate\Database\Migrations\Migration;
        use Illuminate\Database\Schema\Blueprint;
        use Illuminate\Support\Facades\Schema;

        return new class extends Migration
        {
            public function up(): void
            {
                Schema::create('users', fn (Blueprint $table) => $table->id());
                Schema::create('posts', function (Blueprint $table) {
                    $table->foreignId('author_id')->References('id', 'posts_author_key')->on('users');
                    $table->unsignedBigInteger('editor_id');
                    $table->foreign('editor_id')->references('id', 'posts_editor_key')->on('users');
                });
                Schema::table('posts', function (Blueprint $table) {
                    $table->dropForeign('posts_author_key');
                    $table->dropForeign('posts_editor_key');
                });
            }
        };
        PHP]);

    try {
        $context = collectIn($root, migrationCollector());

        expect(describeEdges($context->graph, EdgeKind::References))->toBe([
            'column:posts.editor_id -> column:users.id (certain)',
        ])->and(describeDiagnostics($context->diagnostics->all()))->toBe([
            'migrations database/migrations/2024_01_01_000000_create_posts_table.php:19: '
                . 'Foreign key posts_editor_key is dropped, but posts has no foreign key with that name.',
        ]);
    } finally {
        removeDirectory($root);
    }
});

it('names a column as Laravel does when the call passes no name', function (): void {
    expect(replayMigration(<<<'PHP'
        public function up(): void
        {
            Schema::create('visits', function (Blueprint $table) {
                $table->uuid();
                $table->ulid();
                $table->ipAddress();
                $table->macAddress();
                $table->string();
            });
        }
        PHP))->toBe([
        ['visits' => ['ip_address' => 'ipAddress', 'mac_address' => 'macAddress', 'ulid' => 'ulid', 'uuid' => 'uuid']],
        ['migrations database/migrations/2024_01_01_000000_change_the_schema.php:16: The column name passed to string() cannot be read from the source.'],
    ]);
});

it('reads the columns an after() callback adds', function (): void {
    expect(replayMigration(<<<'PHP'
        public function up(): void
        {
            Schema::create('users', fn (Blueprint $table) => $table->id());

            Schema::table('users', function (Blueprint $table) {
                $table->after('id', function (Blueprint $table) {
                    $table->string('address_line1');
                    $table->string('city')->nullable();
                });
                $table->after('city', fn ($blueprint) => $blueprint->string('zip'));
                $table->after('zip', $this->columns(...));
            });
        }
        PHP))->toBe([
        ['users' => ['address_line1' => 'string', 'city' => 'string?', 'id' => 'bigIncrements', 'zip' => 'string']],
        ['migrations database/migrations/2024_01_01_000000_change_the_schema.php:19: The callback passed to after() cannot be read from the source; the columns it adds are not read.'],
    ]);
});

it('reports a name or key it cannot read instead of guessing or dropping it silently', function (): void {
    $root = temporaryProject(['database/migrations/2024_01_01_000000_create_comments_table.php' => <<<'PHP'
        <?php

        use Illuminate\Database\Migrations\Migration;
        use Illuminate\Database\Schema\Blueprint;
        use Illuminate\Support\Facades\Schema;

        return new class extends Migration
        {
            public function up(): void
            {
                Schema::create('users', fn (Blueprint $table) => $table->id());
                Schema::create('posts', fn (Blueprint $table) => $table->id());
                Schema::create('comments', function (Blueprint $table) {
                    $table->id(config('keys.comment'));
                    $table->softDeletes(column: null);
                    $table->foreignId('user_id')->constrained(config('auth.table'));
                    $table->foreignId('post_id')->references(config('keys.post'))->on('posts');
                    $table->unsignedBigInteger('parent_id');
                    $table->unsignedBigInteger('thread_id');
                    $table->foreign('parent_id', config('keys.name'))->references('id')->on('posts');
                    $table->foreign(['parent_id', 'thread_id'])->references(['id', 'thread_id'])->on('posts');
                    $table->foreign(config('keys.columns'))->references('id')->on('posts');
                });
                Schema::dropColumns('comments', config('keys.dropped'));
            }
        };
        PHP]);

    try {
        $context = collectIn($root, migrationCollector());
        $line = static fn(int $line, string $message): string => "migrations database/migrations/2024_01_01_000000_create_comments_table.php:{$line}: {$message}";

        expect(columnsOf($context->graph, 'comments'))->toBe([
            'deleted_at' => 'timestamp?',
            'parent_id' => 'unsignedBigInteger',
            'post_id' => 'foreignId',
            'thread_id' => 'unsignedBigInteger',
            'user_id' => 'foreignId',
        ])->and(describeEdges($context->graph, EdgeKind::References))->toBe([
            'column:comments.parent_id -> column:posts.id (certain)',
            'column:comments.user_id -> column:users.id (inferred)',
        ])->and(describeDiagnostics($context->diagnostics->all()))->toBe([
            $line(14, 'The column name passed to id() cannot be read from the source.'),
            $line(16, "The table passed to constrained() cannot be read from the source; Nexus uses Laravel's default instead."),
            $line(17, 'The table or column the foreign key on post_id references cannot be read from the source; the key is not recorded.'),
            $line(20, 'The constraint name passed to foreign() cannot be read from the source.'),
            $line(21, 'The foreign key on (parent_id, thread_id) spans several columns; Nexus records keys of one column, so it is not recorded.'),
            $line(22, 'The columns passed to foreign() cannot be read from the source.'),
            $line(24, 'The column names passed to Schema::dropColumns() cannot be read from the source.'),
        ]);
    } finally {
        removeDirectory($root);
    }
});

it('renames a column whose name is a number', function (): void {
    expect(replayMigration(<<<'PHP'
        public function up(): void
        {
            Schema::create('budgets', function (Blueprint $table) {
                $table->decimal('2024');
                $table->decimal('2025');
            });
            Schema::table('budgets', fn (Blueprint $table) => $table->renameColumn('2024', 'year_2024'));
        }
        PHP))->toBe([['budgets' => ['2025' => 'decimal', 'year_2024' => 'decimal']], []]);
});

it('marks the tables a migration changes in a way Nexus cannot read, and every table when it cannot tell which', function (string $statements, array $unread): void {
    $create = "Schema::create('posts', fn (Blueprint \$table) => \$table->id());\n        Schema::create('tags', fn (Blueprint \$table) => \$table->id());";
    $helper = "    private function addTitle(string \$name): void\n    {\n        Schema::table(\$name, fn (Blueprint \$table) => \$table->string('title'));\n    }";
    $graph = replayedMigration("    public function up(): void\n    {\n        {$create}\n        {$statements}\n    }\n\n{$helper}")->graph;

    expect(array_map(
        static fn(Node $table): ?string => $table->attributes['unread'] === null ? null : substr((string) $table->attributes['unread'], -3),
        array_column($graph->nodes(NodeKind::Table), null, 'label'),
    ))->toBe($unread);
})->with([
    'changes Nexus reads' => ["Schema::table('posts', fn (Blueprint \$table) => \$table->string('title'));", ['posts' => null, 'tags' => null]],
    'a blueprint method Nexus does not know' => ["Schema::table('posts', fn (Blueprint \$table) => \$table->auditColumns());", ['posts' => ':13', 'tags' => null]],
    'a column name the source does not spell out' => ["Schema::table('posts', fn (Blueprint \$table) => \$table->string(config('columns.title')));", ['posts' => ':13', 'tags' => null]],
    'a blueprint passed to other code' => ["Schema::table('tags', function (Blueprint \$table) {\n            Columns::addTo(\$table);\n        });", ['posts' => null, 'tags' => ':14']],
    'a blueprint callback the source does not spell out' => ["Schema::table('tags', config('callbacks.tags'));", ['posts' => null, 'tags' => ':13']],
    'a table name the source does not spell out' => ["Schema::table(config('tables.posts'), fn (Blueprint \$table) => \$table->string('title'));", ['posts' => ':13', 'tags' => ':13']],
    'SQL that alters one table' => ["DB::statement('ALTER TABLE `posts` ADD COLUMN title VARCHAR(255)');", ['posts' => ':13', 'tags' => null]],
    'SQL on a connection' => ["DB::connection('other')->unprepared('alter table tags add note text');", ['posts' => null, 'tags' => ':13']],
    'SQL that names a longer table' => ["DB::statement('ALTER TABLE posts_archive ADD COLUMN title VARCHAR(255)');", ['posts' => null, 'tags' => null]],
    'SQL that only changes rows' => ["DB::statement('UPDATE posts SET id = id');", ['posts' => null, 'tags' => null]],
    'SQL that only changes rows, with a word that opens a change' => ["DB::statement(\"UPDATE posts SET status = 'drop table'\");", ['posts' => null, 'tags' => null]],
    'a storage setting, which changes no column' => ["DB::statement('ALTER TABLE posts SET (fillfactor = 70)');", ['posts' => null, 'tags' => null]],
    'an index added with ALTER TABLE' => ["DB::statement('ALTER TABLE posts ADD INDEX posts_id (id)');", ['posts' => null, 'tags' => null]],
    'a column that stops taking null' => ["DB::statement('ALTER TABLE posts ALTER COLUMN title SET NOT NULL');", ['posts' => ':13', 'tags' => null]],
    'a column that starts taking null' => ["DB::statement('ALTER TABLE posts ALTER title DROP NOT NULL');", ['posts' => ':13', 'tags' => null]],
    'a column renamed' => ["DB::statement('ALTER TABLE posts RENAME COLUMN title TO heading');", ['posts' => ':13', 'tags' => null]],
    'a table created by SQL' => ["DB::statement('CREATE TABLE logs (id integer)');", ['posts' => null, 'tags' => null]],
    'a table created under a name Nexus cannot read' => ["Schema::create(config('tables.logs'), fn (Blueprint \$table) => \$table->id());", ['posts' => null, 'tags' => null]],
    'an index, which changes no column' => ["DB::statement('CREATE INDEX posts_title ON posts (id)');", ['posts' => null, 'tags' => null]],
    'SQL after a comment' => ["DB::statement('/* widen the column */ ALTER TABLE tags ADD note text');", ['posts' => null, 'tags' => ':13']],
    'SQL after another statement' => ["DB::unprepared('UPDATE posts SET id = id; ALTER TABLE tags ADD note text');", ['posts' => null, 'tags' => ':13']],
    'SQL through affectingStatement()' => ["DB::affectingStatement('ALTER TABLE posts ADD title text');", ['posts' => ':13', 'tags' => null]],
    'SQL through PDO' => ["DB::connection()->getPdo()->exec('ALTER TABLE tags ADD note text');", ['posts' => null, 'tags' => ':13']],
    'SQL through a method the query builder shares' => ["DB::update('ALTER TABLE posts ADD title text');", ['posts' => ':13', 'tags' => null]],
    'a query builder update, which runs no SQL of its own' => ["DB::table('posts')->update(['id' => 1]);", ['posts' => null, 'tags' => null]],
    'SQL built with a prefix, whose opening shows rows' => ["DB::update('update ' . DB::getTablePrefix() . 'posts set id = id');", ['posts' => null, 'tags' => null]],
    'SQL built with a prefix, whose opening shows a change' => ["DB::statement('ALTER TABLE ' . DB::getTablePrefix() . 'tags ADD note text');", ['posts' => null, 'tags' => ':13']],
    'SQL interpolated with a prefix' => ['DB::statement("ALTER TABLE {$prefix}posts ADD title text");', ['posts' => ':13', 'tags' => null]],
    'SQL whose opening the source does not spell out' => ["DB::statement(\$verb . ' TABLE tags ADD note text');", ['posts' => ':13', 'tags' => ':13']],
    'SQL that DB::raw() wraps' => ["DB::statement(DB::raw('ALTER TABLE tags ADD note text'));", ['posts' => null, 'tags' => ':13']],
    'a builder-named method given SQL it cannot read, taken at its word' => ['DB::update($sql);', ['posts' => null, 'tags' => null]],
    'SQL the source does not spell out' => ["DB::statement(file_get_contents(__DIR__ . '/schema.sql'));", ['posts' => ':13', 'tags' => ':13']],
    'a foreign key of several columns, whose columns are read' => ["Schema::table('posts', fn (Blueprint \$table) => \$table->foreign(['id', 'title'])->references(['id', 'name'])->on('tags'));", ['posts' => null, 'tags' => null]],
    'a foreign key Nexus cannot follow, whose column is read' => ["Schema::table('posts', fn (Blueprint \$table) => \$table->foreignId('tag_id')->constrained(config('tables.tags')));", ['posts' => null, 'tags' => null]],
    'a foreign key it cannot drop' => ["Schema::table('posts', fn (Blueprint \$table) => \$table->dropForeign(\$name));", ['posts' => null, 'tags' => null]],
    'a column dropped for a model it cannot read' => ["Schema::table('posts', fn (Blueprint \$table) => \$table->dropConstrainedForeignIdFor(\$model));", ['posts' => ':13', 'tags' => null]],
    'a table created again under a name that exists' => ["Schema::connection('legacy')->create('tags', fn (Blueprint \$table) => \$table->id());", ['posts' => null, 'tags' => ':13']],
    'a helper a parent of the migration declares' => ["\$this->addTimestamps('posts');", ['posts' => ':13', 'tags' => ':13']],
    'the up() of a parent' => ['parent::up();', ['posts' => ':13', 'tags' => ':13']],
    'a method of Laravel\'s Migration' => ['$connection = $this->getConnection();', ['posts' => null, 'tags' => null]],
    'a helper the migration declares' => ["\$this->addTitle('posts');", ['posts' => null, 'tags' => null]],
    'SQL the source does not spell out, before a table is created' => [
        "DB::statement(file_get_contents(__DIR__ . '/schema.sql'));\n        Schema::create('drafts', fn (Blueprint \$table) => \$table->id());",
        ['drafts' => null, 'posts' => ':13', 'tags' => ':13'],
    ],
]);

it('reports SQL that may change columns, and not SQL that only changes rows or indexes', function (): void {
    $context = replayedMigration("    public function up(): void\n    {\n        DB::statement('UPDATE posts SET id = id');\n        DB::statement('CREATE INDEX posts_title ON posts (title)');\n"
        . "        DB::statement('ALTER TABLE posts ADD title text');\n        DB::statement(\$sql);\n    }");

    expect(describeDiagnostics($context->diagnostics->all()))->toBe([
        'migrations database/migrations/2024_01_01_000000_change_the_schema.php:13: The SQL statement may change the columns of tables, which Nexus does not replay; the tables it names are taken as not fully read.',
        'migrations database/migrations/2024_01_01_000000_change_the_schema.php:14: The SQL statement cannot be read from the source and may change any table, which Nexus does not replay; every table is taken as not fully read.',
    ]);
});

it('finds a table of other characters in SQL, and builds no pattern from its name', function (): void {
    $long = str_repeat('t', 70_000);
    $graph = replayedMigration("    public function up(): void\n    {\n        Schema::create('audit-log', fn (Blueprint \$table) => \$table->id());\n"
        . "        Schema::create('{$long}', fn (Blueprint \$table) => \$table->id());\n"
        . "        DB::statement('ALTER TABLE \"audit-log\" ADD note text');\n        DB::statement('ALTER TABLE {$long} ADD note text');\n    }")->graph;

    expect(array_map(
        static fn(Node $table): ?string => $table->attributes['unread'] === null ? null : substr((string) $table->attributes['unread'], -3),
        array_values($graph->nodes(NodeKind::Table)),
    ))->toBe([':13', ':14']);
});

it('takes the tables a migration that does not parse comes after for not fully read, and not those created later', function (): void {
    $tables = collectInto('blog', migrationCollector())->graph->nodes(NodeKind::Table);
    $marks = array_combine(
        array_map(static fn(Node $table): string => $table->label, $tables),
        array_map(static fn(Node $table): ?string => is_string($table->attributes['unread']) ? basename($table->attributes['unread']) : null, $tables),
    );

    expect($marks)->toMatchArray([
        'comments' => '2024_03_03_000000_broken_migration.php:9',
        'users' => '2024_03_03_000000_broken_migration.php:9',
        'galleries' => '2024_05_03_000000_add_archive_and_translation_columns.php:55',
        'subscriptions' => '2024_05_03_000000_add_archive_and_translation_columns.php:55',
    ]);
});

it('gives each column and each dropped column its own name, apart from its label', function (): void {
    $graph = replayedMigration("    public function up(): void\n    {\n        Schema::create('posts', function (Blueprint \$table) {\n            \$table->id();\n            \$table->string('title');\n        });\n"
        . "        Schema::table('posts', fn (Blueprint \$table) => \$table->renameColumn('title', 'heading'));\n    }")->graph;

    expect(array_map(static fn(Node $column): array => [$column->label, $column->attributes['name']], $graph->nodes(NodeKind::Column)))
        ->toBe([['posts.heading', 'heading'], ['posts.id', 'id']])
        ->and(array_map(static fn(Node $column): array => [$column->label, $column->attributes['name']], $graph->nodes(NodeKind::DroppedColumn)))
        ->toBe([['posts.title', 'title']]);
});

it('marks the columns an unread change may alter, and not a column defined after it', function (): void {
    $graph = replayedMigration(<<<'PHP'
            public function up(): void
            {
                Schema::create('posts', function (Blueprint $table) {
                    $table->id();
                    $table->string('summary')->nullable();
                    $table->string('location');
                });
                Schema::table('posts', fn (Blueprint $table) => $table->dropColumn('location'));
                DB::statement('ALTER TABLE posts ADD COLUMN location geography');
                Schema::table('posts', fn (Blueprint $table) => $table->string('title'));
            }
        PHP)->graph;
    $marks = static fn(NodeKind $kind): array => array_map(
        static fn(Node $column): string => "{$column->attributes['name']} " . (is_string($column->attributes['unread']) ? basename($column->attributes['unread']) : 'read'),
        $graph->nodes($kind),
    );

    expect($marks(NodeKind::Column))->toBe([
        'id 2024_01_01_000000_change_the_schema.php:17',
        'summary 2024_01_01_000000_change_the_schema.php:17',
        'title read',
    ])->and($marks(NodeKind::DroppedColumn))->toBe(['location 2024_01_01_000000_change_the_schema.php:17']);
});
