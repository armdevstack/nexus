<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\CalledOn;

/**
 * The calls that write rows of the table of a model, as Eloquent runs them: an insert, an
 * update or a delete, whether it fires the events of the model or not. A quiet variant, such
 * as `saveQuietly()`, writes as its loud one does, and so does a mass update or delete of a
 * query, which {@see ModelWrites} leaves out because it fires no event. What writes another
 * table is not told here: `attach()`, `detach()` and `sync()` write the pivot table of a
 * relation, not the table of the model it relates to.
 */
final readonly class RowWrites
{
    /**
     * The methods that create a model through a query, lowercase: a query of the model class
     * has them, and a relation, a model and the class forward the call to one.
     */
    private const array CREATES = ['create', 'forcecreate', 'createquietly', 'forcecreatequietly', 'firstorcreate', 'createorfirst', 'updateorcreate', 'incrementorcreate'];

    /**
     * The methods of a query that write rows without a model, lowercase, which the class and a
     * model forward to a query of every row.
     */
    private const array ROWS = ['insert', 'insertorignore', 'insertgetid', 'insertusing', 'insertorignoreusing', 'upsert', 'updateorinsert', 'truncate', 'incrementeach', 'decrementeach'];

    /**
     * The other methods that write whether called on the model class or on a model, lowercase:
     * destroy() deletes each model it finds, and a counter changed on no model in particular
     * is changed in every row.
     */
    private const array ON_CLASS = ['destroy', 'forcedestroy', 'increment', 'decrement', 'incrementquietly', 'decrementquietly'];

    /**
     * The methods of a model that write its row, lowercase.
     */
    private const array ON_MODEL = [
        'save', 'saveorfail', 'savequietly', 'push', 'pushquietly',
        'update', 'updateorfail', 'updatequietly', 'touch', 'touchquietly',
        'delete', 'deleteorfail', 'deletequietly', 'forcedelete', 'forcedeletequietly',
        'restore', 'restorequietly',
    ];

    /**
     * The other methods of a query, or of a relation of a model, that write the rows the query
     * finds or the models the relation is given, lowercase.
     */
    private const array ON_QUERY = [
        'update', 'delete', 'forcedelete', 'restore', 'touch', 'increment', 'decrement',
        'save', 'savemany', 'savequietly', 'savemanyquietly', 'createmany', 'forcecreatemany', 'createmanyquietly', 'forcecreatemanyquietly',
    ];

    /**
     * Whether the call writes rows of the table of the model.
     *
     * @param string $method the method called, named in any case
     * @param CalledOn $on what the call is made on: the model class, a model, or a query of
     *                     the model or a relation to it
     */
    public function writes(string $method, CalledOn $on): bool
    {
        $method = strtolower($method);
        $anywhere = in_array($method, self::CREATES, true) || in_array($method, self::ROWS, true);

        return $anywhere || match ($on) {
            CalledOn::ClassName => in_array($method, self::ON_CLASS, true),
            CalledOn::Instance => in_array($method, self::ON_CLASS, true) || in_array($method, self::ON_MODEL, true),
            CalledOn::Query => in_array($method, self::ON_QUERY, true),
        };
    }
}
