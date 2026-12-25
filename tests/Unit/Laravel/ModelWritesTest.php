<?php

declare(strict_types=1);

use Nexus\Php\CalledOn;

const SAVE_EVENTS = ['saving', 'creating', 'created', 'updating', 'updated', 'saved'];
const CREATE_EVENTS = ['saving', 'creating', 'created', 'saved'];
const UPDATE_EVENTS = ['saving', 'updating', 'updated', 'saved'];
const DELETE_EVENTS = ['deleting', 'trashed', 'deleted'];

it('tells the events of a model a call fires, as Eloquent fires them', function (string $method, CalledOn $on, array $events): void {
    expect(services()->modelWrites()->events($method, $on))->toBe($events);
})->with([
    'save(), new or not' => ['save', CalledOn::Instance, SAVE_EVENTS],
    'saveOrFail(), in a transaction' => ['saveOrFail', CalledOn::Instance, SAVE_EVENTS],
    'push(), which saves the model first' => ['push', CalledOn::Instance, SAVE_EVENTS],
    'saveOrIgnore(), of a new model only' => ['saveOrIgnore', CalledOn::Instance, CREATE_EVENTS],
    'update(), of a model that exists' => ['update', CalledOn::Instance, UPDATE_EVENTS],
    'touch(), which saves' => ['touch', CalledOn::Instance, UPDATE_EVENTS],
    'increment(), which saves no other way' => ['increment', CalledOn::Instance, ['updating', 'updated']],
    'decrementEach()' => ['decrementEach', CalledOn::Instance, ['updating', 'updated']],
    'delete(), trashed for a soft deleting model' => ['delete', CalledOn::Instance, DELETE_EVENTS],
    'forceDelete(), which deletes' => ['forceDelete', CalledOn::Instance, ['forceDeleting', 'deleting', 'deleted', 'forceDeleted']],
    'restore(), which saves' => ['restore', CalledOn::Instance, ['restoring', 'saving', 'updating', 'updated', 'saved', 'restored']],
    'replicate(), which saves nothing' => ['replicate', CalledOn::Instance, ['replicating']],
    'create() on a model, forwarded to a query' => ['create', CalledOn::Instance, CREATE_EVENTS],
    'create() on the class' => ['create', CalledOn::ClassName, CREATE_EVENTS],
    'firstOrCreate(), when none is found' => ['firstOrCreate', CalledOn::ClassName, CREATE_EVENTS],
    'updateOrCreate(), creating or updating' => ['updateOrCreate', CalledOn::ClassName, SAVE_EVENTS],
    'destroy(), which deletes each model it finds' => ['destroy', CalledOn::ClassName, DELETE_EVENTS],
    'a method named in any case' => ['SAVE', CalledOn::Instance, SAVE_EVENTS],
    'a quiet variant' => ['saveQuietly', CalledOn::Instance, []],
    'update() on the class, of a new model that does not exist' => ['update', CalledOn::ClassName, []],
    'delete() on the class' => ['delete', CalledOn::ClassName, []],
    'a method that writes nothing' => ['where', CalledOn::ClassName, []],
    'create() on a query or a relation' => ['create', CalledOn::Query, CREATE_EVENTS],
    'updateOrCreate() on a query or a relation' => ['updateOrCreate', CalledOn::Query, SAVE_EVENTS],
    'save() on a relation, of the model it is given' => ['save', CalledOn::Query, SAVE_EVENTS],
    'saveMany() on a relation' => ['saveMany', CalledOn::Query, SAVE_EVENTS],
    'createMany() on a relation' => ['createMany', CalledOn::Query, CREATE_EVENTS],
    'createManyQuietly() on a relation' => ['createManyQuietly', CalledOn::Query, []],
    'createMany() on the class, which has none' => ['createMany', CalledOn::ClassName, []],
    'update() on a query, of rows without models' => ['update', CalledOn::Query, []],
    'delete() on a query, of rows without models' => ['delete', CalledOn::Query, []],
    'destroy() on a query, which has none' => ['destroy', CalledOn::Query, []],
]);
