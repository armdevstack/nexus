<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Graph\SourceLocation;
use Nexus\Php\Ast;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;
use PhpParser\NodeFinder;

/**
 * Finds the directories `Blade::anonymousComponentPath()` registers for anonymous components,
 * through the facade or on the Blade compiler itself, written as
 * `__DIR__ . '/../../resources/views/ui'`, `resource_path('views/ui')`, `base_path(...)` or
 * `app_path(...)`.
 */
final readonly class AnonymousComponentPaths
{
    /**
     * The names the `Blade` facade is written by once resolved, lowercase.
     */
    private const array FACADES = ['illuminate\support\facades\blade', 'blade'];

    /**
     * The method that registers a directory, lowercase: no other class of Laravel has one of
     * this name, so a call of it on any object is the Blade compiler's.
     */
    private const string REGISTRATION = 'anonymouscomponentpath';

    /**
     * @param PathExpressions $paths reads the directory a registration writes
     */
    public function __construct(
        private PathExpressions $paths,
    ) {}

    /**
     * Whether source code spells the registration, so that it is worth parsing.
     */
    public function mentionedIn(string $source): bool
    {
        return stripos($source, self::REGISTRATION) !== false;
    }

    /**
     * @param Node|list<Node> $code such as a method, its names resolved
     * @param string $file the file of the code, relative to the project root, which `__DIR__`
     *                     is the directory of
     *
     * @return list<AnonymousComponentPath> in source order
     */
    public function in(Node|array $code, string $file): array
    {
        $calls = new NodeFinder()->find($code, fn(Node $node): bool => ($node instanceof StaticCall || $node instanceof MethodCall) && $this->isRegistration($node));

        return array_values(array_map(
            fn(StaticCall|MethodCall $call): AnonymousComponentPath => new AnonymousComponentPath(
                $this->paths->relative(Ast::argument($call, 0, 'path'), $file),
                Ast::string(Ast::argument($call, 1, 'prefix')),
                new SourceLocation($file, $call->getStartLine()),
            ),
            array_filter($calls, static fn(Node $call): bool => $call instanceof StaticCall || $call instanceof MethodCall),
        ));
    }

    /**
     * Whether the call registers a directory: on the `Blade` facade, or on any object.
     */
    private function isRegistration(StaticCall|MethodCall $call): bool
    {
        $onBlade = $call instanceof MethodCall || ($call->class instanceof Name && in_array($call->class->toLowerString(), self::FACADES, true));

        return $onBlade && strtolower(Ast::methodName($call) ?? '') === self::REGISTRATION;
    }
}
