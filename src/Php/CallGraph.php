<?php

declare(strict_types=1);

namespace Nexus\Php;

/**
 * The methods a method reaches in the project's code. A call on the same object runs the
 * method PHP would pick, a method of a trait the class uses included. A call on another
 * object is followed when the code states the object's class: a typed parameter or
 * property, an inline `@var` tag, `new`, a model a query finds, the declared return type of
 * a method of the project that returns it, an enum case, a static call on a project class
 * or enum, an object asked of the service container, or a facade; an interface stands for
 * every project class and enum that implements it, and a name the container binds for every
 * class it may build. An object the code hands the framework, such as a job it dispatches,
 * leads to the methods the framework runs for it, one object away, and so does a call of a
 * method the framework declares, such as save() of a model, to what the framework runs as
 * it runs, such as the observers of the model.
 */
final class CallGraph
{
    /**
     * How many times calls are followed to another object unless asked otherwise: controller →
     * service → repository. On five large open-source applications a third step added links
     * but no action that had no model before.
     */
    public const int DEFAULT_HOPS = 2;

    /**
     * @var array<string, list<ReachedMethod>> the calls of each method read so far, by its key,
     *                                         with hops counted from that method
     */
    private array $calls = [];

    /**
     * @param ProjectCode $code the code of the project's classes for the analysis; the calls of
     *                          each method are read from it once, when a reach first passes
     *                          the method
     */
    public function __construct(
        private readonly ProjectCode $code,
    ) {}

    /**
     * @param string $type a class, an interface, an enum, or a name the service container binds
     *
     * @return list<string> the classes and enums of the project an object the service
     *                      container builds for the type can be, as {@see ProjectCode::classesOf()}
     *                      tells them
     */
    public function classesOf(string $type): array
    {
        return $this->code->classesOf($type);
    }

    /**
     * @param list<string> $methods methods of the class, such as those Laravel runs on a job
     *
     * @return list<ReachedMethod> what each of the methods reaches, as {@see reach()} tells it,
     *                             in turn
     */
    public function reachAll(string $class, array $methods): array
    {
        return array_merge(...array_map(fn(string $method): array => $this->reach($class, $method), $methods));
    }

    /**
     * @param int $maxHops how many times the calls may move to another object
     *
     * @return list<ReachedMethod> the method and every method it reaches, each once with the
     *                             fewest hops, nearest first; nothing when the project does not
     *                             declare the method
     */
    public function reach(string $class, string $method, int $maxHops = self::DEFAULT_HOPS): array
    {
        $start = $this->code->classCode($class)->method($method);
        $level = $start === null ? [] : [$start];
        $reached = [];

        for ($hops = 0; $level !== [] && $hops <= $maxHops; $hops++) {
            $next = [];

            while (($current = array_shift($level)) !== null) {
                if (isset($reached[$current->key()])) {
                    continue;
                }

                $reached[$current->key()] = $current;

                foreach ($this->callsOf($current) as $called) {
                    if ($called->hops === $hops) {
                        $level[] = $called;
                    } else {
                        $next[] = $called;
                    }
                }
            }

            $level = $next;
        }

        return array_values($reached);
    }

    /**
     * The calls a method makes of methods the project does not declare, each on the class of
     * the project it is made on, as the call graph tells the class of each object: what the
     * method asks of the framework, such as to save a model.
     *
     * @return list<FrameworkCall> a call before the call it is made on, as with
     *                             `Post::where(...)->delete()`
     */
    public function frameworkCalls(ReachedMethod $caller): array
    {
        $calls = [];

        foreach ($caller->method->calls as $call) {
            array_push($calls, ...array_filter($this->targets($call, $caller), static fn(ReachedMethod|FrameworkCall $target): bool => $target instanceof FrameworkCall));
        }

        return $calls;
    }

    /**
     * @return list<ReachedMethod>
     */
    private function callsOf(ReachedMethod $caller): array
    {
        $calls = $this->calls[$caller->key()] ??= $this->read($caller);

        return array_map(static fn(ReachedMethod $called): ReachedMethod => $called->after($caller->hops), $calls);
    }

    /**
     * @return list<ReachedMethod> with hops counted from the caller
     */
    private function read(ReachedMethod $caller): array
    {
        $called = [];

        foreach ($caller->method->calls as $call) {
            array_push($called, ...$this->calledBy($call, $caller));
        }

        foreach ($caller->method->dispatched as $handover) {
            foreach ($this->dispatchedClasses($handover->object, $caller) as $class) {
                array_push($called, ...array_map(static fn(ReachedMethod $method): ReachedMethod => $method->after(1), $this->code->dispatchedMethods($class, $handover->kind)));
            }
        }

        foreach ($this->code->returnedMethods($caller) as $method) {
            $called[] = $method->after(1);
        }

        return $called;
    }

