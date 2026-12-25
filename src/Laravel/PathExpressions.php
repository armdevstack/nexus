<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\Ast;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\MagicConst\Dir;
use PhpParser\Node\Scalar\String_;

/**
 * Reads a path the code of a project writes, as Laravel resolves it: a string, `__DIR__`, a
 * concatenation of them, a path helper such as `app_path('Listeners')`, or the method of the
 * application it calls, such as `$this->app->path('Listeners')`.
 */
final readonly class PathExpressions
{
    /**
     * @param ServiceContainer $container tells the application whose path methods code calls
     */
    public function __construct(
        private ServiceContainer $container,
    ) {}

    /**
     * The path helpers of Laravel => the directory they start from, relative to the root.
     */
    private const array PATH_FUNCTIONS = ['base_path' => '', 'resource_path' => 'resources', 'app_path' => 'app'];

    /**
     * The methods of the application the helpers call, lowercase => the directory they start
     * from, relative to the root.
     */
    private const array PATH_METHODS = ['basepath' => '', 'resourcepath' => 'resources', 'path' => 'app'];

    /**
     * @param string $file the file of the code, relative to the project root, which `__DIR__`
     *                     is the directory of
     *
     * @return string|null the path relative to the project root, without `.` and `..` steps;
     *                     null for one Nexus cannot read or that lies outside the root
     */
    public function relative(?Expr $path, string $file): ?string
    {
        $written = $path === null ? null : $this->written($path, dirname($file));

        return $written === null ? null : $this->normalized($written);
    }

    /**
     * @return string|null the path as the code writes it, relative to the project root
     */
    private function written(Expr $path, string $fileDirectory): ?string
    {
        return match (true) {
            $path instanceof String_ => $path->value,
            $path instanceof Dir => $fileDirectory,
            $path instanceof Concat => $this->joined($this->written($path->left, $fileDirectory), $this->written($path->right, $fileDirectory)),
            $path instanceof FuncCall => $this->helperPath($path),
            $path instanceof MethodCall => $this->applicationPath($path),
            default => null,
        };
    }

    private function joined(?string $left, ?string $right): ?string
    {
        return $left === null || $right === null ? null : $left . $right;
    }

    /**
     * @return string|null the path a helper such as `resource_path('views/ui')` gives,
     *                     relative to the project root
     */
    private function helperPath(FuncCall $call): ?string
    {
        $base = $call->name instanceof Name ? self::PATH_FUNCTIONS[$call->name->toLowerString()] ?? null : null;

        return $base === null ? null : $this->under($base, $call);
    }

    /**
     * @return string|null the path a method of the application such as
     *                     `$this->app->path('Listeners')` gives, relative to the project root;
     *                     the application is the service container, as code reaches it
     */
    private function applicationPath(MethodCall $call): ?string
    {
        $base = self::PATH_METHODS[strtolower(Ast::methodName($call) ?? '')] ?? null;

        return $base === null || ! $this->container->gives($call->var) ? null : $this->under($base, $call);
    }

    /**
     * @return string|null the path the call's first argument gives under the base; the base
     *                     itself when the call has none
     */
    private function under(string $base, FuncCall|MethodCall $call): ?string
    {
        $relative = $call->args === [] ? '' : Ast::string(Ast::argument($call, 0, 'path'));

        return $relative === null ? null : ltrim("{$base}/{$relative}", '/');
    }

    /**
     * @return string|null the path with each `.` and `..` step resolved; null for an absolute
     *                     path or one that leaves the root
     */
    private function normalized(string $path): ?string
    {
        if (str_starts_with($path, '/')) {
            return null;
        }

        $steps = [];

        foreach (array_diff(explode('/', $path), ['', '.']) as $step) {
            if ($step === '..' && array_pop($steps) === null) {
                return null;
            }

            if ($step !== '..') {
                $steps[] = $step;
            }
        }

        return implode('/', $steps);
    }
}
