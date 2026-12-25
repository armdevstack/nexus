<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\Ast;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;

/**
 * Tells the JSON of what a method of a disk gives, called on the `Storage` facade, as
 * `Storage::url($path)`, or on a disk it gives, as `Storage::disk('public')->url($path)`, by
 * what the filesystem of Laravel returns.
 */
final readonly class StorageJson
{
    /**
     * The names the facade has, lowercase: its class, and the alias Laravel gives it.
     */
    private const array FACADES = ['illuminate\support\facades\storage', 'storage'];

    /**
     * The methods of the facade that give a disk, lowercase.
     */
    private const array DISKS = ['disk', 'drive', 'cloud', 'build'];

    /**
     * Each method of a disk, lowercase as PHP compares methods => the JSON of what it may
     * return: `get()` gives null for a file that is not there, `mimeType()` false.
     */
    private const array METHODS = [
        'url' => [ScalarValue::String],
        'temporaryurl' => [ScalarValue::String],
        'path' => [ScalarValue::String],
        'get' => [ScalarValue::String, ScalarValue::Null],
        'mimetype' => [ScalarValue::String, ScalarValue::Boolean],
        'size' => [ScalarValue::Integer],
        'lastmodified' => [ScalarValue::Integer],
        'exists' => [ScalarValue::Boolean],
        'missing' => [ScalarValue::Boolean],
        'fileexists' => [ScalarValue::Boolean],
        'filemissing' => [ScalarValue::Boolean],
        'directoryexists' => [ScalarValue::Boolean],
        'directorymissing' => [ScalarValue::Boolean],
    ];

    /**
     * @return FieldValue|null the JSON of what the call gives; null for an expression that
     *                         calls no method of a disk Nexus knows
     */
    public function of(Expr $expression): ?FieldValue
    {
        $isCall = $expression instanceof MethodCall || $expression instanceof NullsafeMethodCall || $expression instanceof StaticCall;
        $json = $isCall ? self::METHODS[strtolower(Ast::methodName($expression) ?? '')] ?? null : null;

        if (! $isCall || $json === null || $expression->isFirstClassCallable()) {
            return null;
        }

        return self::isFacade($expression) || ! $expression instanceof StaticCall && self::isDisk($expression->var) ? UnionValue::of(...$json) : null;
    }

    /**
     * @return list<string> every method Nexus knows, lowercase, for a test to hold against
     *                      Laravel
     */
    public static function known(): array
    {
        return array_keys(self::METHODS);
    }

    private static function isDisk(Expr $expression): bool
    {
        return self::isFacade($expression) && $expression instanceof StaticCall && in_array(strtolower(Ast::methodName($expression) ?? ''), self::DISKS, true);
    }

    private static function isFacade(Expr $expression): bool
    {
        return $expression instanceof StaticCall && $expression->class instanceof Name && in_array($expression->class->toLowerString(), self::FACADES, true);
    }
}
