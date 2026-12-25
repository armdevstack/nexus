<?php

declare(strict_types=1);

use Nexus\Laravel\DispatchCalls;
use Nexus\Php\ClassIndex;
use Nexus\Php\Handover;
use Nexus\Php\PhpFileParser;
use Nexus\Php\ScopedNode;
use Nexus\Php\ScopedNodeFinder;
use Nexus\Php\ScopeFetches;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;

/**
 * @param bool $created whether to read the objects the code creates with `new` too
 * @param ClassIndex $classes the classes of the project, which tell the models the code holds
 *
 * @return list<string> the objects the calls of the code hand Laravel, as a method reads them,
 *                      each after how it is handed over
 */
function dispatchedIn(string $code, bool $created = false, ClassIndex $classes = new ClassIndex()): array
{
    $source = "<?php\n\nnamespace App\\Http\\Controllers;\n\nuse App\\Events\\InvoicePaid;\nuse App\\Http\\Resources\\PostResource;\nuse App\\Jobs\\ArchiveInvoice;\nuse App\\Jobs\\SendInvoice;\nuse App\\Mail\\InvoiceMail;\nuse App\\Models\\Post;\nuse App\\Notifications\\InvoiceDue;\nuse GuzzleHttp\\Psr7\\Request;\nuse Illuminate\\Support\\Facades\\Bus;\nuse Illuminate\\Support\\Facades\\Event;\nuse Illuminate\\Support\\Facades\\Mail;\nuse Illuminate\\Support\\Facades\\Notification;\nuse Illuminate\\Support\\Facades\\Queue;\n\n{$code};\n";
    $calls = ScopedNodeFinder::find(new PhpFileParser()->parseCode($source), static fn(Node $node): bool => $node instanceof FuncCall || $node instanceof MethodCall || $node instanceof NullsafeMethodCall || $node instanceof StaticCall || ($created && $node instanceof New_));
    $dispatched = static fn(ScopedNode $call): array => $call->node instanceof Expr ? new DispatchCalls()->dispatched($call->node, new ScopeFetches(services()->queryResults(), $classes, $call->scope)) : [];

    $handovers = array_merge(...array_map($dispatched, $calls));

    return array_values(array_unique(array_map(static fn(Handover $handover): string => "{$handover->kind->value} {$handover->object}", $handovers)));
}

it('reads the objects a call hands Laravel to run', function (string $code, array $expected): void {
    expect(dispatchedIn($code))->toBe($expected);
})->with([
    'a job given to the helper' => ['dispatch(new SendInvoice($invoice))', ['job App\Jobs\SendInvoice']],
    'a job given to run now' => ['dispatch_sync(job: new SendInvoice())', ['job App\Jobs\SendInvoice']],
    'a job configured on the way' => ["dispatch((new SendInvoice())->onQueue('mail')->delay(60))", ['job App\Jobs\SendInvoice']],
    'a job in a variable' => ['dispatch($job)', ['job $job']],
    'a job dispatching itself' => ['SendInvoice::dispatchIf($ready, $invoice)', ['self-dispatched App\Jobs\SendInvoice']],
    'a job with a chain' => ['SendInvoice::withChain([new ArchiveInvoice()])->dispatch()', ['self-dispatched App\Jobs\SendInvoice', 'job App\Jobs\ArchiveInvoice']],
    'a chain of the bus' => ['Bus::chain([new SendInvoice(), new ArchiveInvoice()])->dispatch()', ['job App\Jobs\SendInvoice', 'job App\Jobs\ArchiveInvoice']],
    'a batch of the bus' => ['Bus::batch([new SendInvoice()])->dispatch()', ['job App\Jobs\SendInvoice']],
    'jobs in bulk on the bus' => ['Bus::bulk([new SendInvoice(), new ArchiveInvoice()])', ['job App\Jobs\SendInvoice', 'job App\Jobs\ArchiveInvoice']],
    'a chain set on a dispatch' => ['SendInvoice::dispatch()->chain([new ArchiveInvoice()])', ['job App\Jobs\ArchiveInvoice', 'self-dispatched App\Jobs\SendInvoice']],
    'a job put first in the chain of the running job' => ['$this->prependToChain(new ArchiveInvoice())', ['job App\Jobs\ArchiveInvoice']],
    'jobs put last in the chain of the running job' => ['$this->appendToChain([new SendInvoice(), new ArchiveInvoice()])', ['job App\Jobs\SendInvoice', 'job App\Jobs\ArchiveInvoice']],
    'the bus' => ['Bus::dispatchAfterResponse(new SendInvoice())', ['job App\Jobs\SendInvoice']],
    'the queue, later' => ['Queue::later(60, new SendInvoice())', ['job App\Jobs\SendInvoice']],
    'a controller' => ['$this->dispatch(new SendInvoice())', ['job App\Jobs\SendInvoice']],
    'an event given to the helper' => ['event(new InvoicePaid($invoice))', ['event App\Events\InvoicePaid']],
    'an event broadcast' => ['broadcast(new InvoicePaid($invoice))->toOthers()', ['event App\Events\InvoicePaid']],
    'an event dispatching itself' => ['InvoicePaid::dispatch($invoice)', ['self-dispatched App\Events\InvoicePaid']],
    'an event broadcasting itself' => ['InvoicePaid::broadcast($invoice)', ['event App\Events\InvoicePaid']],
    'an event given to the facade' => ['Event::dispatch(new InvoicePaid())', ['event App\Events\InvoicePaid']],
    'a mail sent to a user' => ['Mail::to($user)->cc($admin)->send(new InvoiceMail($invoice))', ['mail App\Mail\InvoiceMail']],
    'a mail queued through the mailer' => ['Mail::queue(new InvoiceMail())', ['mail App\Mail\InvoiceMail']],
    'a notification of a notifiable' => ['$user->notify(new InvoiceDue())', ['notification App\Notifications\InvoiceDue']],
    'a notification of a nullable notifiable' => ['$this->team?->notifyNow(new InvoiceDue())', ['notification App\Notifications\InvoiceDue']],
    'notifications given to the facade' => ['Notification::send($users, new InvoiceDue())', ['notification App\Notifications\InvoiceDue']],
    'a Livewire event by name' => ["\$this->dispatch('saved', id: 1)", []],
    'a request sent by another client' => ['$client->send(new Request())', []],
    'a closure' => ['dispatch(function () {})', []],
    'a job built by a method' => ['dispatch($this->job())', []],
]);