    /**
     * @return list<ReachedMethod> what the call runs, with hops counted from the caller: the
     *                             method of the project it calls, on each class the object
     *                             can be; for a method the project does not declare there,
     *                             what the framework runs as it runs its own, such as the
     *                             observers of a model the call saves
     */
    private function calledBy(CallSite $call, ReachedMethod $caller): array
    {
        $called = [];

        foreach ($this->targets($call, $caller) as $target) {
            array_push($called, ...($target instanceof FrameworkCall ? $this->runsOnCall($target->class, $target->method, $target->on) : [$target]));
        }

        return $called;
    }

    /**
     * @return list<ReachedMethod|FrameworkCall> what the call is a call of: the method of the
     *                                           project it runs, on each class the object can
     *                                           be, or the call of a method of the framework
     *                                           on a class that does not declare it
     */
    private function targets(CallSite $call, ReachedMethod $caller): array
    {
        // A query runs no method of the model it gives; the framework runs what it runs for it.
        if ($call->isQuery) {
            return [new FrameworkCall($call->target, $call->method, CalledOn::Query, $call->line)];
        }

        $same = $this->code->classCode($caller->class)->calledOnSameObject($call, $caller);

        if ($same !== null) {
            return [$same];
        }

        // A call through `self`, `static` or `parent` from a method that runs on an object
        // runs on that object, as `parent::save()` does in a model that declares save().
        if ($call->isOnSameObject()) {
            return [new FrameworkCall($caller->class, $call->method, $call->isStatic && $caller->method->isStatic ? CalledOn::ClassName : CalledOn::Instance, $call->line)];
        }

        return array_map(
            fn(string $receiver): ReachedMethod|FrameworkCall => $this->code->classCode($receiver)->method($call->method)?->after(1)
                ?? new FrameworkCall($receiver, $call->method, $call->isStatic ? CalledOn::ClassName : CalledOn::Instance, $call->line),
            $this->receiverClasses($call, $caller),
        );
    }

    /**
     * @return list<ReachedMethod> what the framework runs as code calls its own method on the
     *                             class, on an object of it or on a query of its objects, one
     *                             hop from the caller
     */
    private function runsOnCall(string $class, string $method, CalledOn $on): array
    {
        return array_map(static fn(ReachedMethod $run): ReachedMethod => $run->after(1), $this->code->runsOnCall($class, $method, $on));
    }

    /**
     * @param string $object an object the method hands the framework, as {@see Handover}
     *                       names it
     *
     * @return list<string> the project classes the object can be, or the class as written
     *                      when the project declares none it can be, such as an event of
     *                      Laravel's own, whose listeners the project may register
     */
    private function dispatchedClasses(string $object, ReachedMethod $caller): array
    {
        // A class named is that of an object created with `new` or by a static call of the
        // class, which the service container builds no other class for.
        $types = match (true) {
            in_array(strtolower($object), ['$this', 'self', 'static'], true) => ObjectTypes::exactly([$caller->class]),
            str_starts_with($object, '$') => $this->variableTypes($caller, substr($object, 1)),
            strtolower($object) === 'parent' => ObjectTypes::unknown(),
            default => ObjectTypes::exactly([$object]),
        };

        return $this->classesOfObject($types, $this->handedClasses(...));
    }

    /**
     * @return list<string> the project classes an object of the type can be, or the type itself
     *                      when there are none
     */
    private function handedClasses(string $type): array
    {
        $classes = $this->code->classesOf($type);

        return $classes === [] ? [$type] : $classes;
    }

    /**
     * @param ReachedMethod $caller the method the call is made in
     * @param list<string> $visiting the variables of the caller whose types are being found
     *
     * @return list<string> the project classes the object the call is made on can be: the very
     *                      class of `$this`, of an enum case, of an object created with `new`
     *                      or found by a query, and of a static call; each class the service
     *                      container may build for a type a parameter or a property states, or
     *                      that it is asked for, or that the declared return type of the call
     *                      that returns the object names
     */
    private function receiverClasses(CallSite $call, ReachedMethod $caller, array $visiting = []): array
    {
        $class = $caller->class;
        $types = match (true) {
            $call->isQuery => ObjectTypes::unknown(),
            $call->constant !== null => ObjectTypes::exactly($this->caseEnum($call, $class)),
            $call->returnedBy !== null => $this->returnedTypes($call->returnedBy, $caller, $visiting),
            strtolower($call->target) === '$this' => ObjectTypes::exactly([$class]),
            str_starts_with($call->target, '$') => $this->variableTypes($caller, substr($call->target, 1), $visiting),
            $call->isOnSameObject() => ObjectTypes::unknown(),
            $call->isStatic => $this->staticReceivers($call),
            $call->isExact => ObjectTypes::exactly([$call->target]),
            default => ObjectTypes::declaredAs([$call->target]),
        };

        return $this->classesOfObject($this->propertyTypes($types, $call->properties), $this->code->classesOf(...));
    }

