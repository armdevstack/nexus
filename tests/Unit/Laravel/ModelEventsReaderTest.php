<?php

declare(strict_types=1);

use Nexus\Diagnostics\Diagnostics;
use Nexus\Laravel\ModelEventClass;
use Nexus\Laravel\ModelObserver;

/**
 * @param array<string, string> $files
 *
 * @return array{list<string>, list<string>, list<string>} the observers of each model, with
 *                                                         the events each has a method for,
 *                                                         the event classes each model
 *                                                         fires, and the notes, described
 */
function modelEventsIn(array $files): array
{
    $root = temporaryProject($files);

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $diagnostics = new Diagnostics();
        $events = services()->modelEventsReader()->read($classes, $project, $diagnostics->scope('events'));

        return [
            array_map(static fn(ModelObserver $observer): string => "{$observer->model} by {$observer->observer} at {$observer->location}" . ($observer->events === [] ? '' : ' for ' . implode(', ', $observer->events)), $events->observers),
            array_map(static fn(ModelEventClass $fired): string => "{$fired->model} {$fired->event} fires {$fired->class} at {$fired->location}", $events->fired),
            describeDiagnostics($diagnostics->all()),
        ];
    } finally {
        removeDirectory($root);
    }
}

it('reads the observers #[ObservedBy] names on a model and on its parents, as Laravel merges them, with the events each has a method for', function (): void {
    [$observers, , $notes] = modelEventsIn([
        'app/Models/BaseModel.php' => classFile('App\Models', <<<'PHP'
            use App\Observers\AuditObserver;
            use Illuminate\Database\Eloquent\Attributes\ObservedBy;

            #[ObservedBy(AuditObserver::class)]
            abstract class BaseModel extends \Illuminate\Database\Eloquent\Model {}
            PHP),
        'app/Models/Post.php' => classFile('App\Models', <<<'PHP'
            use App\Observers\PostObserver;
            use Illuminate\Database\Eloquent\Attributes\ObservedBy;

            #[ObservedBy([PostObserver::class, 'App\Observers\SearchObserver'])]
            #[ObservedBy(\App\Observers\CacheObserver::class, \App\Observers\FeedObserver::class)]
            class Post extends BaseModel {}
            PHP),
        'app/Models/Tag.php' => classFile('App\Models', <<<'PHP'
            use App\Observers\TagObserver;
            use Illuminate\Database\Eloquent\Attributes\ObservedBy;

            #[ObservedBy(TagObserver::class)]
            class Tag extends \Illuminate\Database\Eloquent\Model {}
            PHP),
        'app/Models/PinnedTag.php' => classFile('App\Models', 'class PinnedTag extends Tag {}'),
        'app/Observers/BaseObserver.php' => classFile('App\Observers', "abstract class BaseObserver\n{\n    public function saved() {}\n}"),
        'app/Observers/TagObserver.php' => classFile('App\Observers', "class TagObserver extends BaseObserver\n{\n    public function Deleted() {}\n\n    public function created() {}\n\n    public function handle() {}\n}"),
        'app/Models/Video.php' => classFile('App\Models', "#[\\Illuminate\\Database\\Eloquent\\Attributes\\ObservedBy(Observers::VIDEO)]\nclass Video extends \\Illuminate\\Database\\Eloquent\\Model {}"),
        'app/Support/Report.php' => classFile('App\Support', "#[\\Illuminate\\Database\\Eloquent\\Attributes\\ObservedBy(\\App\\Observers\\ReportObserver::class)]\nclass Report {}"),
    ]);

    expect($observers)->toBe([
        'App\Models\PinnedTag by App\Observers\TagObserver at app/Models/Tag.php:8 for created, saved, deleted',
        'App\Models\Post by App\Observers\AuditObserver at app/Models/BaseModel.php:8',
        'App\Models\Post by App\Observers\PostObserver at app/Models/Post.php:8',
        'App\Models\Post by App\Observers\SearchObserver at app/Models/Post.php:8',
        'App\Models\Post by App\Observers\CacheObserver at app/Models/Post.php:9',
        'App\Models\Post by App\Observers\FeedObserver at app/Models/Post.php:9',
        'App\Models\Tag by App\Observers\TagObserver at app/Models/Tag.php:8 for created, saved, deleted',
    ])->and($notes)->toBe([
        'events app/Models/Video.php:5: Cannot read the observers #[ObservedBy] names on App\Models\Video; their methods are not followed.',
    ]);
});

