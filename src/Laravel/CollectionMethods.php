<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * The methods of Laravel's collections, lowercase: those `Illuminate\Support\Collection` has,
 * its own and those it takes from `Enumerable` and its traits. Views call methods on
 * collections far more than on anything else, so a view's call on an object by one of these
 * names is taken for a call on a collection rather than on an object of the project that has
 * a method of the same name.
 */
final readonly class CollectionMethods
{
    /**
     * Each public method of `Illuminate\Support\Collection` but the magic ones, as the
     * conformance test reads them from the installed Laravel, sorted.
     */
    public const array NAMES = [
        'add', 'after', 'all', 'average', 'avg', 'before', 'chunk', 'chunkby', 'chunkwhile',
        'collapse', 'collapsewithkeys', 'collect', 'combine', 'concat', 'contains',
        'containsmanyitems', 'containsoneitem', 'containsstrict', 'count', 'countby', 'crossjoin',
        'dd', 'diff', 'diffassoc', 'diffassocusing', 'diffkeys', 'diffkeysusing', 'diffusing',
        'doesntcontain', 'doesntcontainstrict', 'dot', 'dump', 'duplicates', 'duplicatesstrict',
        'each', 'eachspread', 'empty', 'ensure', 'escapewhencastingtostring', 'every', 'except',
        'filter', 'first', 'firstorfail', 'firstwhere', 'flatmap', 'flatten', 'flip',
        'flushmacros', 'forget', 'forpage', 'fromjson', 'get', 'getcachingiterator', 'getiterator',
        'getorput', 'groupby', 'has', 'hasany', 'hasmacro', 'hasmany', 'hassole', 'implode',
        'intersect', 'intersectassoc', 'intersectassocusing', 'intersectbykeys', 'intersectusing',
        'isempty', 'isnotempty', 'join', 'jsonserialize', 'keyby', 'keys', 'last', 'lazy', 'macro',
        'make', 'map', 'mapinto', 'mapspread', 'maptodictionary', 'maptogroups', 'mapwithkeys',
        'max', 'median', 'merge', 'mergerecursive', 'min', 'mixin', 'mode', 'multiply', 'nth',
        'offsetexists', 'offsetget', 'offsetset', 'offsetunset', 'only', 'pad', 'partition',
        'percentage', 'pipe', 'pipeinto', 'pipethrough', 'pluck', 'pop', 'prepend', 'proxy',
        'pull', 'push', 'put', 'random', 'range', 'reduce', 'reduceinto', 'reducespread',
        'reducewithkeys', 'reject', 'replace', 'replacerecursive', 'reverse', 'search', 'select',
        'shift', 'shuffle', 'skip', 'skipuntil', 'skipwhile', 'slice', 'sliding', 'sole', 'some',
        'sort', 'sortby', 'sortbydesc', 'sortdesc', 'sortkeys', 'sortkeysdesc', 'sortkeysusing',
        'splice', 'split', 'splitin', 'sum', 'take', 'takeuntil', 'takewhile', 'tap', 'times',
        'toarray', 'tobase', 'tojson', 'toprettyjson', 'toresourcecollection', 'transform',
        'undot', 'union', 'unique', 'uniquestrict', 'unless', 'unlessempty', 'unlessnotempty',
        'unshift', 'unwrap', 'value', 'values', 'when', 'whenempty', 'whennotempty', 'where',
        'wherebetween', 'wherein', 'whereinstanceof', 'whereinstrict', 'wherenotbetween',
        'wherenotin', 'wherenotinstrict', 'wherenotnull', 'wherenull', 'wherestrict', 'wrap',
        'zip',
    ];

    /**
     * Whether a collection has a method of the name, without regard to case.
     */
    public static function has(string $method): bool
    {
        return in_array(strtolower($method), self::NAMES, true);
    }
}