    /**
     * @param ObjectTypes $types the types of an object
     * @param list<string> $properties the properties read from it, in order
     *
     * @return ObjectTypes the types of the object the last of them holds, as each class the
     *                     object before it can be tells them
     */
    private function propertyTypes(ObjectTypes $types, array $properties): ObjectTypes
    {
        foreach ($properties as $property) {
            $owners = $this->classesOfObject($types, $this->code->classesOf(...));
            $types = ObjectTypes::unknown()->with(...array_map(fn(string $owner): ObjectTypes => $this->code->classCode($owner)->propertyTypes($property), $owners));
        }

        return $types;
    }

    /**
     * The types of the object a variable of the calling method holds: those the method states
     * or shows, as {@see ReachedMethod::variableTypes()} reads them, those the declared return
     * types of the calls it is assigned the result of name, and those of the properties it is
     * assigned the object of.
     *
     * @param list<string> $visiting the variables whose types are being found, which a call
     *                               made on one of them, as in `$node = $node->next()`, or a
     *                               property read from one, cannot tell
     */
    private function variableTypes(ReachedMethod $caller, string $variable, array $visiting = []): ObjectTypes
    {
        $types = $caller->variableTypes($variable);

        if (in_array($variable, $visiting, true)) {
            return $types;
        }

        $visiting[] = $variable;
        $returned = array_map(fn(CallSite $call): ObjectTypes => $this->returnedTypes($call, $caller, $visiting), $caller->method->assignedCalls[$variable] ?? []);
        $read = array_map(fn(PropertyRead $read): ObjectTypes => $this->readTypes($read, $caller, $visiting), $caller->method->assignedReads[$variable] ?? []);

        return $types->with(...$returned, ...$read);
    }

    /**
     * @param list<string> $visiting the variables of the caller whose types are being found
     *
     * @return ObjectTypes the types of the object the property holds, read from `$this` as
     *                     the very class the method runs on
     */
    private function readTypes(PropertyRead $read, ReachedMethod $caller, array $visiting): ObjectTypes
    {
        $owner = $read->variable === 'this' ? ObjectTypes::exactly([$caller->class]) : $this->variableTypes($caller, $read->variable, $visiting);

        return $this->propertyTypes($owner, $read->properties);
    }

    /**
     * @param list<string> $visiting the variables of the caller whose types are being found
     *
     * @return ObjectTypes the types of the object the call returns, as the declared return type
     *                     of each method of the project it runs names them
     */
    private function returnedTypes(CallSite $call, ReachedMethod $caller, array $visiting): ObjectTypes
    {
        return ObjectTypes::unknown()->with(...array_map(static fn(ReachedMethod $called): ObjectTypes => $called->returnedTypes(), $this->declaredMethods($call, $caller, $visiting)));
    }

    /**
     * @param list<string> $visiting the variables of the caller whose types are being found
     *
     * @return list<ReachedMethod> the methods of the project the call runs: the one on the same
     *                             object, or the one of each class the object can be
     */
    private function declaredMethods(CallSite $call, ReachedMethod $caller, array $visiting): array
    {
        $same = $this->code->classCode($caller->class)->calledOnSameObject($call, $caller);

        if ($same !== null || $call->isOnSameObject()) {
            return $same === null ? [] : [$same];
        }

        $methods = array_map(fn(string $receiver): ?ReachedMethod => $this->code->classCode($receiver)->method($call->method), $this->receiverClasses($call, $caller, $visiting));

        return array_values(array_filter($methods));
    }

    /**
     * A static call runs on the class it names, unless that is a facade without the method,
     * whose `__callStatic()` runs it on the object the service container builds for it.
     *
     * @return ObjectTypes the class the call names, as it is; or the name the facade asks the
     *                     container for
     */
    private function staticReceivers(CallSite $call): ObjectTypes
    {
        $root = $this->code->facadeRoot($call->target);

        return $root === null || $this->code->classCode($call->target)->method($call->method) !== null ? ObjectTypes::exactly([$call->target]) : ObjectTypes::declaredAs([$root]);
    }

    /**
     * @return list<string> the enum whose case the call is made on; nothing for a constant of a
     *                      class, which holds an object of a class the code does not state
     */
    private function caseEnum(CallSite $call, string $class): array
    {
        $enum = in_array(strtolower($call->target), ['self', 'static'], true) ? $class : $call->target;

        return $this->code->isEnum($enum) ? [$enum] : [];
    }

    /**
     * @param callable(string): list<string> $classesOf the classes an object of a declared type
     *                                                can be
     *
     * @return list<string> the classes of the project the object can be, each once: those it
     *                      exactly is, as the project declares them, then those of its types
     */
    private function classesOfObject(ObjectTypes $types, callable $classesOf): array
    {
        return array_values(array_unique([...array_map($this->code->declaredName(...), $types->exact), ...$this->flatMap($types->declared, $classesOf)]));
    }

    /**
     * @param list<string> $values
     * @param callable(string): list<string> $map
     *
     * @return list<string>
     */
    private function flatMap(array $values, callable $map): array
    {
        return array_merge(...array_map($map, $values));
    }
}
