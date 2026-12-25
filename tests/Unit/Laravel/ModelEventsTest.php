<?php

declare(strict_types=1);

use Nexus\Laravel\ModelEvents;

it('tells the boot methods of a model it has, in the order Laravel runs them, with those of the traits of its lineage', function (): void {
    $classes = appClasses([
        'Models/Model.php' => "abstract class Model extends \\Illuminate\\Database\\Eloquent\\Model\n{\n    use Concerns\\TracksViews;\n\n    protected static function boot()\n    {\n        parent::boot();\n    }\n}",
        'Models/Post.php' => "class Post extends Model\n{\n    use Concerns\\HasSlug, \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n\n    protected static function booted() {}\n\n    public static function booting() {}\n}",
        'Models/Concerns/HasSlug.php' => "trait HasSlug\n{\n    use Searchable;\n\n    public static function bootHasSlug() {}\n}",
        'Models/Concerns/Searchable.php' => "trait Searchable\n{\n    public static function bootSearchable() {}\n}",
        'Models/Concerns/TracksViews.php' => "trait TracksViews\n{\n    public static function bootTracksViews() {}\n}",
        'Models/Tag.php' => 'class Tag extends \\Illuminate\\Database\\Eloquent\\Model {}',
    ]);

    expect(ModelEvents::bootMethods('App\Models\Post', $classes))->toBe(['booting', 'boot', 'bootHasSlug', 'bootSearchable', 'bootTracksViews', 'booted'])
        ->and(ModelEvents::bootMethods('App\Models\Tag', $classes))->toBe([]);
});
