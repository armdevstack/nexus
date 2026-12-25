<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\Ast;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Stmt\ClassMethod;

/**
 * Mirrors how a Laravel facade finds the object its static calls go to: a class that extends
 * `Illuminate\Support\Facades\Facade` asks the service container for what its
 * `getFacadeAccessor()` returns.
 */
final readonly class Facades
{
    /**
     * The method that names what a facade stands for.
     */
    public const string ACCESSOR = 'getFacadeAccessor';

    private const string FACADE = 'illuminate\support\facades\facade';

    /**
     * Whether the class extends Laravel's facade, itself or through a parent.
     */
    public function isFacade(string $class, ClassIndex $classes): bool
    {
        return in_array(self::FACADE, array_map(strtolower(...), $classes->ancestors($class)), true);
    }

    /**
     * @param string $facade the facade class the accessor runs for
     * @param ClassInfo $owner the class whose code declares the accessor, in its own body or in
     *                         a trait it uses: the class `self` and `parent` name there
     * @param ClassMethod $accessor the facade's `getFacadeAccessor()`, its names resolved
     *
     * @return string|null what it returns, written as `Billing::class` or as a string, with
     *                     `static::class` the facade, `self::class` the owner and
     *                     `parent::class` its parent, as PHP runs them; null when it returns
     *                     anything else
     */
    public function root(string $facade, ClassInfo $owner, ClassMethod $accessor): ?string
    {
        $returned = Ast::returnedAtEnd($accessor);
        $root = Ast::className($returned) ?? Ast::string($returned);

        return match ($returned instanceof ClassConstFetch ? strtolower($root ?? '') : '') {
            'static' => $facade,
            'self' => $owner->name,
            'parent' => $owner->parent,
            default => $root,
        };
    }
}
