<?php

namespace FreePBX\modules\Googlecontacts\Sync;

interface EntryMap
{
    /** @return array<string, array{entryId: int, hash: string}> keyed by contact id */
    public function forAccount(int $accountId): array;

    public function accountOf(int $entryId): ?int;

    public function save(int $accountId, string $contactId, int $entryId, string $hash): void;

    public function forget(int $accountId, ?string $contactId = null): void;
}
