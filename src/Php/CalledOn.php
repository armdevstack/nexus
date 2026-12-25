<?php

declare(strict_types=1);

namespace Nexus\Php;

/**
 * What a call of a method is made on: the class itself, an object of the class, or a query
 * of the objects of the class, which the framework may give to work on many of them at once.
 */
enum CalledOn: string
{
    /**
     * A static call, such as `Post::create()`.
     */
    case ClassName = 'class';

    /**
     * A call on an object, such as `$post->save()`.
     */
    case Instance = 'instance';

    /**
     * A call on a query of the objects of the class, such as
     * `Post::where(...)->firstOrCreate()`, or on a relation of a model, such as
     * `$post->comments()->create()`.
     */
    case Query = 'query';
}
