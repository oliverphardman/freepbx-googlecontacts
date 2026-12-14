<?php

namespace FreePBX\modules\Googlecontacts\Account;

interface AccountRepository
{
    /** @return list<Account> */
    public function all(): array;

    public function find(int $id): ?Account;

    public function connect(string $email, string $refreshToken): Account;

    public function refreshToken(int $id): string;

    public function assignGroup(int $id, int $groupId, bool $owned): void;

    public function recordSuccess(int $id, int $time): void;

    public function recordFailure(int $id, string $error): void;

    public function delete(int $id): void;
}
