<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\Ast;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;

/**
 * Tells the JSON of a date the code makes, as `Carbon::parse($day)` or `now()` makes one, and
 * of what a member of it gives, as `now()->toDateString()`.
 */
final readonly class DateJson
{
    /**
     * The classes whose static methods make a date, lowercase: those of Carbon, that of
     * Laravel, and its facade.
     */
    private const array CLASSES = ['carbon\carbon', 'carbon\carbonimmutable', 'illuminate\support\carbon', 'illuminate\support\facades\date'];

    /**
     * The static methods that make a date and never give null, lowercase.
     */
    private const array FACTORIES = ['parse', 'now', 'today', 'tomorrow', 'yesterday', 'createfromtimestamp'];

    /**
     * The helpers of Laravel that make a date, lowercase.
     */
    private const array HELPERS = ['now', 'today'];

    /**
     * @param DateMembers $members tells the JSON a member of a date gives
     */
    public function __construct(
        private DateMembers $members,
    ) {}

    /**
     * @return ScalarValue|null the JSON of the date, a string, or of what its member gives;
     *                          null for an expression that makes no date Nexus knows, and for
     *                          a member it does not know
     */
    public function of(Expr $expression): ?ScalarValue
    {
        $isCall = $expression instanceof MethodCall || $expression instanceof NullsafeMethodCall;

        if (self::isDate($expression)) {
            return ScalarValue::String;
        }

        if (! $isCall && ! $expression instanceof PropertyFetch && ! $expression instanceof NullsafePropertyFetch) {
            return null;
        }

        if (! $expression->name instanceof Identifier || ! self::isDate($expression->var) || $isCall && $expression->isFirstClassCallable()) {
            return null;
        }

        return $this->members->json($expression->name->toString(), $isCall);
    }

    /**
     * @return array{list<string>, list<string>} the classes and the static methods of theirs
     *                                           that make a date, lowercase, for a test to
     *                                           hold against Laravel
     */
    public static function known(): array
    {
        return [self::CLASSES, self::FACTORIES];
    }

    private static function isDate(Expr $expression): bool
    {
        return match (true) {
            ! $expression instanceof FuncCall && ! $expression instanceof StaticCall, $expression->isFirstClassCallable() => false,
            $expression instanceof FuncCall => $expression->name instanceof Name && in_array($expression->name->toLowerString(), self::HELPERS, true),
            default => $expression->class instanceof Name
                && in_array($expression->class->toLowerString(), self::CLASSES, true)
                && in_array(strtolower(Ast::methodName($expression) ?? ''), self::FACTORIES, true),
        };
    }
}
