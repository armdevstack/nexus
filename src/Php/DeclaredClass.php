<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Enum_;
use PhpParser\Node\Stmt\Trait_;

/**
 * What Nexus reads from the declaration of a project class, trait or enum: its methods and the
 * declared types of its properties.
 */
final readonly class DeclaredClass
{
    /**
     * @param array<string, MethodCode> $methods by lowercase method name
     * @param array<string, list<string>> $propertyTypes property => the classes its declared type allows
     */
    public function __construct(
        public ClassInfo $info,
        public array $methods = [],
        public array $propertyTypes = [],
    ) {}

    /**
     * Reads the code of each method of the declaration and the declared type of each property,
     * those promoted in the constructor included.
     *
     * @param FrameworkCalls $framework tells the objects the methods ask the framework for,
     *                                  fetch through it and hand it to run
     * @param ClassIndex $classes the classes of the project, which tell what the methods fetch
     */
    public static function fromNode(ClassInfo $info, Class_|Trait_|Enum_ $class, FrameworkCalls $framework, ClassIndex $classes): self
    {
        $methods = [];

        foreach ($class->getMethods() as $method) {
            $methods[$method->name->toLowerString()] = MethodCode::fromNode($info, $method, $framework, $classes);
        }

        $propertyTypes = [];

        foreach ($class->getProperties() as $property) {
            foreach ($property->props as $item) {
                $propertyTypes[$item->name->toString()] = Ast::typeNames($property->type);
            }
        }

        foreach ($class->getMethod('__construct')->params ?? [] as $param) {
            if ($param->isPromoted() && $param->var instanceof Variable && is_string($param->var->name)) {
                $propertyTypes[$param->var->name] = Ast::typeNames($param->type);
            }
        }

        return new self($info, $methods, $propertyTypes);
    }
}
