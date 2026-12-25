<?php

declare(strict_types=1);

/*
 * Models under app/Models, each written without its opening tag, namespace and imports, with
 * the connection Nexus says App\Models\Post queries, null for the default one, whether Nexus
 * doubts it, and the connection the installed Eloquent gives. The unit test of
 * Laravel\Eloquent checks the answers; tests/Conformance loads every model into Eloquent and
 * asks getConnectionName().
 */
dataset('model connections', [
    'the default connection' => [['Post' => 'class Post extends Model {}'], null, false, null],
    '$connection' => [['Post' => "class Post extends Model\n{\n    protected \$connection = 'reporting';\n}"], 'reporting', false, 'reporting'],
    '#[Connection]' => [['Post' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\Connection('reporting')]\nclass Post extends Model {}"], 'reporting', false, 'reporting'],
    '#[Connection] over the $connection of a parent' => [
        [
            'Record' => "abstract class Record extends Model\n{\n    protected \$connection = 'main';\n}",
            'Post' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\Connection('reporting')]\nclass Post extends Record {}",
        ],
        'reporting',
        false,
        'reporting',
    ],
    'the $connection of the model over its #[Connection]' => [
        ['Post' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\Connection('reporting')]\nclass Post extends Model\n{\n    protected \$connection = 'main';\n}"],
        'main',
        false,
        'main',
    ],
    'a $connection of null, which #[Connection] fills' => [
        ['Post' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\Connection('reporting')]\nclass Post extends Model\n{\n    protected \$connection = null;\n}"],
        'reporting',
        false,
        'reporting',
    ],
    'the #[Connection] of a parent' => [
        ['Record' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\Connection('reporting')]\nabstract class Record extends Model {}", 'Post' => 'class Post extends Record {}'],
        'reporting',
        false,
        'reporting',
    ],
    'the $connection of a parent over its #[Connection]' => [
        [
            'Record' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\Connection('reporting')]\nabstract class Record extends Model\n{\n    protected \$connection = 'main';\n}",
            'Post' => 'class Post extends Record {}',
        ],
        'main',
        false,
        'main',
    ],
    'a $connection Nexus does not read' => [['Post' => "class Post extends Model\n{\n    protected \$connection = PHP_INT_SIZE > 4 ? 'main' : 'legacy';\n}"], null, true, 'main'],
    'getConnectionName() of the model' => [
        ['Post' => "class Post extends Model\n{\n    public function getConnectionName(): string\n    {\n        return 'reporting';\n    }\n}"],
        null,
        true,
        'reporting',
    ],
]);
