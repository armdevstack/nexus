<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Diagnostics\Doubt;
use Nexus\Graph\SourceLocation;
use Nexus\Php\ClassIndex;

/**
 * Reads the keys Eloquent joins the relations of a model by, as Model::belongsTo(), hasOne()
 * and hasMany() name them when a method of the model returns one, such as `user_id`, which
 * `return $this->belongsTo(User::class);` in Post::user() reads from a post: the column of each
 * key, the model whose table holds it, and whether Eloquent reads it from a model it loaded or
 * names it in the query of the relation. The keys of other relations, such as belongsToMany()
 * and the morph relations, are not read, nor those of a relation whose model is named at
 * runtime.
 */
final readonly class RelationKeys
{
    /**
     * The relation methods whose keys Nexus reads, lowercase, each with the methods of Model
     * that decide all its keys: a model whose class or a trait or parent of the project
     * declares one of them may join the relation by other keys.
     */
    private const array RELATIONS = [
        'belongsto' => ['belongsTo', 'newBelongsTo', 'newRelatedInstance'],
        'hasone' => ['hasOne', 'newHasOne', 'newRelatedInstance'],
        'hasmany' => ['hasMany', 'newHasMany', 'newRelatedInstance'],
    ];

    /**
     * @param Eloquent $eloquent tells the key name of a model
     * @param Naming $naming writes a name in snake case, as Str::snake() does, and the foreign
     *                       key of a model, as Model::getForeignKey() does
     */
    public function __construct(
        private Eloquent $eloquent,
        private Naming $naming,
    ) {}

    /**
     * @param string $model a model of the project, fully qualified
     *
     * @return list<RelationKey> the keys of each relation of the model Nexus reads the keys of,
     *                           relation by relation in the order of the model's methods
     */
    public function of(ClassIndex $classes, string $model): array
    {
        $keys = [];

        foreach ($classes->methodsOf($model) as $method) {
            $relation = $this->relation($classes, $model, $method);

            if ($relation !== null) {
                array_push($keys, ...$this->keys($classes, $relation));
            }
        }

        return $keys;
    }

    /**
     * The relation the method returns, when it is one whose keys Nexus reads. `self` names the
     * class whose body or trait declares the method, `static` the model.
     */
    private function relation(ClassIndex $classes, string $model, string $method): ?RelationCall
    {
        $composed = $classes->composedMethod($model, $method);
        $call = $composed === null ? null : $composed->part->returnedCalls[strtolower($composed->name)] ?? null;

        if ($composed === null || $call?->class === null || ! isset(self::RELATIONS[strtolower($call->method)])) {
            return null;
        }

        $related = match (strtolower($call->class)) {
            'self' => $classes->owningClass($model, $composed->part)->name,
            'static' => $model,
            default => $classes->find($call->class)->name ?? $call->class,
        };

        return new RelationCall($model, $method, $composed->location(), $related, $call);
    }

    /**
     * @return list<RelationKey>
     */
    private function keys(ClassIndex $classes, RelationCall $relation): array
    {
        $kind = strtolower($relation->call->method);
        $overridden = $this->overridden($classes, $relation, self::RELATIONS[$kind] ?? []);

        return $kind === 'belongsto'
            ? $this->belongsTo($classes, $relation, $overridden)
            : $this->hasOneOrMany($classes, $relation, $overridden);
    }

    /**
     * Model::belongsTo(): the foreign key, which Eloquent reads from the model, is the name of
     * the relation in snake case and the key name of the related model, unless the call passes
     * one other than null; the owner key, which it names in the query of the related model, is
     * that key name, unless the call passes one PHP does not take for false. The name of the
     * relation is the one the call passes, else what guessBelongsToRelation() gives: the name
     * the model has the method under.
     *
     * @param Doubt|null $overridden why every key may be another, as overridden() tells it
     *
     * @return list<RelationKey>
     */
    private function belongsTo(ClassIndex $classes, RelationCall $relation, ?Doubt $overridden): array
    {
        $relatedKey = $this->keyName($classes, $relation->related, $relation->location);
        $name = $relation->passed(3, 'relation', 'relation name')
            ?? $this->overridden($classes, $relation, ['guessBelongsToRelation'])
            ?? $relation->method;
        $foreign = $relation->passed(1, 'foreignKey', RelationKeyKind::Foreign->value) ?? $this->joined($name, $relatedKey);
        $owner = self::filled($relation->passed(2, 'ownerKey', RelationKeyKind::Owner->value)) ?? $relatedKey;

        return [
            $relation->key(RelationKeyKind::Foreign, $overridden ?? $foreign, $relation->model, AttributeAccess::Read),
            $relation->key(RelationKeyKind::Owner, $overridden ?? $owner, $relation->related, AttributeAccess::Query),
        ];
    }

    /**
     * Model::hasOne() and hasMany(): the foreign key, which Eloquent names in the query of the
     * related model, is getForeignKey() of the model, its class name in snake case and its key
     * name; the local key, which it reads from the model, is that key name; each unless the
     * call passes one PHP does not take for false.
     *
     * @param Doubt|null $overridden why every key may be another, as overridden() tells it
     *
     * @return list<RelationKey>
     */
    private function hasOneOrMany(ClassIndex $classes, RelationCall $relation, ?Doubt $overridden): array
    {
        $key = $this->keyName($classes, $relation->model, $relation->location);
        $foreign = self::filled($relation->passed(1, 'foreignKey', RelationKeyKind::Foreign->value))
            ?? $this->overridden($classes, $relation, ['getForeignKey'])
            ?? ($key instanceof Doubt ? $key : $this->naming->foreignKeyForModel($relation->model, $key));
        $local = self::filled($relation->passed(2, 'localKey', RelationKeyKind::Local->value)) ?? $key;

        return [
            $relation->key(RelationKeyKind::Foreign, $overridden ?? $foreign, $relation->related, AttributeAccess::Query),
            $relation->key(RelationKeyKind::Local, $overridden ?? $local, $relation->model, AttributeAccess::Read),
        ];
    }

    /**
     * Why the relation may join by other keys: the model, or a class or trait of the project it
     * extends or uses, declares a method of Model that decides them.
     *
     * @param list<string> $methods the methods of Model that decide the keys
     */
    private function overridden(ClassIndex $classes, RelationCall $relation, array $methods): ?Doubt
    {
        foreach ($methods as $method) {
            $composed = $classes->composedMethod($relation->model, $method);

            if ($composed !== null) {
                return new Doubt(
                    "{$composed->part->name}::{$composed->name}() may change the keys {$relation->model}::{$relation->method}() joins by, which Nexus does not follow.",
                    $composed->location(),
                );
            }
        }

        return null;
    }

    /**
     * Model::getKeyName() of the model, or why Nexus cannot tell it.
     *
     * @param SourceLocation|null $at the relation that needs it, where a model outside the
     *                                project is reported
     */
    private function keyName(ClassIndex $classes, string $model, ?SourceLocation $at): string|Doubt
    {
        if ($classes->find($model) === null) {
            return new Doubt("Nexus does not read {$model}, a class outside the project, so it cannot tell its key name.", $at);
        }

        return $this->eloquent->keyNameDoubt($classes, $model) ?? $this->eloquent->keyName($classes, $model);
    }

    /**
     * Str::snake() of the name and the key, joined by `_`, or why Nexus cannot tell one of them.
     */
    private function joined(string|Doubt $name, string|Doubt $key): string|Doubt
    {
        return match (true) {
            $name instanceof Doubt => $name,
            $key instanceof Doubt => $key,
            default => $this->naming->snake($name) . '_' . $key,
        };
    }

    /**
     * What `$passed ?: $default` keeps of the string a call passes: nothing of one PHP takes
     * for false.
     */
    private static function filled(string|Doubt|null $passed): string|Doubt|null
    {
        return $passed === '' || $passed === '0' ? null : $passed;
    }
}
