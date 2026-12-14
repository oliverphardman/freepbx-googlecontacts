<?php

namespace FreePBX\modules\Googlecontacts\Account;

final class Account
{
    public function __construct(
        public readonly int $id,
        public readonly string $email,
        public readonly int $groupId,
        public readonly bool $ownsGroup,
        public readonly ?int $lastSync,
        public readonly ?string $lastError,
    ) {
    }
}
