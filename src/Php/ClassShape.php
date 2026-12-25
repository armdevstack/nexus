<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\EnumCase;
use PhpParser\Node\Stmt\Property;
use PhpParser\PrettyPrinter\Standard;

/**
 * What a class, trait, interface or enum does, member by member: its code printed with names
 * resolved and without comments or layout, so that two versions compare by behaviour alone.
 */
final readonly class ClassShape
{
    /**
     * @param string $name fully qualified
     * @param string $body the declaration and the members other than methods, in a fixed order
     * @param array<string, string> $methods method name as declared => its code
     */
    public function __construct(
        public string $name,
        public string $body,
        public array $methods,
    ) {}

    /**
     * Prints each method apart, and the declaration with the other members as the body:
     * constants and trait uses sorted, since their order changes nothing, and properties and
     * enum cases in the order of the source.
     *
     * @param ClassLike $class with names resolved and comments removed, as {@see ShapeReader}
     *                         reads it
     */
    public static function fromNode(ClassLike $class, string $name, Standard $printer): self
    {
        $methods = [];
        $members = [];
        $ordered = [];

        foreach ($class->stmts as $statement) {
            if ($statement instanceof ClassMethod) {
                $methods[$statement->name->toString()] = $printer->prettyPrint([$statement]);
            } elseif ($statement instanceof Property || $statement instanceof EnumCase) {
                $ordered[] = $printer->prettyPrint([$statement]);
            } else {
                $members[] = $printer->prettyPrint([$statement]);
            }
        }

        // The order of constants and traits does not change what the class does; the order of
        // properties and cases does: json_encode(), get_object_vars() and (array) list
        // properties in it, and cases() lists the cases in it.
        sort($members, SORT_STRING);
        $declaration = clone $class;
        $declaration->stmts = [];

        return new self($name, implode("\n", [$printer->prettyPrint([$declaration]), ...$members, ...$ordered]), $methods);
    }

    /**
     * @param self|null $before the class in the earlier version, null when it is new
     *
     * @return ClassDifference|null null when the class does the same
     */
    public function differenceFrom(?self $before): ?ClassDifference
    {
        $earlier = $before === null ? [] : array_change_key_case($before->methods);
        $changed = array_keys(array_filter(
            $this->methods,
            static fn(string $code, string $method): bool => ($earlier[strtolower($method)] ?? null) !== $code,
            ARRAY_FILTER_USE_BOTH,
        ));
        $body = $before === null
            || $before->body !== $this->body
            || array_diff_key($earlier, array_change_key_case($this->methods)) !== [];

        return $changed === [] && ! $body ? null : new ClassDifference($this->name, $changed, $body);
    }
}
