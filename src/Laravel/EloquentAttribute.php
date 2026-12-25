<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\Ast;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\UnionType;

/**
 * Eloquent's Attribute class, which the method of an accessor or a mutator returns, recognized
 * the way Eloquent and PHP recognize it.
 */
final readonly class EloquentAttribute
{
    /**
     * The methods of an Attribute that give the Attribute itself back, in lowercase.
     */
    private const array RETURN_ITSELF = ['shouldcache', 'withoutobjectcaching'];

    private const string NAME = 'Illuminate\Database\Eloquent\Casts\Attribute';

    /**
     * Whether Eloquent takes the method for one that makes an Attribute, as
     * HasAttributes::hasAttributeMutator() does: the declared return type, nullable or not, is
     * Attribute by its exact name as PHP resolves it. PHP reflects `Attribute|null` as
     * `?Attribute`, a named type like it.
     */
    public function isReturnedBy(ClassMethod $method): bool
    {
        $type = $method->returnType;
        $types = match (true) {
            $type instanceof NullableType => [$type->type],
            $type instanceof UnionType => array_values(array_filter($type->types, static fn(Node $part): bool => ! ($part instanceof Identifier && $part->toLowerString() === 'null'))),
            default => [$type],
        };

        return count($types) === 1 && $types[0] instanceof Name && $types[0]->toString() === self::NAME;
    }

    /**
     * The Attribute::make(), Attribute::get(), Attribute::set() or `new Attribute()` that the
     * only return statement of the method, at its end, gives back, through shouldCache() and
     * withoutObjectCaching(), which return the Attribute itself; null when the method gives
     * back something else, or has another return before it, so that which Attribute it gives
     * depends on the run.
     */
    public function madeBy(ClassMethod $method): StaticCall|New_|null
    {
        $made = Ast::returnedAtEnd($method);

        while ($made instanceof MethodCall && in_array(strtolower(Ast::methodName($made) ?? ''), self::RETURN_ITSELF, true)) {
            $made = $made->var;
        }

        return ($made instanceof StaticCall || $made instanceof New_) && $this->isNamedBy($made->class) ? $made : null;
    }

    /**
     * Whether the resolved name is the Attribute class, in any case, as PHP finds a class by
     * its name.
     */
    private function isNamedBy(Node $class): bool
    {
        return $class instanceof Name && strcasecmp($class->toString(), self::NAME) === 0;
    }
}
