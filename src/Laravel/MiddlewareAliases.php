<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Graph\SourceLocation;
use Nexus\Php\Ast;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassSource;
use Nexus\Php\PhpFileParser;
use Nexus\Php\UnparsableFile;
use Nexus\Project\Project;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;

/**
 * Reads the aliases of the middleware of the project as the router resolves them: those
 * Laravel gives, read from `Middleware::defaultAliases()` of the framework the project
 * installed, then the `$routeMiddleware` and `$middlewareAliases` of an HTTP kernel of the
 * project, then the last `alias()` call `bootstrap/app.php` makes, which replaces the custom
 * aliases an earlier one gave; an alias given again stands for the later class.
 */
final readonly class MiddlewareAliases
{
    private const string FRAMEWORK = 'vendor/laravel/framework/src/Illuminate/Foundation/Configuration/Middleware.php';

    private const string DEFAULTS = 'defaultAliases';

    private const string BOOTSTRAP = 'bootstrap/app.php';

    private const string ALIAS = 'alias';

    private const string HTTP_KERNEL = 'illuminate\foundation\http\kernel';

    /**
     * The properties of an HTTP kernel that give aliases, in the order the kernel merges them.
     */
    private const array KERNEL_PROPERTIES = ['routeMiddleware', 'middlewareAliases'];

    /**
     * @param PhpFileParser $parser parses the framework's file and `bootstrap/app.php`
     * @param ClassSource $source reads the HTTP kernels of the project
     */
    public function __construct(
        private PhpFileParser $parser,
        private ClassSource $source,
    ) {}

    /**
     * Notes nothing itself: the places it cannot read go to the caller in the names.
     */
    public function read(ClassIndex $classes, Project $project): MiddlewareNames
    {
        $framework = $this->framework($project);
        $unread = [];
        $aliases = $framework ?? [];

        foreach ($this->kernels($classes, $project) as $file => $kernel) {
            foreach (self::KERNEL_PROPERTIES as $property) {
                $value = Ast::propertyValue($kernel, $property);
                $listed = $value === null ? [] : self::listed($value, $file, $unread);
                $aliases = array_replace($aliases, $listed);
            }
        }

        $aliases = array_replace($aliases, $this->bootstrap($project, $unread));

        return new MiddlewareNames($aliases, $framework !== null, $unread);
    }

    /**
     * @return array<string, list<string>>|null the aliases `defaultAliases()` gives, each
     *                                          class a choice in it may give; null when the
     *                                          project installed no such framework file, or
     *                                          it does not parse
     */
    private function framework(Project $project): ?array
    {
        $code = $project->read(self::FRAMEWORK);

        try {
            $statements = $code === null ? null : $this->parser->parseCode($code);
        } catch (UnparsableFile) {
            return null;
        }

        $method = $statements === null ? null : new NodeFinder()->findFirst($statements, static fn(Node $node): bool => $node instanceof ClassMethod && $node->name->toString() === self::DEFAULTS);

        if (! $method instanceof ClassMethod) {
            return null;
        }

        $aliases = [];

        foreach (new NodeFinder()->findInstanceOf([$method], Array_::class) as $array) {
            foreach ($array->items as $item) {
                $aliases = array_replace($aliases, self::entry($item->key, $item->value));
            }
        }

        // An alias the method adds once it built the array, as for a package it finds.
        foreach (new NodeFinder()->findInstanceOf([$method], Assign::class) as $assign) {
            $key = $assign->var instanceof Expr\ArrayDimFetch ? $assign->var->dim : null;
            $aliases = array_replace($aliases, self::entry($key, $assign->expr));
        }

        return $aliases;
    }

    /**
     * @return array<string, ClassLike> each HTTP kernel of the project, by its file
     */
    private function kernels(ClassIndex $classes, Project $project): array
    {
        $kernels = [];

        foreach ($classes->all() as $class) {
            $declaration = in_array(self::HTTP_KERNEL, array_map(strtolower(...), $classes->ancestors($class->name)), true) ? $this->source->declaration($project, $class) : null;

            if ($declaration !== null) {
                $kernels[$class->location->file] = $declaration;
            }
        }

        return $kernels;
    }

    /**
     * @param list<SourceLocation> $unread gains each place the file gives aliases in a way
     *                                     Nexus cannot read
     *
     * @return array<string, list<string>> the aliases the last `alias()` call of the file
     *                                     gives, as each call replaces the aliases of the one
     *                                     before
     */
    private function bootstrap(Project $project, array &$unread): array
    {
        $code = $project->read(self::BOOTSTRAP);

        try {
            $statements = $code === null ? [] : $this->parser->parseCode($code);
        } catch (UnparsableFile $error) {
            $unread[] = new SourceLocation(self::BOOTSTRAP, $error->sourceLine);

            return [];
        }

        $calls = new NodeFinder()->find($statements, static fn(Node $node): bool => $node instanceof MethodCall && strtolower(Ast::methodName($node) ?? '') === self::ALIAS);
        $last = $calls === [] ? null : $calls[array_key_last($calls)];
        $value = $last instanceof MethodCall ? Ast::argument($last, 0, 'aliases') : null;

        return $value === null ? [] : self::listed($value, self::BOOTSTRAP, $unread);
    }

    /**
     * @param list<SourceLocation> $unread gains the place of a value Nexus cannot read as a
     *                                     list of aliases, or of an entry of it
     *
     * @return array<string, list<string>> each alias the array gives => its class
     */
    private static function listed(Expr $value, string $file, array &$unread): array
    {
        if (! $value instanceof Array_) {
            $unread[] = new SourceLocation($file, $value->getStartLine());

            return [];
        }

        $aliases = [];

        foreach ($value->items as $item) {
            $entry = self::entry($item->key, $item->value);
            $aliases = array_replace($aliases, $entry);

            if ($entry === []) {
                $unread[] = new SourceLocation($file, $item->getStartLine());
            }
        }

        return $aliases;
    }

    /**
     * @return array<string, list<string>> the alias the key names => the class the value
     *                                     names, or each class of a choice between two;
     *                                     nothing when either is not written out
     */
    private static function entry(?Expr $key, Expr $value): array
    {
        $alias = Ast::string($key);
        $classes = $value instanceof Ternary ? [Ast::className($value->if), Ast::className($value->else)] : [Ast::className($value) ?? Ast::string($value)];
        $classes = array_values(array_filter($classes, static fn(?string $class): bool => $class !== null));

        return $alias === null || $classes === [] ? [] : [$alias => $classes];
    }
}
