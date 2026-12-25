<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\CalledOn;

/**
 * The calls that fire the events of a model, as Eloquent fires them as it writes the model:
 * `save()` fires `saving`, then `creating` and `created` for a new model or `updating` and
 * `updated` for one that exists, then `saved`; `create()` and its kin save a new model,
 * whether called on the model class, on a model or on a query of one; a relation also saves
 * the models `save()`, `saveMany()`, `createMany()` and `forceCreateMany()` are given or
 * create. A quiet variant, such as `saveQuietly()`, fires none, and neither does a mass
 * update or delete of a query, which writes rows without models. The events only a soft
 * deleting model fires, such as `trashed`, are told of every model: the observers of another
 * have no method for them.
 */
final readonly class ModelWrites
{
    private const array SAVE = ['saving', 'creating', 'created', 'updating', 'updated', 'saved'];

    private const array CREATE = ['saving', 'creating', 'created', 'saved'];

    private const array UPDATE = ['saving', 'updating', 'updated', 'saved'];

    private const array INCREMENT = ['updating', 'updated'];

    private const array DELETE = ['deleting', 'trashed', 'deleted'];

    /**
     * The methods that create a model through a query, lowercase => the events: a query of the
     * model class has them, and a relation, a model and the class forward the call to one.
     */
    private const array CREATES = [
        'create' => self::CREATE,
        'forcecreate' => self::CREATE,
        'firstorcreate' => self::CREATE,
        'createorfirst' => self::CREATE,
        'updateorcreate' => self::SAVE,
        'incrementorcreate' => self::SAVE,
    ];

    /**
     * The methods that fire events whether called on the model class or on a model, lowercase
     * => the events: those that create a model, and destroy(), which deletes each model it
     * finds and which a query does not have.
     */
    private const array ON_CLASS = self::CREATES + ['destroy' => self::DELETE];

    /**
     * The methods of a model that fire its events, lowercase => the events: those that write
     * it, and replicate(), which copies it.
     */
    private const array ON_MODEL = [
        'save' => self::SAVE,
        'saveorfail' => self::SAVE,
        'push' => self::SAVE,
        'saveorignore' => self::CREATE,
        'update' => self::UPDATE,
        'updateorfail' => self::UPDATE,
        'touch' => self::UPDATE,
        'increment' => self::INCREMENT,
        'decrement' => self::INCREMENT,
        'incrementeach' => self::INCREMENT,
        'decrementeach' => self::INCREMENT,
        'delete' => self::DELETE,
        'deleteorfail' => self::DELETE,
        'forcedelete' => ['forceDeleting', 'deleting', 'deleted', 'forceDeleted'],
        'restore' => ['restoring', 'saving', 'updating', 'updated', 'saved', 'restored'],
        'replicate' => ['replicating'],
    ];

    /**
     * The methods of a relation of a model, beside those of a query, that save models of the
     * model it relates to, lowercase => the events: `save()` and `saveMany()` save the models
     * they are given, new or not.
     */
    private const array ON_RELATION = [
        'save' => self::SAVE,
        'savemany' => self::SAVE,
        'createmany' => self::CREATE,
        'forcecreatemany' => self::CREATE,
    ];

    /**
     * @param string $method the method called, named in any case
     * @param CalledOn $on what the call is made on: of the writes, only those that create a
     *                     model and destroy() run on the model class, as PHP refuses a static
     *                     call of a method of the model and Model::__callStatic() runs any
     *                     other on a new model, which does not exist; a query runs those that
     *                     create a model, and a relation those that save the models it is
     *                     given too
     *
     * @return list<string> the events of the model the call fires, in the order Eloquent fires
     *                      them; none for a call that fires none
     */
    public function events(string $method, CalledOn $on): array
    {
        $method = strtolower($method);

        return match ($on) {
            CalledOn::ClassName => self::ON_CLASS[$method] ?? [],
            CalledOn::Instance => self::ON_CLASS[$method] ?? self::ON_MODEL[$method] ?? [],
            CalledOn::Query => self::CREATES[$method] ?? self::ON_RELATION[$method] ?? [],
        };
    }
}
