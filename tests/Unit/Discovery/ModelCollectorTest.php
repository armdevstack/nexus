<?php

declare(strict_types=1);

use Nexus\Graph\EdgeKind;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;

it('finds Eloquent models through any depth of project inheritance', function (): void {
    $graph = collectInto('blog', migrationCollector(), modelCollector())->graph;

    expect(array_map(static fn($node): string => $node->label, $graph->nodes(NodeKind::Model)))->toBe([
        'App\Models\AuditLog',
        'App\Models\Category',
        'App\Models\Comment',
        'App\Models\PinnedCategory',
        'App\Models\Post',
        'App\Models\PostTag',
        'App\Models\Tag',
        'App\Models\User',
    ]);
});

it('maps models to tables with the confidence of the mapping', function (): void {
    expect(describeEdges(collectInto('blog', migrationCollector(), modelCollector())->graph, EdgeKind::MapsTo))->toBe([
        'model:App\Models\AuditLog -> table:audit_logs (inferred)',
        'model:App\Models\Category -> table:post_categories (certain)',
        'model:App\Models\Comment -> table:comments (inferred)',
        'model:App\Models\PinnedCategory -> table:post_categories (certain)',
        'model:App\Models\Post -> table:posts (inferred)',
        'model:App\Models\PostTag -> table:post_tag (inferred)',
        'model:App\Models\Tag -> table:tags (inferred)',
        'model:App\Models\User -> table:users (inferred)',
    ]);
});

it('points an explicit table mapping at the $table property', function (): void {
    $edges = collectInto('blog', migrationCollector(), modelCollector())->graph->edgesFrom(NodeId::model('App\Models\Category'));

    expect((string) $edges[0]->evidence)->toBe('app/Models/Category.php:9');
});

it('reports a model whose table no migration creates', function (): void {
    $context = collectInto('blog', migrationCollector(), modelCollector());
    $modelDiagnostics = array_values(array_filter(
        describeDiagnostics($context->diagnostics->all()),
        static fn(string $diagnostic): bool => str_starts_with($diagnostic, 'models'),
    ));

    expect($modelDiagnostics)->toBe([
        'models app/Models/AuditLog.php:7: Model App\Models\AuditLog maps to table audit_logs, which no migration creates.',
    ])->and($context->graph->node(NodeId::table('audit_logs'))?->attributes)->toBe(['created_by' => null, 'unread' => null]);
});

/**
 * @param array<string, string> $models the source of each model file under app/Models,
 *                                      without the opening tag and namespace
 *
 * @return array{list<string>, list<string>} the table mappings, and the diagnostics
 */
function mapModels(array $models): array
{
    $files = [];

    foreach ($models as $name => $source) {
        $files["app/Models/{$name}.php"] = "<?php\n\nnamespace App\\Models;\n\nuse Illuminate\\Database\\Eloquent\\Model;\n\n{$source}\n";
    }

    $root = temporaryProject($files);

    try {
        $context = collectIn($root, modelCollector());

        return [
            array_map(
                static fn(string $edge): string => str_replace(['model:App\Models\\', 'table:'], '', $edge),
                describeEdges($context->graph, EdgeKind::MapsTo),
            ),
            array_values(array_filter(
                describeDiagnostics($context->diagnostics->all()),
                static fn(string $diagnostic): bool => ! str_contains($diagnostic, 'which no migration creates'),
            )),
        ];
    } finally {
        removeDirectory($root);
    }
}

it('reads $table from a constant, a trait and a parent, and doubts what it cannot read', function (): void {
    [$mappings, $diagnostics] = mapModels([
        'Invoice' => "class Invoice extends Model\n{\n    public const string TABLE = 'billing_' . 'invoices';\n\n    protected \$table = self::TABLE;\n}",
        'Archived' => "trait Archived\n{\n    use ArchiveTable;\n}",
        'ArchiveTable' => "trait ArchiveTable\n{\n    protected \$table = 'archive';\n}",
        'Note' => "class Note extends Model\n{\n    use Archived;\n}",
        'Draft' => "class Draft extends Note\n{\n    protected \$table;\n}",
        'Payment' => "class Payment extends Model\n{\n    protected \$table = Invoice::TABLE;\n}",
        'Tenant' => "abstract class Tenant extends Model\n{\n    public function getTable()\n    {\n        return 'tenant_' . parent::getTable();\n    }\n}",
        'Shop' => "class Shop extends Tenant\n{\n    protected \$table = 'shops';\n}",
    ]);

    expect($mappings)->toBe([
        'Draft -> drafts (inferred)',
        'Invoice -> billing_invoices (certain)',
        'Note -> archive (certain)',
        'Payment -> payments (inferred)',
        'Shop -> shops (inferred)',
    ])->and($diagnostics)->toBe([
        'models app/Models/Payment.php:9: Model App\Models\Payment sets $table to a value that cannot be read from the source; '
            . 'Nexus assumes the table payments, the name Laravel derives from the class.',
        'models app/Models/Tenant.php:9: Model App\Models\Shop overrides getTable(), which Nexus does not run; it assumes the table shops.',
    ]);
});
