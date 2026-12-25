<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\Ast;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;

/**
 * The controller methods a resource registration routes to, as ResourceRegistrar picks them:
 * its defaults, or those of an API resource, narrowed by the `only` and `except` options and
 * by the calls of the same name chained on the registration.
 */
final readonly class ResourceRoutes
{
    /**
     * ResourceRegistrar::$resourceDefaults, in its order.
     */
    private const array DEFAULTS = ['index', 'create', 'store', 'show', 'edit', 'update', 'destroy'];

    /**
     * The methods Router::apiResource() keeps.
     */
    private const array API = ['index', 'show', 'store', 'update', 'destroy'];

    /**
     * @param bool $api whether the registration is an `apiResource()`
     * @param Expr|null $options the options argument of the registration
     * @param list<MethodCall> $chained the calls chained on the registration, in order
     *
     * @return list<string>|null null when the options or the calls do not spell them out
     */
    public function methods(bool $api, ?Expr $options, array $chained): ?array
    {
        $given = $options === null ? [] : $this->options($options);

        if ($given === null) {
            return null;
        }

        $narrowed = $api ? ['only' => array_values(array_diff(self::API, $given['except'] ?? []))] : [];

        foreach ($chained as $call) {
            $name = strtolower(Ast::methodName($call) ?? '');

            if ($name !== 'only' && $name !== 'except') {
                continue;
            }

            $methods = $this->chainedMethods($call);

            if ($methods === null) {
                return null;
            }

            $given[$name] = $methods;
        }

        return $this->picked(array_merge($narrowed, $given));
    }

    /**
     * PendingResourceRegistration::only() and except() take an array, or the methods as
     * separate arguments.
     *
     * @return list<string>|null null when they are not literal strings
     */
    private function chainedMethods(MethodCall $call): ?array
    {
        $arguments = Ast::arguments($call);

        if (count($arguments) === 1) {
            return Ast::strings($arguments[0]);
        }

        $methods = [];

        foreach ($arguments as $argument) {
            $method = Ast::string($argument);

            if ($method === null) {
                return null;
            }

            $methods[] = $method;
        }

        return $methods;
    }

    /**
     * @param array<string, list<string>> $options
     *
     * @return list<string> ResourceRegistrar::getResourceMethods()
     */
    private function picked(array $options): array
    {
        $methods = isset($options['only']) ? array_intersect(self::DEFAULTS, $options['only']) : self::DEFAULTS;

        return array_values(isset($options['except']) ? array_diff($methods, $options['except']) : $methods);
    }

    /**
     * @return array<string, list<string>>|null the `only` and `except` entries; null when the
     *                                         options are not a literal array or either entry
     *                                         is not literal strings
     */
    private function options(Expr $options): ?array
    {
        if (! $options instanceof Array_) {
            return null;
        }

        $read = [];

        foreach ($options->items as $item) {
            $key = Ast::string($item->key);

            if ($key === 'only' || $key === 'except') {
                $methods = Ast::strings($item->value);

                if ($methods === null) {
                    return null;
                }

                $read[$key] = $methods;
            }
        }

        return $read;
    }
}
