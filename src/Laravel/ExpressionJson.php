<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\Ast;
use Nexus\Php\ClassIndex;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\Cast;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Empty_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Instanceof_;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\UnaryMinus;
use PhpParser\Node\Expr\UnaryPlus;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar;

/**
 * Tells the JSON of what an expression gives by its own form, whatever the variables and the
 * attributes it reads hold: a literal, a class name, a cast, an operator, a call of a
 * function of PHP or of a disk of the `Storage` facade, a date the code makes, and a property
 * of a case of an enum the code names.
 */
final readonly class ExpressionJson
{
    /**
     * The JSON type of what a literal, a cast and an operator give, by the class of the node.
     */
    private const array SCALARS = [
        Scalar\String_::class => ScalarValue::String,
        Scalar\InterpolatedString::class => ScalarValue::String,
        Scalar\Int_::class => ScalarValue::Integer,
        Scalar\Float_::class => ScalarValue::Number,
        Cast\String_::class => ScalarValue::String,
        Cast\Int_::class => ScalarValue::Integer,
        Cast\Double::class => ScalarValue::Number,
        Cast\Bool_::class => ScalarValue::Boolean,
        BinaryOp\Concat::class => ScalarValue::String,
        BinaryOp\Plus::class => ScalarValue::Number,
        BinaryOp\Minus::class => ScalarValue::Number,
        BinaryOp\Mul::class => ScalarValue::Number,
        BinaryOp\Div::class => ScalarValue::Number,
        BinaryOp\Pow::class => ScalarValue::Number,
        UnaryMinus::class => ScalarValue::Number,
        UnaryPlus::class => ScalarValue::Number,
        BinaryOp\Mod::class => ScalarValue::Integer,
        BinaryOp\Spaceship::class => ScalarValue::Integer,
        BinaryOp\BitwiseAnd::class => ScalarValue::Integer,
        BinaryOp\BitwiseOr::class => ScalarValue::Integer,
        BinaryOp\BitwiseXor::class => ScalarValue::Integer,
        BinaryOp\ShiftLeft::class => ScalarValue::Integer,
        BinaryOp\ShiftRight::class => ScalarValue::Integer,
        BinaryOp\BooleanAnd::class => ScalarValue::Boolean,
        BinaryOp\BooleanOr::class => ScalarValue::Boolean,
        BinaryOp\LogicalAnd::class => ScalarValue::Boolean,
        BinaryOp\LogicalOr::class => ScalarValue::Boolean,
        BinaryOp\LogicalXor::class => ScalarValue::Boolean,
        BinaryOp\Equal::class => ScalarValue::Boolean,
        BinaryOp\NotEqual::class => ScalarValue::Boolean,
        BinaryOp\Identical::class => ScalarValue::Boolean,
        BinaryOp\NotIdentical::class => ScalarValue::Boolean,
        BinaryOp\Smaller::class => ScalarValue::Boolean,
        BinaryOp\SmallerOrEqual::class => ScalarValue::Boolean,
        BinaryOp\Greater::class => ScalarValue::Boolean,
        BinaryOp\GreaterOrEqual::class => ScalarValue::Boolean,
        BooleanNot::class => ScalarValue::Boolean,
        Instanceof_::class => ScalarValue::Boolean,
        Isset_::class => ScalarValue::Boolean,
        Empty_::class => ScalarValue::Boolean,
    ];

    /**
     * @param FunctionJson $functions tells the JSON of what a function of PHP gives
     * @param EnumMembers $enums tells the JSON the properties of a case of an enum give
     * @param StorageJson $storage tells the JSON of what a method of a disk gives
     * @param DateJson $dates tells the JSON of a date the code makes and of its members
     */
    public function __construct(
        private FunctionJson $functions,
        private EnumMembers $enums,
        private StorageJson $storage,
        private DateJson $dates,
    ) {}

    /**
     * @return FieldValue the JSON of what the expression gives; unknown where its form does
     *                    not tell
     */
    public function of(ClassIndex $classes, Expr $expression): FieldValue
    {
        return match (true) {
            Ast::isNull($expression) => ScalarValue::Null,
            Ast::bool($expression) !== null => ScalarValue::Boolean,
            Ast::className($expression) !== null => ScalarValue::String,
            default => self::SCALARS[$expression::class]
                ?? $this->caseMember($classes, $expression)
                ?? $this->storage->of($expression)
                ?? $this->dates->of($expression)
                ?? ($expression instanceof FuncCall ? $this->functions->of($classes, $expression) : new UnknownValue()),
        };
    }

    /**
     * @return ScalarValue|null what the property of a case the code names gives, as in
     *                          `PostStatus::Draft->value`, by the enum of the project that
     *                          declares the case; null for any other expression
     */
    private function caseMember(ClassIndex $classes, Expr $expression): ?ScalarValue
    {
        $isFetch = $expression instanceof PropertyFetch || $expression instanceof NullsafePropertyFetch;
        $case = $isFetch && $expression->var instanceof ClassConstFetch ? $expression->var : null;
        $enum = $case?->class instanceof Name ? $case->class->toString() : null;

        if (! $isFetch || ! $expression->name instanceof Identifier || $enum === null || ! $classes->isEnum($enum)) {
            return null;
        }

        return $this->enums->json($expression->name->toString(), $classes->enumBacking($enum));
    }
}