it('reads the objects the code creates, which Laravel turns into JSON when it sends one that is a resource', function (string $code, array $expected): void {
    expect(dispatchedIn($code, created: true))->toBe($expected);
})->with([
    'a resource' => ['return new PostResource($post)', ['created App\Http\Resources\PostResource']],
    'a resource made by its class' => ['return PostResource::make($post)->additional([])', ['created App\Http\Resources\PostResource']],
    'a collection of resources' => ['return PostResource::collection($posts)', ['collected App\Http\Resources\PostResource']],
    'a job created to dispatch' => ['dispatch(new SendInvoice())', ['job App\Jobs\SendInvoice', 'created App\Jobs\SendInvoice']],
    'the make() of any class, which runs nothing unless it is a resource' => ["View::make('home')", ['created App\Http\Controllers\View']],
    'an object of the class whose code runs' => ['return new static($resource)', []],
    'a collection of the class whose code runs' => ['return static::collection($resources)', []],
    'an anonymous class' => ['return new class {}', []],
    'a class named at runtime' => ['return new $class()', []],
]);

it('reads the models code turns into JSON resources, for Laravel to pick the resource, or the resource it names for them', function (string $code, array $expected): void {
    $classes = appClasses([
        'Models/Post.php' => "class Post extends \\Illuminate\\Database\\Eloquent\\Model\n{\n    public function comments()\n    {\n        return \$this->hasMany(Comment::class);\n    }\n}",
        'Models/Comment.php' => 'class Comment extends \Illuminate\Database\Eloquent\Model {}',
    ]);

    expect(dispatchedIn($code, classes: $classes))->toBe($expected);
})->with([
    'a model a query finds' => ['return Post::findOrFail($id)->toResource()', ['to-resource App\Models\Post']],
    'a model in a variable' => ['$post = Post::findOrFail($id); return $post->toResource()', ['to-resource App\Models\Post']],
    'a model a parameter is declared with' => ['fn (Post $post) => $post->toResource()', ['to-resource App\Models\Post']],
    'the models a query gives' => ['return Post::latest()->get()->toResourceCollection()', ['to-resource-collection App\Models\Post']],
    'a page of models' => ['return Post::paginate()->toResourceCollection()', ['to-resource-collection App\Models\Post']],
    'the models of a relation, read as a property' => ['return Post::findOrFail($id)->comments->toResourceCollection()', ['to-resource-collection App\Models\Comment']],
    'a variable the scope does not tell, left to the call graph' => ['return $post->toResource()', ['to-resource $post']],
    'the model itself' => ['return $this->toResource()', ['to-resource $this']],
    'the resource named for a model' => ['return $post->toResource(PostResource::class)', ['created App\Http\Resources\PostResource']],
    'the resource named for a collection, as a string' => ["return \$posts->toResourceCollection(resourceClass: '\\App\\Http\\Resources\\PostResource')", ['collected App\Http\Resources\PostResource']],
    'a resource named at runtime' => ['return $post->toResource($class)', []],
    'a model another call returns' => ['return $this->post()->toResource()', []],
]);
