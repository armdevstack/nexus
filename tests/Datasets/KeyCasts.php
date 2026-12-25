<?php

declare(strict_types=1);

/*
 * Models under app/Models, each written without its opening tag, namespace and imports, with
 * the cast Nexus says getCasts() gives the key of App\Models\Post, whether Nexus doubts it,
 * and the cast the installed Eloquent gives it. The unit test of Laravel\KeyCasts checks the
 * answers; tests/Conformance loads every model into Eloquent and reads its casts.
 */
dataset('key casts', [
    'a key Model increments' => [['Post' => 'class Post extends Model {}'], 'int', false, 'int'],
    'a string key' => [['Post' => "class Post extends Model\n{\n    protected \$keyType = 'string';\n}"], 'string', false, 'string'],
    'a key HasUuids generates' => [['Post' => "class Post extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\Concerns\\HasUuids;\n}"], null, false, null],
    'a key HasUlids may generate, by uniqueIds()' => [
        ['Post' => "class Post extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\Concerns\\HasUlids;\n\n    public function uniqueIds(): array\n    {\n        return ['code'];\n    }\n}"],
        'int',
        true,
        'int',
    ],
    '#[WithoutIncrementing]' => [['Post' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\WithoutIncrementing]\nclass Post extends Model {}"], null, false, null],
    '#[WithoutIncrementing] on a parent' => [
        ['Record' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\WithoutIncrementing]\nabstract class Record extends Model {}", 'Post' => 'class Post extends Record {}'],
        null,
        false,
        null,
    ],
    '#[Table] that turns incrementing off' => [['Post' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\Table(incrementing: false)]\nclass Post extends Model {}"], null, false, null],
    '#[Table] that turns it on, over the property' => [
        ['Post' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\Table(keyType: 'string', incrementing: true)]\nclass Post extends Model\n{\n    public \$incrementing = false;\n}"],
        'string',
        false,
        'string',
    ],
    'a model without a key' => [['Post' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\Table(key: false)]\nclass Post extends Model {}"], null, false, null],
    '$incrementing turned off' => [['Post' => "class Post extends Model\n{\n    public \$incrementing = false;\n}"], null, false, null],
    '$incrementing declared without a value' => [['Post' => "class Post extends Model\n{\n    public \$incrementing;\n}"], null, false, null],
    '$incrementing from a constant' => [
        ['Post' => "class Post extends Model\n{\n    private const bool INCREMENTS = true;\n\n    public \$incrementing = self::INCREMENTS;\n}"],
        'int',
        false,
        'int',
    ],
    '$incrementing Nexus does not read' => [['Post' => "class Post extends Model\n{\n    public \$incrementing = PHP_INT_SIZE > 4;\n}"], 'int', true, 'int'],
    'a constructor that sets $incrementing' => [
        ['Post' => "class Post extends Model\n{\n    public function __construct(array \$attributes = [])\n    {\n        parent::__construct(\$attributes);\n        \$this->incrementing = false;\n    }\n}"],
        'int',
        true,
        null,
    ],
    'getIncrementing() of the model' => [
        ['Post' => "class Post extends Model\n{\n    public function getIncrementing(): bool\n    {\n        return false;\n    }\n}"],
        'int',
        true,
        null,
    ],
]);
