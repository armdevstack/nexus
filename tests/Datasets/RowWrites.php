<?php

declare(strict_types=1);

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;

/**
 * Calls of Eloquent, each as what it is made on, the method, and the call itself, made with
 * the post of id 1, which has one comment, and the connection, whose query log a call that
 * needs rows prepared first empties before the call that counts. The conformance test runs
 * each on a real database and holds what it writes against RowWrites. PHP refuses a static
 * call of a method of the model, such as `Post::update()`, so there is none to run.
 *
 * @return array<string, array{string, string, Closure(Model, Connection): mixed}>
 */
function rowWriteCases(): array
{
    $comment = static fn(Model $post): Model => $post->comments()->getRelated()->newInstance();
    $trashed = static function (Model $post, Connection $db): void {
        $post->delete();
        $db->flushQueryLog();
    };

    return [
        // On a model.
        'save()' => ['instance', 'save', static fn(Model $post): mixed => $post->setAttribute('title', 'New')->save()],
        'saveOrFail()' => ['instance', 'saveOrFail', static fn(Model $post): mixed => $post->setAttribute('title', 'New')->saveOrFail()],
        'saveQuietly()' => ['instance', 'saveQuietly', static fn(Model $post): mixed => $post->setAttribute('title', 'New')->saveQuietly()],
        'push()' => ['instance', 'push', static fn(Model $post): mixed => $post->setAttribute('title', 'New')->push()],
        'pushQuietly()' => ['instance', 'pushQuietly', static fn(Model $post): mixed => $post->setAttribute('title', 'New')->pushQuietly()],
        'update()' => ['instance', 'update', static fn(Model $post): mixed => $post->update(['title' => 'New'])],
        'updateOrFail()' => ['instance', 'updateOrFail', static fn(Model $post): mixed => $post->updateOrFail(['title' => 'New'])],
        'updateQuietly()' => ['instance', 'updateQuietly', static fn(Model $post): mixed => $post->updateQuietly(['title' => 'New'])],
        'touch()' => ['instance', 'touch', static fn(Model $post): mixed => $post->touch()],
        'touchQuietly()' => ['instance', 'touchQuietly', static fn(Model $post): mixed => $post->touchQuietly()],
        'increment()' => ['instance', 'increment', static fn(Model $post): mixed => $post->increment('views')],
        'decrement()' => ['instance', 'decrement', static fn(Model $post): mixed => $post->decrement('views')],
        'incrementQuietly()' => ['instance', 'incrementQuietly', static fn(Model $post): mixed => $post->incrementQuietly('views')],
        'decrementQuietly()' => ['instance', 'decrementQuietly', static fn(Model $post): mixed => $post->decrementQuietly('views')],
        'incrementEach() of a model' => ['instance', 'incrementEach', static fn(Model $post): mixed => $post->incrementEach(['views' => 1])],
        'delete()' => ['instance', 'delete', static fn(Model $post): mixed => $post->delete()],
        'deleteOrFail()' => ['instance', 'deleteOrFail', static fn(Model $post): mixed => $post->deleteOrFail()],
        'deleteQuietly()' => ['instance', 'deleteQuietly', static fn(Model $post): mixed => $post->deleteQuietly()],
        'forceDelete()' => ['instance', 'forceDelete', static fn(Model $post): mixed => $post->forceDelete()],
        'forceDeleteQuietly()' => ['instance', 'forceDeleteQuietly', static fn(Model $post): mixed => $post->forceDeleteQuietly()],
        'restore()' => ['instance', 'restore', static fn(Model $post, Connection $db): mixed => [$trashed($post, $db), $post->restore()]],
        'restoreQuietly()' => ['instance', 'restoreQuietly', static fn(Model $post, Connection $db): mixed => [$trashed($post, $db), $post->restoreQuietly()]],
        'create() of a model' => ['instance', 'create', static fn(Model $post): mixed => $post->create(['title' => 'Other'])],
        'destroy() of a model' => ['instance', 'destroy', static fn(Model $post): mixed => $post->destroy(1)],
        // On a model, writing nothing.
        'fill()' => ['instance', 'fill', static fn(Model $post): mixed => $post->fill(['title' => 'New'])],
        'fresh()' => ['instance', 'fresh', static fn(Model $post): mixed => $post->fresh()],
        'refresh()' => ['instance', 'refresh', static fn(Model $post): mixed => $post->refresh()],
        'replicate()' => ['instance', 'replicate', static fn(Model $post): mixed => $post->replicate()],
        'load()' => ['instance', 'load', static fn(Model $post): mixed => $post->load('comments')],
        'toArray()' => ['instance', 'toArray', static fn(Model $post): mixed => $post->toArray()],
        // On the model class.
        'Post::create()' => ['class', 'create', static fn(Model $post): mixed => $post::create(['title' => 'Other'])],
        'Post::forceCreate()' => ['class', 'forceCreate', static fn(Model $post): mixed => $post::forceCreate(['title' => 'Other'])],
        'Post::createQuietly()' => ['class', 'createQuietly', static fn(Model $post): mixed => $post::createQuietly(['title' => 'Other'])],
        'Post::forceCreateQuietly()' => ['class', 'forceCreateQuietly', static fn(Model $post): mixed => $post::forceCreateQuietly(['title' => 'Other'])],
        'Post::firstOrCreate()' => ['class', 'firstOrCreate', static fn(Model $post): mixed => $post::firstOrCreate(['title' => 'Other'])],
        'Post::createOrFirst()' => ['class', 'createOrFirst', static fn(Model $post): mixed => $post::createOrFirst(['title' => 'Other'])],
        'Post::updateOrCreate()' => ['class', 'updateOrCreate', static fn(Model $post): mixed => $post::updateOrCreate(['title' => 'Other'], ['views' => 2])],
        'Post::incrementOrCreate()' => ['class', 'incrementOrCreate', static fn(Model $post): mixed => $post::incrementOrCreate(['title' => 'Other'], 'views')],
        'Post::destroy()' => ['class', 'destroy', static fn(Model $post): mixed => $post::destroy(1)],
        'Post::forceDestroy()' => ['class', 'forceDestroy', static fn(Model $post): mixed => $post::forceDestroy(1)],
        'Post::insert()' => ['class', 'insert', static fn(Model $post): mixed => $post::insert(['title' => 'Other'])],
        'Post::insertOrIgnore()' => ['class', 'insertOrIgnore', static fn(Model $post): mixed => $post::insertOrIgnore(['title' => 'Other'])],
        'Post::insertGetId()' => ['class', 'insertGetId', static fn(Model $post): mixed => $post::insertGetId(['title' => 'Other'])],
        'Post::insertUsing()' => ['class', 'insertUsing', static fn(Model $post): mixed => $post::insertUsing(['title'], $post::query()->select('title'))],
        'Post::insertOrIgnoreUsing()' => ['class', 'insertOrIgnoreUsing', static fn(Model $post): mixed => $post::insertOrIgnoreUsing(['title'], $post::query()->select('title'))],
        'Post::upsert()' => ['class', 'upsert', static fn(Model $post): mixed => $post::upsert([['id' => 1, 'title' => 'New']], ['id'], ['title'])],
        'Post::updateOrInsert()' => ['class', 'updateOrInsert', static fn(Model $post): mixed => $post::updateOrInsert(['title' => 'Other'], ['views' => 2])],
        'Post::truncate()' => ['class', 'truncate', static fn(Model $post): mixed => $post::truncate()],
        'Post::increment()' => ['class', 'increment', static fn(Model $post): mixed => $post::increment('views')],
        'Post::decrement()' => ['class', 'decrement', static fn(Model $post): mixed => $post::decrement('views')],
        'Post::incrementEach()' => ['class', 'incrementEach', static fn(Model $post): mixed => $post::incrementEach(['views' => 1])],
        'Post::decrementEach()' => ['class', 'decrementEach', static fn(Model $post): mixed => $post::decrementEach(['views' => 1])],
        // On the model class, writing nothing.
        'Post::find()' => ['class', 'find', static fn(Model $post): mixed => $post::find(1)],
        'Post::all()' => ['class', 'all', static fn(Model $post): mixed => $post::all()],
        'Post::count()' => ['class', 'count', static fn(Model $post): mixed => $post::count()],
        // On a query.
        'a query, create()' => ['query', 'create', static fn(Model $post): mixed => $post::query()->create(['title' => 'Other'])],
        'a query, firstOrCreate()' => ['query', 'firstOrCreate', static fn(Model $post): mixed => $post::where('views', 0)->firstOrCreate(['title' => 'Other'])],
        'a query, updateOrCreate()' => ['query', 'updateOrCreate', static fn(Model $post): mixed => $post::query()->updateOrCreate(['title' => 'Other'], ['views' => 2])],
        'a query, update()' => ['query', 'update', static fn(Model $post): mixed => $post::where('id', 1)->update(['title' => 'New'])],
        'a query, delete()' => ['query', 'delete', static fn(Model $post): mixed => $post::where('id', 1)->delete()],
        'a query, forceDelete()' => ['query', 'forceDelete', static fn(Model $post): mixed => $post::where('id', 1)->forceDelete()],
        'a query, restore()' => ['query', 'restore', static fn(Model $post, Connection $db): mixed => [$trashed($post, $db), $post::withTrashed()->restore()]],
        'a query, touch()' => ['query', 'touch', static fn(Model $post): mixed => $post::where('id', 1)->touch()],
        'a query, increment()' => ['query', 'increment', static fn(Model $post): mixed => $post::where('id', 1)->increment('views')],
        'a query, decrement()' => ['query', 'decrement', static fn(Model $post): mixed => $post::where('id', 1)->decrement('views')],
        'a query, incrementEach()' => ['query', 'incrementEach', static fn(Model $post): mixed => $post::where('id', 1)->incrementEach(['views' => 1])],
        'a query, decrementEach()' => ['query', 'decrementEach', static fn(Model $post): mixed => $post::where('id', 1)->decrementEach(['views' => 1])],
        'a query, insert()' => ['query', 'insert', static fn(Model $post): mixed => $post::query()->insert(['title' => 'Other'])],
        'a query, upsert()' => ['query', 'upsert', static fn(Model $post): mixed => $post::query()->upsert([['id' => 1, 'title' => 'New']], ['id'], ['title'])],
        'a query, updateOrInsert()' => ['query', 'updateOrInsert', static fn(Model $post): mixed => $post::query()->updateOrInsert(['title' => 'Other'], ['views' => 2])],
        'a query, truncate()' => ['query', 'truncate', static fn(Model $post): mixed => $post::query()->truncate()],
        // On a relation.
        'a relation, create()' => ['query', 'create', static fn(Model $post): mixed => $post->comments()->create(['body' => 'New'])],
        'a relation, createQuietly()' => ['query', 'createQuietly', static fn(Model $post): mixed => $post->comments()->createQuietly(['body' => 'New'])],
        'a relation, forceCreate()' => ['query', 'forceCreate', static fn(Model $post): mixed => $post->comments()->forceCreate(['body' => 'New'])],
        'a relation, forceCreateQuietly()' => ['query', 'forceCreateQuietly', static fn(Model $post): mixed => $post->comments()->forceCreateQuietly(['body' => 'New'])],
        'a relation, createMany()' => ['query', 'createMany', static fn(Model $post): mixed => $post->comments()->createMany([['body' => 'New']])],
        'a relation, createManyQuietly()' => ['query', 'createManyQuietly', static fn(Model $post): mixed => $post->comments()->createManyQuietly([['body' => 'New']])],
        'a relation, forceCreateMany()' => ['query', 'forceCreateMany', static fn(Model $post): mixed => $post->comments()->forceCreateMany([['body' => 'New']])],
        'a relation, forceCreateManyQuietly()' => ['query', 'forceCreateManyQuietly', static fn(Model $post): mixed => $post->comments()->forceCreateManyQuietly([['body' => 'New']])],
        'a relation, save()' => ['query', 'save', static fn(Model $post): mixed => $post->comments()->save($comment($post))],
        'a relation, saveQuietly()' => ['query', 'saveQuietly', static fn(Model $post): mixed => $post->comments()->saveQuietly($comment($post))],
        'a relation, saveMany()' => ['query', 'saveMany', static fn(Model $post): mixed => $post->comments()->saveMany([$comment($post)])],
        'a relation, saveManyQuietly()' => ['query', 'saveManyQuietly', static fn(Model $post): mixed => $post->comments()->saveManyQuietly([$comment($post)])],
        'a relation, update()' => ['query', 'update', static fn(Model $post): mixed => $post->comments()->update(['body' => 'New'])],
        'a relation, delete()' => ['query', 'delete', static fn(Model $post): mixed => $post->comments()->delete()],
        // On a query or a relation, writing nothing.
        'a query, get()' => ['query', 'get', static fn(Model $post): mixed => $post::where('id', 1)->get()],
        'a query, first()' => ['query', 'first', static fn(Model $post): mixed => $post::query()->first()],
        'a query, exists()' => ['query', 'exists', static fn(Model $post): mixed => $post::query()->exists()],
        'a query, pluck()' => ['query', 'pluck', static fn(Model $post): mixed => $post::query()->pluck('title')],
        'a relation, get()' => ['query', 'get', static fn(Model $post): mixed => $post->comments()->get()],
        'a relation, make()' => ['query', 'make', static fn(Model $post): mixed => $post->comments()->make(['body' => 'New'])],
    ];
}

dataset('row writes', rowWriteCases(...));
