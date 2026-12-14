<?php

namespace FreePBX\modules\Googlecontacts\Contact;

interface ContactGroup
{
    /** @return array<int, string> names keyed by id */
    public function available(): array;

    public function create(string $name): int;

    public function exists(int $groupId): bool;

    /** @return list<int> */
    public function entryIds(int $groupId): array;

    public function add(int $groupId, Contact $contact, ?string $photo): int;

    public function update(int $groupId, int $entryId, Contact $contact, ?string $photo): void;

    public function remove(int $entryId): void;

    public function delete(int $groupId): void;

    public function publish(int $groupId): void;
}
