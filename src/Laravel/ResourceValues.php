<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Diagnostics\Doubt;
use Nexus\Php\ArrayEntry;
use Nexus\Php\Ast;
use Nexus\Php\BuiltArray;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\ClosureUse;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\MatchArm;
use PhpParser\Node\Name;
use PhpParser\Node\Param;

/**
 * Reads what an API resource gives the fields of its JSON, as `JsonResource::resolve()` turns
 * the array `toArray()` returns into it: `filter()` merges in what `merge()`, `mergeWhen()`,
 * `mergeUnless()` and `attributes()` give, and leaves out a field whose value is missing, as
 * `when()` and the other conditional methods give one when they have no default, and as a
 * resource that wraps one is; it does the same inside an array a field holds. A value is read
 * as far as the source tells it: an attribute of the model the resource wraps, a member of
 * one, a resource, a scalar the code writes, casts to or computes, an array, one of the values
 * a condition picks, what a variable the scope knows holds, what a method the
 * resource declares returns, or the list a chain of collection methods gives of the models a
 * relation loads.
 */
final readonly class ResourceValues
{
    /**
     * The static methods of a resource class that create resources of what they are given,
     * lowercase => whether they create a collection of them.
     */
    private const array FACTORIES = ['make' => false, 'collection' => true];

    /**
     * The methods of a collection that keep each element and its key, lowercase.
     */
    private const array KEEPING = ['toarray', 'all'];

    /**
     * The methods of a collection that keep each element with its key but may leave some out
     * or put them in another order, so that the keys are no longer those of a list, lowercase.
     */
    private const array REKEYING = ['filter', 'reject', 'sortby', 'sortbydesc', 'unique', 'where', 'wherein', 'wherenotin', 'wherenull', 'wherenotnull'];

    /**
     * The value `filter()` leaves out, which a conditional method may also be given as its
     * default.
     */
    private const string MISSING_VALUE = 'Illuminate\Http\Resources\MissingValue';

    /**
     * @param ResourceAttributes $attributes tells the attribute of the wrapped model an
     *                                       expression reads
     * @param ClassRoles $roles tells which classes are JSON resources
     * @param ExpressionJson $expressions tells the JSON of an expression that reads nothing of
     *                                    the resource
     * @param ResourceMethods $methods reads the methods the resource declares
     */
    public function __construct(
        private ResourceAttributes $attributes,
        private ClassRoles $roles,
        private ExpressionJson $expressions,
        private ResourceMethods $methods,
    ) {}

    /**
     * The scope where each variable holds what its expression gives, read in source order, so
     * that an expression reads the variables set before it.
     *
     * @param array<string, Expr> $variables variable => the expression it is set to, in
     *                                       source order
     */
    public function withVariables(array $variables, ResourceScope $scope): ResourceScope
    {
        foreach ($variables as $variable => $expression) {
            [$value, $missing] = $this->given($expression, $scope);
            $scope = $scope->with($variable, $value, $missing);
        }

        return $scope;
    }

    /**
     * The object the steps of an array build, as `filter()` leaves it: a field for each
     * element of a written key, which a later step of the key replaces, or may replace when it
     * may not run, and the fields of each merge in its place. A field a merge gives counts
     * only where an earlier merge leaves the name out, and never where an element of a
     * written key comes earlier. An element of any other key, or spread into the array, is a
     * doubt.
     *
     * @param list<ArrayEntry> $entries
     */
    public function object(array $entries, ResourceScope $scope): ObjectValue
    {
        // PHP keeps an element where its key first comes, also when a later step replaces it; a merge keeps its position.
        $slots = [];
        $doubt = null;

        foreach ($entries as $position => $entry) {
            $name = $entry->item->unpack ? null : Ast::string($entry->item->key);
            $slot = $name === null ? $this->merged($entry, $scope) : $this->keyed($name, $entry, $slots["field {$name}"] ?? null, $scope);

            if ($slot instanceof Doubt) {
                $doubt ??= $slot;

                continue;
            }

            $slots[$name === null ? $position : "field {$name}"] = $slot;
        }

        $object = new ObjectValue(doubt: $doubt);
        $kept = [];

        foreach ($slots as $place => $slot) {
            $object = $object->followedBy($slot->without($kept));
            // mergeData() joins the elements with `+`, so an element of a key, even a missing one, keeps its key from any later merge.
            $kept = is_string($place) ? [...$kept, ...$slot->names()] : $kept;
        }

        return $object;
    }

    /**
     * @return ObjectValue|Doubt the fields a merge without a key gives, which may all be left
     *                           out when it has a condition or its step may not run; a doubt
     *                           for an element that is no merge
     */
    private function merged(ArrayEntry $entry, ResourceScope $scope): ObjectValue|Doubt
    {
        $item = $entry->item;
        $merge = $item->key === null && ! $item->unpack ? $this->merge($item->value, $scope) : null;

        if ($merge === null) {
            return new Doubt(self::unnamed($item), $scope->location($item->getStartLine()));
        }

        [$fields, $missing] = $merge;

        return $missing || ! $entry->always ? new ObjectValue()->either($fields) : $fields;
    }

    /**
     * @return array{ObjectValue, bool}|null the fields a merge method gives, and whether a
     *                                       condition may leave them all out; null for any
     *                                       other value
     */
    private function merge(Expr $value, ResourceScope $scope): ?array
    {
        $merge = MergeMethod::tryFrom(self::laravelMethod($value, $scope) ?? '');

        if ($merge === null || ! $value instanceof MethodCall) {
            return null;
        }

        if ($merge === MergeMethod::Attributes) {
            return [$this->attributesOf($value, $scope), false];
        }

        $fields = $this->mergedArray(Ast::argument($value, ...$merge->valueParameter()), $value, $scope);
        $default = $merge->defaultParameter() === null ? null : Ast::argument($value, ...$merge->defaultParameter());

        return match (true) {
            $merge === MergeMethod::Merge => [$fields, false],
            $default === null || self::isMissingValue($default) => [$fields, true],
            default => [$fields->either($this->mergedArray($default, $value, $scope)), false],
        };
    }

    /**
     * The fields `attributes()` merges: each attribute it names, as the model's array has it,
     * which `Arr::only()` leaves out where the array lacks it, for an attribute the model hides
     * or was not loaded with.
     */
    private function attributesOf(MethodCall $call, ResourceScope $scope): ObjectValue
    {
        $names = Ast::strings(Ast::argument($call, ...MergeMethod::Attributes->valueParameter()));
        $location = $scope->location($call->getStartLine());

        if ($names === null) {
            return new ObjectValue(doubt: new Doubt('attributes() merges attributes Nexus cannot read into the JSON.', $location));
        }

        $fields = array_map(static fn(string $name): ObjectValue => new ObjectValue([new ResourceField($name, new AttributeValue($name), true, $location)]), $names);

        return array_reduce($fields, static fn(ObjectValue $object, ObjectValue $field): ObjectValue => $object->followedBy($field), new ObjectValue());
    }

    /**
     * @return ObjectValue the fields of the array a merge method is given, also as a closure
     *                     returns it; for anything else none, with a doubt
     */
    private function mergedArray(?Expr $value, MethodCall $call, ResourceScope $scope): ObjectValue
    {
        $array = self::called($value);

        return $array instanceof Array_
            ? $this->object(ArrayEntry::of($array), self::inside($value, $scope))
            : new ObjectValue(doubt: new Doubt(Ast::methodName($call) . '() merges fields Nexus cannot read into the JSON.', $scope->location($call->getStartLine())));
    }

    /**
     * @param ObjectValue|null $earlier the field of the key an earlier step gives
     *
     * @return ObjectValue the field the step gives the key, which may only be there, or have
     *                     the earlier value, when the step may not run
     */
    private function keyed(string $name, ArrayEntry $entry, ?ObjectValue $earlier, ResourceScope $scope): ObjectValue
    {
        [$value, $missing] = $this->given($entry->item->value, $scope);
        $field = new ObjectValue([new ResourceField($name, $value, $missing, $scope->location($entry->item->getStartLine()))]);

        return $entry->always ? $field : ($earlier ?? new ObjectValue())->either($field);
    }

    /**
     * @return array{FieldValue, bool} the value the expression gives a field, and whether it
     *                                 may be missing, so that `filter()` leaves the field out
     */
    private function given(Expr $expression, ResourceScope $scope): array
    {
        $conditional = ConditionalMethod::tryFrom(self::laravelMethod($expression, $scope) ?? '');
        $variable = self::variable($expression, $scope);
        $method = $this->methods->called($expression, $scope);
        $collected = $expression instanceof MethodCall || $expression instanceof NullsafeMethodCall ? $this->chained($expression, $scope) : null;

        return match (true) {
            $variable !== null => $variable,
            $method !== null => $this->returned($method, $scope),
            $conditional !== null && $expression instanceof MethodCall => $this->conditional($conditional, $expression, $scope),
            $expression instanceof New_, $expression instanceof StaticCall => $this->created($expression, $scope),
            ($expression instanceof MethodCall || $expression instanceof NullsafeMethodCall) && ResourceTransforms::collects($expression) !== null => $this->transformed($expression, $scope),
            $collected !== null => [$collected[2] ? new RelatedListValue($collected[0], $collected[1]) : new UnknownValue(), false],
            $expression instanceof Ternary => self::either(
                $expression->if === null ? self::notNull($this->given($expression->cond, $scope)) : $this->given($expression->if, $scope),
                $this->given($expression->else, $scope),
            ),
            $expression instanceof Coalesce => self::either(self::notNull($this->given($expression->left, $scope)), $this->given($expression->right, $scope)),
            $expression instanceof Match_ => self::either(...array_map(fn(MatchArm $arm): array => $this->given($arm->body, $scope), $expression->arms)),
            $expression instanceof Array_ => [$this->elements(ArrayEntry::of($expression), $scope), false],
            default => [$this->plain($expression, $scope), false],
        };
    }

    /**
     * @return array{FieldValue, bool} what a method the resource declares gives: the JSON of
     *                                 the type it declares, or, where that does not tell, what
     *                                 one of its return statements gives
     */
    private function returned(string $name, ResourceScope $scope): array
    {
        $method = $this->methods->of($name, $scope);
        $inside = $method === null ? null : $scope->entering($name, $method);

        return match (true) {
            $method === null, $inside === null => [new UnknownValue(), false],
            ! $method->declared instanceof UnknownValue => [$method->declared, false],
            default => self::either(...array_map(fn(Expr|BuiltArray|null $return): array => match (true) {
                $return === null => [ScalarValue::Null, false],
                $return instanceof BuiltArray => [$this->built($return, $inside), false],
                default => $this->given($return, $inside),
            }, $method->returns)),
        };
    }

    /**
     * The value of the array a method builds; one Nexus cannot tell where it does not follow
     * how the method builds it.
     */
    private function built(BuiltArray $built, ResourceScope $scope): FieldValue
    {
        return $built->unread === null ? $this->elements($built->entries, $this->withVariables($built->variables, $scope)) : new UnknownValue();
    }

    /**
     * @return array{FieldValue, bool} the value a conditional method gives where its
     *                                 condition holds, or its default where it fails; missing
     *                                 without a default
     */
    private function conditional(ConditionalMethod $method, MethodCall $call, ResourceScope $scope): array
    {
        $default = Ast::argument($call, ...$method->defaultParameter());
        $given = $this->conditionalValue($method, $call, $scope);

        return $default === null || self::isMissingValue($default) ? [$given[0], true] : self::either($given, $this->valueOf($default, $scope));
    }

    /**
     * @return array{FieldValue, bool} the value a conditional method gives where its
     *                                 condition holds: the value it is given, or, given none,
     *                                 the attribute, the relation or the aggregate it looks at
     */
    private function conditionalValue(ConditionalMethod $method, MethodCall $call, ResourceScope $scope): array
    {
        $value = Ast::argument($call, ...$method->valueParameter());
        $subject = Ast::argument($call, ...$method->subjectParameter());

        return match ($method) {
            ConditionalMethod::WhenNull => [ScalarValue::Null, false],
            ConditionalMethod::WhenNotNull => self::notNull($this->valueOf($value, $scope)),
            ConditionalMethod::WhenHas => $value === null ? [self::attribute($subject), false] : $this->valueOf($value, $scope, self::attribute($subject)),
            ConditionalMethod::WhenAppended => $value === null ? [self::attribute($subject), false] : $this->valueOf($value, $scope),
            ConditionalMethod::WhenLoaded => $this->loaded($value, self::attribute($subject), $scope),
            ConditionalMethod::WhenCounted => $this->loaded($value, ScalarValue::Integer, $scope),
            ConditionalMethod::WhenAggregated => $this->loaded($value, new UnknownValue(), $scope),
            ConditionalMethod::WhenExistsLoaded => $this->loaded($value, ScalarValue::Boolean, $scope),
            ConditionalMethod::Transform => $this->valueOf($value, $scope, $subject === null ? null : $this->given($subject, $scope)[0]),
            ConditionalMethod::When, ConditionalMethod::Unless, ConditionalMethod::WhenPivotLoaded, ConditionalMethod::WhenPivotLoadedAs => $this->valueOf($value, $scope),
        };
    }

    /**
     * @param FieldValue $loaded what Laravel loaded: a relation, a count, an aggregate or
     *                           whether related models exist
     *
     * @return array{FieldValue, bool} what was loaded, or what the value gives for it; given a
     *                                 value, Laravel gives null for null instead
     */
    private function loaded(?Expr $value, FieldValue $loaded, ResourceScope $scope): array
    {
        return $value === null ? [$loaded, false] : self::either($this->valueOf($value, $scope, $loaded), [ScalarValue::Null, false]);
    }

    /**
     * @param FieldValue|null $passed what Laravel passes a closure, the first parameter of
     *                                which holds it
     *
     * @return array{FieldValue, bool} what `value()` gives for the argument: what a closure
     *                                 returns, else the argument itself
     */
    private function valueOf(?Expr $value, ResourceScope $scope, ?FieldValue $passed = null): array
    {
        $returned = self::called($value);

        return $returned === null ? [new UnknownValue(), false] : $this->given($returned, self::inside($value, $scope, $passed));
    }

    /**
     * @return array{FieldValue, bool} the resource `new`, `make()` or `collection()` creates of
     *                                 a resource class, which is missing when what it wraps is
     */
    private function created(New_|StaticCall $expression, ResourceScope $scope): array
    {
        $class = $expression->class instanceof Name && ! $expression->class->isSpecialClassName() ? $expression->class->toString() : null;
        $collects = $expression instanceof StaticCall ? self::FACTORIES[strtolower(Ast::methodName($expression) ?? '')] ?? null : false;

        if ($class === null || $collects === null || ! $this->roles->isJsonResource($class, $scope->classes)) {
            return [$this->plain($expression, $scope), false];
        }

        $wrapped = Ast::argument($expression, 0, 'resource');
        [$wraps, $missing] = $wrapped === null ? [new UnknownValue(), false] : $this->given($wrapped, $scope);

        return [new ResourceValue($class, $collects, $wraps), $missing];
    }

    /**
     * @return array{FieldValue, bool} the resource `toResource()` or `toResourceCollection()`
     *                                 is given, of what it is called on; one Laravel picks is
     *                                 not told
     */
    private function transformed(MethodCall|NullsafeMethodCall $call, ResourceScope $scope): array
    {
        $class = ResourceTransforms::given($call);
        [$wraps, $missing] = $this->given($call->var, $scope);

        return [$class === null ? new UnknownValue() : new ResourceValue($class, ResourceTransforms::collects($call) === true, $wraps), $missing];
    }

    /**
     * @return array{AttributeValue, FieldValue, bool}|null what the collection method gives of
     *                                                     the chain it is called on, as
     *                                                     {@see self::collected()} tells it
     */
    private function chained(MethodCall|NullsafeMethodCall $call, ResourceScope $scope): ?array
    {
        $chain = $this->collected($call->var, $scope);
        $method = strtolower(Ast::methodName($call) ?? '');

        if ($chain === null) {
            return null;
        }

        [$relation, $items, $isList] = $chain;

        return match (true) {
            $method === 'map' => [$relation, $this->mapped(Ast::argument($call, 0, 'callback'), $items, $scope), $isList],
            $method === 'pluck' => self::plucked($call, $relation, $items),
            $method === 'values' => [$relation, $items, true],
            in_array($method, self::KEEPING, true) => [$relation, $items, $isList],
            in_array($method, self::REKEYING, true) => [$relation, $items, false],
            default => null,
        };
    }

    /**
     * @return array{AttributeValue, FieldValue, bool}|null the relation whose models a chain of
     *                                                     collection methods starts at, as
     *                                                     `$this->comments` loads them, what
     *                                                     each element of what the chain
     *                                                     gives is, and whether its keys are
     *                                                     still those of a list, which JSON
     *                                                     writes as an array: `map()` keeps
     *                                                     the keys, `pluck()` of an attribute
     *                                                     and `values()` make those of a list,
     *                                                     and a method that leaves elements
     *                                                     out or sorts them keeps theirs;
     *                                                     null for any other expression
     */
    private function collected(Expr $expression, ResourceScope $scope): ?array
    {
        $relation = $this->relation($expression, $scope);

        if ($relation !== null) {
            return [$relation, new RelatedValue($relation), true];
        }

        return $expression instanceof MethodCall || $expression instanceof NullsafeMethodCall ? $this->chained($expression, $scope) : null;
    }

    /**
     * @return AttributeValue|null the attribute of the wrapped model the expression reads, or a
     *                             variable holds, where a chain of collection methods may
     *                             start; null for any other expression
     */
    private function relation(Expr $expression, ResourceScope $scope): ?AttributeValue
    {
        $attribute = $this->attributes->read($expression, $scope->own, $scope->wrapped);
        $held = self::variable($expression, $scope)[0] ?? null;

        return match (true) {
            $attribute !== null => new AttributeValue($attribute),
            $held instanceof AttributeValue => $held,
            default => null,
        };
    }

    /**
     * What each element is after `map()`: what its closure returns, the first parameter
     * holding the element; for any other callback, a value Nexus cannot tell.
     */
    private function mapped(?Expr $callback, FieldValue $element, ResourceScope $scope): FieldValue
    {
        $returned = $callback instanceof Closure || $callback instanceof ArrowFunction ? self::called($callback) : null;

        return $returned === null ? new UnknownValue() : $this->given($returned, self::inside($callback, $scope, $element))[0];
    }

    /**
     * The value of the elements of an array: a list when none has a key, else an object.
     *
     * @param list<ArrayEntry> $entries
     */
    private function elements(array $entries, ResourceScope $scope): FieldValue
    {
        $isList = array_all($entries, fn(ArrayEntry $entry): bool => $entry->item->key === null && ! $entry->item->unpack && $this->merge($entry->item->value, $scope) === null);

        return $isList
            ? new ListValue(UnionValue::of(...array_map(fn(ArrayEntry $entry): FieldValue => $this->given($entry->item->value, $scope)[0], $entries)))
            : $this->object($entries, $scope);
    }

    /**
     * The value of an expression that is no condition, resource, array or known variable: an
     * attribute of the wrapped model, a property or a method of one, or what
     * {@see ExpressionJson} tells of any other.
     */
    private function plain(Expr $expression, ResourceScope $scope): FieldValue
    {
        $attribute = $this->attributes->read($expression, $scope->own, $scope->wrapped);

        return $attribute !== null ? new AttributeValue($attribute) : $this->member($expression, $scope) ?? $this->expressions->of($scope->classes, $expression);
    }

    /**
     * @return FieldValue|null what the property or the method the expression reads gives, of
     *                         an attribute, as in `$this->status?->value`, or of a variable
     *                         the scope knows, as in `$author->name`; null for any other
     */
    private function member(Expr $expression, ResourceScope $scope): ?FieldValue
    {
        $isCall = $expression instanceof MethodCall || $expression instanceof NullsafeMethodCall;
        $isFetch = $expression instanceof PropertyFetch || $expression instanceof NullsafePropertyFetch;
        $receiver = $isCall || $isFetch ? $this->receiver($expression->var, $scope) : null;
        $name = $isCall || $isFetch ? $expression->name : null;

        if ($receiver === null || ! $name instanceof Identifier) {
            return null;
        }

        [$value, $missing] = $receiver;
        $member = self::memberOf($value, $name->toString(), $isCall, $expression instanceof NullsafeMethodCall || $expression instanceof NullsafePropertyFetch);

        // The MissingValue a conditional method gives has no property, which PHP reads as null, and no method, which throws.
        return $missing && ! $isCall ? UnionValue::of($member, ScalarValue::Null) : $member;
    }

    /**
     * @return array{FieldValue, bool}|null what the expression holds, whose members the code
     *                                      reads: an attribute of the wrapped model, or a
     *                                      variable the scope knows, and whether it may be
     *                                      missing; null for any other expression
     */
    private function receiver(Expr $expression, ResourceScope $scope): ?array
    {
        $attribute = $this->attributes->read($expression, $scope->own, $scope->wrapped);

        return $attribute === null ? self::variable($expression, $scope) : [new AttributeValue($attribute), false];
    }

    /**
     * @return string|null the method, lowercase, that a call on `$this` runs from Laravel's
     *                     resource classes, which the project does not declare; null for any
     *                     other expression
     */
    private static function laravelMethod(Expr $expression, ResourceScope $scope): ?string
    {
        if (! $expression instanceof MethodCall || ! $expression->var instanceof Variable || $expression->var->name !== 'this') {
            return null;
        }

        $method = Ast::methodName($expression);

        return $method === null || $scope->declares($method) ? null : strtolower($method);
    }

    /**
     * @return array{FieldValue, bool}|null what the expression holds as a variable the scope
     *                                      knows, and whether it may be missing; null for any
     *                                      other expression
     */
    private static function variable(Expr $expression, ResourceScope $scope): ?array
    {
        return $expression instanceof Variable && is_string($expression->name) ? $scope->variable($expression->name) : null;
    }

    /**
     * What the property or the method of a value gives: of an attribute, its member; of a
     * related model, the attribute a property reads; of null, null, as PHP reads a property
     * with `->` and anything with `?->`, while a method called with `->` throws and gives
     * nothing; of a union, what each of its members gives; of any other value, one Nexus
     * cannot tell.
     */
    private static function memberOf(FieldValue $value, string $member, bool $isCall, bool $isNullsafe): FieldValue
    {
        $gives = static fn(FieldValue $one): bool => $one !== ScalarValue::Null || $isNullsafe || ! $isCall;

        return match (true) {
            $value instanceof AttributeValue => new MemberValue($value, $member, $isCall, $isNullsafe),
            $value instanceof RelatedValue && $value->attribute === null && ! $isCall => new RelatedValue($value->relation, $member),
            $value instanceof UnionValue => UnionValue::of(...array_map(
                static fn(FieldValue $one): FieldValue => self::memberOf($one, $member, $isCall, $isNullsafe),
                array_values(array_filter($value->members, $gives)),
            )),
            $value === ScalarValue::Null && $gives($value) => ScalarValue::Null,
            default => new UnknownValue(),
        };
    }

    /**
     * Why an element that gives no field of a written name leaves the fields in doubt.
     */
    private static function unnamed(ArrayItem $item): string
    {
        return match (true) {
            $item->unpack => 'The elements spread into the array give the JSON fields Nexus cannot name.',
            $item->key === null => 'An element without a key, which is no merge, gives the JSON a field named by its position, or makes it a list.',
            default => 'A key Nexus cannot read names a field of the JSON.',
        };
    }

    /**
     * @return Expr|null what `value()` gives for the argument: the expression a closure returns,
     *                   null when it returns more than that, else the argument itself
     */
    private static function called(?Expr $value): ?Expr
    {
        return match (true) {
            $value instanceof ArrowFunction => $value->expr,
            $value instanceof Closure => Ast::returnedAtEnd($value),
            default => $value,
        };
    }

    /**
     * @return array{AttributeValue, FieldValue, bool}|null the list `pluck()` makes of an
     *                                                     attribute of each element, as a
     *                                                     property of it reads the attribute;
     *                                                     null for a key of the list or a path
     *                                                     through each element, which Nexus
     *                                                     does not read
     */
    private static function plucked(MethodCall|NullsafeMethodCall $call, AttributeValue $relation, FieldValue $items): ?array
    {
        $attribute = Ast::string(Ast::argument($call, 0, 'value'));
        $keyed = Ast::argument($call, 1, 'key') !== null;

        return $attribute === null || $keyed || str_contains($attribute, '.') ? null : [$relation, self::memberOf($items, $attribute, false, false), true];
    }

    /**
     * @param FieldValue|null $passed what Laravel passes a closure, the first parameter of
     *                                which holds it
     *
     * @return ResourceScope the scope of what a closure returns, as
     *                       {@see ResourceScope::enclosed()} tells it, its first parameter
     *                       holding what Laravel passes; for any other value, the scope itself
     */
    private static function inside(?Expr $value, ResourceScope $scope, ?FieldValue $passed = null): ResourceScope
    {
        if (! $value instanceof Closure && ! $value instanceof ArrowFunction) {
            return $scope;
        }

        $parameters = array_values(array_map(static fn(Param $param): string => $param->var instanceof Variable && is_string($param->var->name) ? $param->var->name : '', $value->params));
        $imported = $value instanceof Closure ? array_values(array_map(static fn(ClosureUse $use): string => is_string($use->var->name) ? $use->var->name : '', $value->uses)) : null;
        $inner = $scope->enclosed($imported, $parameters);

        return $passed === null || ($parameters[0] ?? '') === '' ? $inner : $inner->with($parameters[0], $passed);
    }

    private static function attribute(?Expr $name): FieldValue
    {
        $attribute = Ast::string($name);

        return $attribute === null ? new UnknownValue() : new AttributeValue($attribute);
    }

    private static function isMissingValue(Expr $default): bool
    {
        return $default instanceof New_ && $default->class instanceof Name && ltrim($default->class->toString(), '\\') === self::MISSING_VALUE;
    }

    /**
     * @param array{FieldValue, bool} ...$given
     *
     * @return array{FieldValue, bool} one of the values, which may be missing when one of them
     *                                 may
     */
    private static function either(array ...$given): array
    {
        return [UnionValue::of(...array_column($given, 0)), array_any($given, static fn(array $one): bool => $one[1])];
    }

    /**
     * @param array{FieldValue, bool} $given
     *
     * @return array{FieldValue, bool} the value but null
     */
    private static function notNull(array $given): array
    {
        return [NotNullValue::of($given[0]), $given[1]];
    }
}
