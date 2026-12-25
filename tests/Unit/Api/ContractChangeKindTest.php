<?php

declare(strict_types=1);

use Nexus\Api\ContractChangeKind;

it('tells which changes break a client and which take something away', function (ContractChangeKind $kind, bool $breaks, bool $removes): void {
    expect([$kind->breaks(), $kind->removes()])->toBe([$breaks, $removes]);
})->with([
    'a resource removed' => [ContractChangeKind::ResourceRemoved, true, true],
    'a field removed' => [ContractChangeKind::FieldRemoved, true, true],
    'a field that may be missing' => [ContractChangeKind::FieldOptional, true, false],
    'JSON a client may not take' => [ContractChangeKind::TypeChanged, true, false],
    'JSON Nexus cannot tell' => [ContractChangeKind::Untold, false, false],
    'JSON a client takes' => [ContractChangeKind::TypeNarrowed, false, false],
    'a field added' => [ContractChangeKind::FieldAdded, false, false],
    'a field the JSON could lack removed' => [ContractChangeKind::OptionalFieldRemoved, false, true],
    'a resource added' => [ContractChangeKind::ResourceAdded, false, false],
]);
