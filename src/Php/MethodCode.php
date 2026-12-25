<?php

declare(strict_types=1);

namespace Nexus\Php;

use Nexus\Graph\SourceLocation;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;

/**
 * What Nexus reads from the code of a method: the names it mentions, the calls it makes, the
 * classes its variables are stated or shown to hold, the calls whose returned objects and
 * the properties whose objects they hold, the classes its declared return type names, the objects it hands the framework to
 * run, and the closures it hands the framework to keep, each read alike as code of its own.
 * The syntax tree itself is not kept, so the code of many classes fits in memory.
 */
final readonly class MethodCode
{
    /**
     * @param array<string, int> $names every name the code mentions (classes, functions,
     *                                  constants), fully qualified => the first line that mentions it
     * @param list<CallSite> $calls each distinct call, in the order of the source
     * @param array<string, list<string>> $variableTypes variable => the classes a parameter type
     *                                                   or an inline `@var` tag states it
     *                                                   holds, or what an assignment asks the
     *                                                   service container for, any of which
     *                                                   the container may build another class
     *                                                   for
     * @param bool $hasBody whether the method has code to run; an abstract method and a method
     *                      of an interface have none
     * @param list<Handover> $dispatched the objects the method hands the framework to run,
     *                                   such as a job it dispatches, and those it creates for
     *                                   the framework to send, such as a JSON resource, each
     *                                   once
     * @param list<string> $returned the classes the method returns objects or names of, as
     *                               {@see Ast::returnedClasses()} reads them, on which the
     *                               framework may run methods when it runs the method itself
     * @param array<string, list<string>> $exactTypes variable => the very classes of the
     *                                                objects an assignment gives it: the class
     *                                                `new` creates, or the model a query finds;
     *                                                `static` for the parameter of a kept
     *                                                closure that receives the object the code
     *                                                runs for
     * @param list<string> $returnTypes the classes its declared return type names, fully
     *                                  qualified, and `self` or `static` as written
     * @param array<string, list<CallSite>> $assignedCalls variable => the calls an assignment
     *                                                    gives it the returned object of,
     *                                                    such as `$this->posts->find($id)`
     * @param array<string, list<PropertyRead>> $assignedReads variable => the properties an
     *                                                         assignment gives it the object
     *                                                         of, such as `$this->posts`
     * @param array<string, list<MethodCode>> $kept the name the framework keeps them under =>
     *                                              the closures the method hands it to keep,
     *                                              as {@see KeptClosures} tells them, in order
     * @param int|null $closure for the code of such a closure, the line it starts at, which
     *                          tells it from the other closures of the method; null for the
     *                          code of the method
     */
    public function __construct(
        public ClassInfo $owner,
        public string $name,
        public array $names = [],
        public array $calls = [],
        public array $variableTypes = [],
        public bool $isStatic = false,
        public bool $hasBody = true,
        public array $dispatched = [],
        public array $returned = [],
        public array $exactTypes = [],
        public array $returnTypes = [],
        public array $assignedCalls = [],
        public array $assignedReads = [],
        public array $kept = [],
        public ?int $closure = null,
    ) {}

    /**
     * Reads the names, the calls and the variable types of a method; the syntax tree of the
     * method is not kept.
     *
     * @param ClassInfo $owner the class, trait or enum that declares the method
     * @param FrameworkCalls $framework tells the objects the method asks the framework for,
     *                                  fetches through it, hands it to run and to keep
     * @param ClassIndex $classes the classes of the project, which tell what the method fetches
     */
    public static function fromNode(ClassInfo $owner, ClassMethod $method, FrameworkCalls $framework, ClassIndex $classes): self
    {
        return self::read($owner, $method, $method, $framework, $classes);
    }

    /**
     * @return string the declaring class and the method, lowercase, as PHP compares them; the
     *                code of a closure the method hands the framework has the key of the
     *                method, among whose lines it is
     */
    public function key(): string
    {
        return strtolower("{$this->owner->name}::{$this->name}");
    }

    /**
     * @return array<string, SourceLocation> the names of {@see self::$names} with their locations
     */
    public function names(): array
    {
        return array_map(fn(int $line): SourceLocation => new SourceLocation($this->owner->location->file, $line), $this->names);
    }

    /**
     * Reads the code of the method, or of a closure it hands the framework to keep.
     *
     * @param ClassMethod $method the method, which names the code and tells whether it runs
     *                            for the class rather than an object
     * @param ClassMethod|Expr\Closure|ArrowFunction $code the method, or the closure
     */
    private static function read(ClassInfo $owner, ClassMethod $method, ClassMethod|Expr\Closure|ArrowFunction $code, FrameworkCalls $framework, ClassIndex $classes): self
    {
        $finder = new NodeFinder();
        $names = [];

        foreach ($finder->findInstanceOf([$code], Name::class) as $name) {
            $names[$name->toString()] ??= $name->getStartLine();
        }

        $calls = [];
        $dispatched = [];
        $kept = [];
        // One walk finds the calls, the objects created, the assignments and the statements
        // inline `@var` tags speak of, each with the scope it is in.
        $found = ScopedNodeFinder::find(
            [$code],
            static fn(Node $node): bool => $node instanceof MethodCall || $node instanceof NullsafeMethodCall || $node instanceof StaticCall || $node instanceof FuncCall || $node instanceof New_ || $node instanceof Assign
                || ($node instanceof Stmt && $node->hasAttribute(VarTag::ATTRIBUTE)),
        );
        $assignments = array_values(array_filter($found, static fn(ScopedNode $scoped): bool => $scoped->node instanceof Assign));
        $tagged = array_values(array_filter(array_map(static fn(ScopedNode $scoped): Node => $scoped->node, $found), static fn(Node $node): bool => $node instanceof Stmt));

        foreach (array_filter($found, static fn(ScopedNode $scoped): bool => $scoped->node instanceof Expr && ! $scoped->node instanceof Assign) as $scoped) {
            $node = $scoped->node;
            $fetches = new ScopeFetches($framework, $classes, $scoped->scope);
            $call = $node instanceof MethodCall || $node instanceof NullsafeMethodCall || $node instanceof StaticCall ? CallSite::fromCall($node, $framework, $fetches) : null;

            foreach ($node instanceof Expr ? $framework->dispatched($node, $fetches) : [] as $handover) {
                $dispatched[$handover->key()] ??= $handover;
            }

            foreach ($node instanceof StaticCall ? self::keptClosures($node, $framework) : [] as $closure) {
                $kept[$closure[0]][] = self::read($owner, $method, $closure[1], $framework, $classes);
            }

            if ($call !== null) {
                $calls[$call->key()] ??= $call;
            }
        }

        $subject = $code instanceof ClassMethod ? null : self::firstParameter($code);
        [$variableTypes, $exactTypes, $assignedCalls, $assignedReads] = self::variableTypes($code, $subject, $assignments, $tagged, $framework, $classes);

        return new self(
            $owner,
            $method->name->toString(),
            $names,
            array_values($calls),
            $variableTypes,
            $method->isStatic(),
            $code->getStmts() !== null,
            array_values($dispatched),
            Ast::returnedClasses($code),
            $exactTypes,
            Ast::typeNames($code->getReturnType()),
            $assignedCalls,
            $assignedReads,
            $kept,
            $code instanceof ClassMethod ? null : $code->getStartLine(),
        );
    }

    /**
     * @return list<array{string, Expr\Closure|ArrowFunction}> each closure the call hands the
     *                                                         framework to keep, with the
     *                                                         name it keeps it under
     */
    private static function keptClosures(StaticCall $call, FrameworkCalls $framework): array
    {
        $name = $framework->keptAs($call);

        if ($name === null) {
            return [];
        }

        // A first-class callable, such as `static::saving(...)`, and the placeholders of a
        // partial application hand over no closure.
        $values = array_map(static fn(Node $argument): ?Expr => $argument instanceof Arg ? $argument->value : null, $call->getRawArgs());
        $closures = array_filter($values, static fn(?Expr $value): bool => $value instanceof Expr\Closure || $value instanceof ArrowFunction);

        return array_map(static fn(Expr\Closure|ArrowFunction $closure): array => [$name, $closure], array_values($closures));
    }

    /**
     * @return string|null the name of the first parameter of the closure, which the framework
     *                     passes the object it runs the closure for; null when it takes none
     *                     by a plain name
     */
    private static function firstParameter(Expr\Closure|ArrowFunction $closure): ?string
    {
        $first = $closure->params[0]->var ?? null;

        return $first instanceof Variable && is_string($first->name) ? $first->name : null;
    }

    /**
     * What the code says of its variables, by variable: the classes each is stated to hold
     * or asked of the container for, the very classes of the objects an assignment gives it,
     * the calls whose returned objects an assignment gives it, and the properties whose
     * objects one gives it. An inline `@var` tag above an assignment states what it gives in
     * place of what the code shows of it, as PHPStan reads the tag, unless the code shows
     * the very class, as `new` and a query that finds a model do, or the tag names no class
     * of the project; any other tag states what the variable it names holds, as a parameter
     * type does.
     *
     * @param string|null $subject the parameter that receives the object the code runs for,
     *                             which is of the very class the code runs for
     * @param list<ScopedNode> $assignments the assignments of the code, each with its scope
     * @param list<Node> $tagged the other statements of the code that inline `@var` tags
     *                           speak of
     *
     * @return array{array<string, list<string>>, array<string, list<string>>, array<string, list<CallSite>>, array<string, list<PropertyRead>>}
     */
    private static function variableTypes(ClassMethod|Expr\Closure|ArrowFunction $code, ?string $subject, array $assignments, array $tagged, FrameworkCalls $framework, ClassIndex $classes): array
    {
        $types = [];
        $exact = $subject === null ? [] : [$subject => ['static']];
        $calls = [];
        $reads = [];

        foreach ($code->getParams() as $param) {
            if ($param->var instanceof Variable && is_string($param->var->name)) {
                $types[$param->var->name] = Ast::typeNames($param->type);
            }
        }

        foreach ($tagged as $statement) {
            foreach (VarTag::of($statement) as $tag) {
                $types[$tag->variable] = [...$types[$tag->variable] ?? [], ...$tag->classes];
            }
        }

        foreach ($assignments as $found) {
            $assign = $found->node;

            if (! $assign instanceof Assign || ! $assign->var instanceof Variable || ! is_string($assign->var->name)) {
                continue;
            }

            $variable = $assign->var->name;
            $requested = $framework->requested($assign->expr);
            $class = $requested === null ? self::exactClass($assign->expr, $found->scope, $framework, $classes) : null;
            $stated = $class === null ? self::statedClasses($assign, $classes) : [];
            $declared = $stated !== [] || $requested === null ? $stated : [$requested];
            $shown = $class !== null || $declared !== [];
            $call = $shown ? null : self::returningCall($assign->expr, $found->scope, $framework, $classes);
            $read = $shown || $call !== null ? null : PropertyRead::of($assign->expr);

            if ($declared !== []) {
                $types[$variable] = [...$types[$variable] ?? [], ...$declared];
            }

            if ($class !== null) {
                $exact[$variable][] = $class;
            }

            if ($call !== null) {
                $calls[$variable][$call->key()] = $call;
            }

            if ($read !== null) {
                $reads[$variable][$read->key()] = $read;
            }
        }

        return [
            array_map(static fn(array $names): array => array_values(array_unique($names)), $types),
            array_map(static fn(array $names): array => array_values(array_unique($names)), $exact),
            array_map(array_values(...), $calls),
            array_map(array_values(...), $reads),
        ];
    }

    /**
     * @param FunctionScope $scope what the code around the value says about its variables
     *
     * @return string|null the very class of the object the value is: the class `new` names,
     *                     or the one the framework fetches, such as the model a query finds;
     *                     null when the code does not show it
     */
    private static function exactClass(Expr $value, FunctionScope $scope, FrameworkCalls $framework, ClassIndex $classes): ?string
    {
        if ($value instanceof New_) {
            return $value->class instanceof Name ? $value->class->toString() : null;
        }

        return $framework->fetched($classes, $value, $scope);
    }

    /**
     * @return list<string> the classes the inline `@var` tag above the assignment states the
     *                      object it gives is; nothing when no tag is there, or when the tag
     *                      names no class, interface or enum of the project, as a template, a
     *                      type alias or a class of a package, which leave the variable to
     *                      what the code shows
     */
    private static function statedClasses(Assign $assign, ClassIndex $classes): array
    {
        $tag = VarTag::of($assign)[0] ?? null;

        return $tag !== null && array_any($tag->classes, static fn(string $class): bool => $classes->declaration($class) !== null) ? $tag->classes : [];
    }

    /**
     * @param FunctionScope $scope what the code around the value says about its variables
     *
     * @return CallSite|null the method call whose returned object the value is, such as
     *                       `$this->posts->find($id)`; null for any other value
     */
    private static function returningCall(Expr $value, FunctionScope $scope, FrameworkCalls $framework, ClassIndex $classes): ?CallSite
    {
        return $value instanceof MethodCall || $value instanceof NullsafeMethodCall || $value instanceof StaticCall ? CallSite::fromCall($value, $framework, new ScopeFetches($framework, $classes, $scope)) : null;
    }

}