it('reads the observers a call of observe() registers, for each model that boots its code, by the name the model declares, and notes those it cannot read', function (): void {
    [$observers, , $notes] = modelEventsIn([
        'app/Models/Comment.php' => classFile('App\Models', 'class Comment extends \Illuminate\Database\Eloquent\Model {}'),
        'app/Models/Document.php' => classFile('App\Models', <<<'PHP'
            abstract class Document extends \Illuminate\Database\Eloquent\Model
            {
                protected static function booted(): void
                {
                    static::observe(\App\Observers\DocumentObserver::class);
                }
            }
            PHP),
        'app/Models/Invoice.php' => classFile('App\Models', 'class Invoice extends Document {}'),
        'app/Models/User.php' => classFile('App\Models', <<<'PHP'
            class User extends \Illuminate\Foundation\Auth\User
            {
                protected static function booted(): void
                {
                    static::observe(\App\Observers\UserObserver::class);
                }
            }
            PHP),
        'app/Support/Telescope.php' => classFile('App\Support', "class Telescope\n{\n    public static function observe(string \$class): void {}\n}"),
        'app/Providers/AppServiceProvider.php' => classFile('App\Providers', <<<'PHP'
            use App\Models\Comment;
            use App\Observers\CommentObserver;
            use App\Observers\SpamFilter;

            class AppServiceProvider extends \Illuminate\Support\ServiceProvider
            {
                public function boot(): void
                {
                    Comment::observe(CommentObserver::class);
                    Comment::observe([new SpamFilter(), 'App\Observers\CommentCache']);
                    \Spatie\Permission\Models\Role::observe(\App\Observers\RoleObserver::class);
                    Comment::observe($this->observers);
                    $this->model::observe(\App\Observers\AuditObserver::class);
                    \App\Support\Telescope::observe(\App\Observers\Watcher::class);
                    \App\Models\COMMENT::observe(\App\Observers\CommentLog::class);
                }
            }
            PHP),
    ]);

    expect($observers)->toBe([
        'App\Models\Comment by App\Observers\CommentObserver at app/Providers/AppServiceProvider.php:13',
        'App\Models\Comment by App\Observers\SpamFilter at app/Providers/AppServiceProvider.php:14',
        'App\Models\Comment by App\Observers\CommentCache at app/Providers/AppServiceProvider.php:14',
        'App\Models\Comment by App\Observers\CommentLog at app/Providers/AppServiceProvider.php:19',
        'App\Models\Invoice by App\Observers\DocumentObserver at app/Models/Document.php:9',
        'App\Models\User by App\Observers\UserObserver at app/Models/User.php:9',
        'Spatie\Permission\Models\Role by App\Observers\RoleObserver at app/Providers/AppServiceProvider.php:15',
    ])->and($notes)->toBe([
        'events app/Providers/AppServiceProvider.php:16: Cannot read the observers App\Models\Comment::observe() registers; their methods are not followed.',
        'events app/Providers/AppServiceProvider.php:17: Cannot read the model this call of observe() registers observers for; their methods are not followed.',
    ]);
});

it('reads the event classes a model fires for its events, as the $dispatchesEvents of its lineage maps them', function (): void {
    [, $fired, $notes] = modelEventsIn([
        'app/Models/Order.php' => classFile('App\Models', <<<'PHP'
            use App\Events\OrderPlaced;

            class Order extends \Illuminate\Database\Eloquent\Model
            {
                protected $dispatchesEvents = [
                    'created' => OrderPlaced::class,
                    'deleted' => 'App\Events\OrderCancelled',
                    'saved' => self::SAVED,
                ];
            }
            PHP),
        'app/Models/PriorityOrder.php' => classFile('App\Models', 'class PriorityOrder extends Order {}'),
        'app/Models/Concerns/AnnouncesPublishing.php' => classFile('App\Models\Concerns', <<<'PHP'
            trait AnnouncesPublishing
            {
                protected $dispatchesEvents = [
                    'created' => \App\Events\ArticlePublished::class,
                ];
            }
            PHP),
        'app/Models/Article.php' => classFile('App\Models', "class Article extends \\Illuminate\\Database\\Eloquent\\Model\n{\n    use Concerns\\AnnouncesPublishing;\n}"),
        'app/Models/Refund.php' => classFile('App\Models', "class Refund extends \\Illuminate\\Database\\Eloquent\\Model\n{\n    protected \$dispatchesEvents = \\App\\Support\\Events::REFUND;\n}"),
    ]);

    expect($fired)->toBe([
        'App\Models\Article created fires App\Events\ArticlePublished at app/Models/Concerns/AnnouncesPublishing.php:8',
        'App\Models\Order created fires App\Events\OrderPlaced at app/Models/Order.php:10',
        'App\Models\Order deleted fires App\Events\OrderCancelled at app/Models/Order.php:11',
        'App\Models\PriorityOrder created fires App\Events\OrderPlaced at app/Models/Order.php:10',
        'App\Models\PriorityOrder deleted fires App\Events\OrderCancelled at app/Models/Order.php:11',
    ])->and($notes)->toBe([
        'events app/Models/Order.php:12: Cannot read the event class App\Models\Order fires for its saved event; its listeners are not followed.',
        'events app/Models/Refund.php:7: Cannot read the event classes App\Models\Refund fires for its events; their listeners are not followed.',
    ]);
});
