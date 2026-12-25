<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\ClassIndex;

/**
 * The project code Laravel runs for a request around its action, which no call in the action
 * shows: the router asks the controller for its middleware and runs the action through it,
 * and the container validates a form request before it hands it to the action.
 */
final readonly class RequestLifecycle
{
    /**
     * `ControllerDispatcher` reads middleware() of a controller that implements HasMiddleware,
     * or getMiddleware() of one that does not, and calls callAction() when it exists.
     */
    private const array CONTROLLER_METHODS = ['middleware', 'getMiddleware', 'callAction'];

    private const string FORM_REQUEST = 'illuminate\foundation\http\formrequest';

    /**
     * @return list<string> the methods of a controller the router may run for any of its actions
     */
    public function controllerMethods(): array
    {
        return self::CONTROLLER_METHODS;
    }

    /**
     * Whether the container validates an object of the class when it resolves it, running
     * authorize(), rules(), prepareForValidation() and the rest of its own methods.
     */
    public function isFormRequest(ClassIndex $classes, string $class): bool
    {
        return in_array(self::FORM_REQUEST, array_map(strtolower(...), $classes->ancestors($class)), true);
    }
}
