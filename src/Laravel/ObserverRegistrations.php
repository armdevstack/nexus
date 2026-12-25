<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Graph\SourceLocation;
use Nexus\Php\Ast;
use Nexus\Php\ClassAttribute;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\ClassSource;
use Nexus\Project\Project;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\NodeFinder;

/**
 * Reads the observers the project registers for its models, as Laravel registers them: those
 * `#[ObservedBy]` names on a model or on a parent, and those a call of `observe()` on a model
 * registers, such as `Post::observe(PostObserver::class)` in a service provider.
 */
final readonly class ObserverRegistrations
{
    private const string OBSERVED_BY = 'Illuminate\Database\Eloquent\Attributes\ObservedBy';

    /**
     * What a file must spell to be worth parsing for calls of observe().
     */
    private const string OBSERVE_MENTION = '/::\s*observe\s*\(/i';

    private const string OBSERVE = 'observe';

    private const string CLASSES = 'classes';

    /**
     * @param ClassSource $source reads the declarations that call observe()
     */
    public function __construct(
        private ClassSource $source,
    ) {}

    /**
     * Model::resolveObserveAttributes(): the observers `#[ObservedBy]` names on the model and
     * on each parent of the project, the farthest parent first, as Laravel merges those of the
     * parents of a model that does not extend Model itself. The attributes of a trait do not
     * count, as PHP gives them to no class. Notes an attribute whose observers Nexus cannot
     * read.
     *
     * @return list<ModelObserver>
     */
    public function attributed(ClassIndex $classes, ClassInfo $model, DiagnosticScope $diagnostics): array
    {
        $observers = [];

        foreach (array_reverse($classes->lineage($model->name)) as $class) {
            foreach (array_filter($class->attributes, self::isObservedBy(...)) as $attribute) {
                array_push($observers, ...self::namedBy($attribute, $class, $model->name, $classes, $diagnostics));
            }
        }

        return $observers;
    }

    /**
     * The observers the calls of observe() in the class register, in its body or in a trait it
     * uses. Notes a call whose model or observers Nexus cannot read.
     *
     * @return list<ModelObserver>
     */
    public function registered(ClassIndex $classes, ClassInfo $class, Project $project, DiagnosticScope $diagnostics): array
    {
        $observers = [];

        foreach ($classes->composition($class) as $part) {
            foreach ($this->calls($project, $part) as $call) {
                $location = new SourceLocation($part->location->file, $call->getStartLine());
                array_push($observers, ...self::registeredBy($call, $classes, $class, $location, $diagnostics));
            }
        }

        return $observers;
    }

    private static function isObservedBy(ClassAttribute $attribute): bool
    {
        return strcasecmp($attribute->name, self::OBSERVED_BY) === 0;
    }

    /**
     * @param ClassInfo $class the class the attribute is on
     *
     * @return list<ModelObserver> the observers of the model the attribute names: every
     *                             argument, each array of them flattened, as Laravel reads it
     *                             without creating the attribute
     */
    private static function namedBy(ClassAttribute $attribute, ClassInfo $class, string $model, ClassIndex $classes, DiagnosticScope $diagnostics): array
    {
        $location = new SourceLocation($class->location->file, $attribute->line);
        $observers = self::classes(array_merge(...array_map(self::wrapped(...), $attribute->arguments())));

        if (in_array(null, $observers, true)) {
            $diagnostics->notice("Cannot read the observers #[ObservedBy] names on {$class->name}; their methods are not followed.", $location);
        }

        return self::observing([$model], $observers, $location, $classes);
    }

    /**
     * @return list<StaticCall> the calls of observe() in the declaration of the part
     */
    private function calls(Project $project, ClassInfo $part): array
    {
        $declaration = $this->source->declarationMentioning($project, $part, self::OBSERVE_MENTION);
        $calls = $declaration === null ? [] : new NodeFinder()->findInstanceOf([$declaration], StaticCall::class);

        return array_values(array_filter($calls, static fn(StaticCall $call): bool => $call->name instanceof Identifier && $call->name->toLowerString() === self::OBSERVE));
    }

    /**
     * Model::observe(): registers each observer of the list `Arr::wrap()` makes of its
     * argument for the model the call is made on.
     *
     * @param ClassInfo $class the class whose code makes the call
     *
     * @return list<ModelObserver>
     */
    private static function registeredBy(StaticCall $call, ClassIndex $classes, ClassInfo $class, SourceLocation $location, DiagnosticScope $diagnostics): array
    {
        if (! $call->class instanceof Name) {
            $diagnostics->notice('Cannot read the model this call of observe() registers observers for; their methods are not followed.', $location);

            return [];
        }

        $models = self::models($call->class, $classes, $class);
        $argument = Ast::argument($call, 0, self::CLASSES);
        $observers = $argument === null ? [] : self::classes(self::wrapped($argument));
        $called = $call->class->isSpecialClassName() ? $class->name : $call->class->toString();

        if ($models !== [] && in_array(null, $observers, true)) {
            $diagnostics->notice("Cannot read the observers {$called}::observe() registers; their methods are not followed.", $location);
        }

        return self::observing($models, $observers, $location, $classes);
    }

    /**
     * @param ClassInfo $class the class whose code makes the call
     *
     * @return list<string> the models the call registers observers for, by the name the
     *                      project declares them with, which their events carry: the class it
     *                      names; for `static::`, `self::` and `parent::`, which Laravel binds to
     *                      the model that boots, the class and each class of the project that
     *                      inherits its code, abstract ones left out. A class whose own
     *                      observe() the project declares is not a model.
     */
    private static function models(Name $called, ClassIndex $classes, ClassInfo $class): array
    {
        $candidates = $called->isSpecialClassName()
            ? array_map(static fn(ClassInfo $candidate): string => $candidate->name, array_filter([$class, ...$classes->inheritors($class->name)], static fn(ClassInfo $candidate): bool => ! $candidate->isAbstract))
            : [$classes->find($called->toString())->name ?? $called->toString()];

        return array_values(array_filter($candidates, static fn(string $candidate): bool => $classes->declaringPart($candidate, self::OBSERVE) === null));
    }

    /**
     * @return list<Expr> the observers an argument names, as Laravel makes a list of it: each
     *                    item of an array, or the argument alone
     */
    private static function wrapped(Expr $argument): array
    {
        return $argument instanceof Array_ ? array_values(array_map(static fn(ArrayItem $item): Expr => $item->value, $argument->items)) : [$argument];
    }

    /**
     * @param list<Expr> $written the observers as the source writes them
     *
     * @return list<string|null> the class of each: one named as `Observer::class` or as a
     *                           string, or that of an object created with `new`; null for one
     *                           Nexus cannot read
     */
    private static function classes(array $written): array
    {
        return array_map(static function (Expr $observer): ?string {
            $name = $observer instanceof New_ && $observer->class instanceof Name ? $observer->class->toString() : Ast::className($observer) ?? Ast::string($observer);

            return $name === null ? null : ltrim($name, '\\');
        }, $written);
    }

    /**
     * @param list<string> $models
     * @param list<string|null> $observers those Nexus cannot read as null, which register nothing
     *
     * @return list<ModelObserver> each observer for each model, with the events it has a method
     *                             for, as Model::registerObserver() asks `method_exists()`
     */
    private static function observing(array $models, array $observers, SourceLocation $location, ClassIndex $classes): array
    {
        $registered = [];

        foreach (array_filter($observers, is_string(...)) as $observer) {
            $events = $classes->availableMethods($observer, ModelEvents::EVENTS);
            array_push($registered, ...array_map(static fn(string $model): ModelObserver => new ModelObserver($model, $observer, $location, $events), $models));
        }

        return $registered;
    }
}
