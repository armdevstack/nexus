<?php

declare(strict_types=1);

namespace Nexus\Php;

/**
 * Tells the class of the object the framework gives for a property a class does not declare,
 * as Eloquent loads the model a relation of a model gives for the property named after it,
 * so a call made through the property counts as made on that class.
 */
interface FrameworkProperties
{
    /**
     * @param ClassIndex $classes the classes of the project, which tell what the property gives
     * @param string $class the class of the object the property is read from
     *
     * @return list<string> the classes the one object the property gives may be, such as
     *                      `App\Models\Post` for `$comment->post`; none for a property the
     *                      framework gives no one object for, such as a collection of models
     */
    public function propertyTypes(ClassIndex $classes, string $class, string $property): array;
}
