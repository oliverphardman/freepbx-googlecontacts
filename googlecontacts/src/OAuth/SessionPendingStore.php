<?php

namespace FreePBX\modules\Googlecontacts\OAuth;

final class SessionPendingStore implements PendingStore
{
    private const KEY = 'googlecontacts_authorisation';

    public function put(array $pending): void
    {
        $_SESSION[self::KEY] = $pending;
    }

    public function take(): ?array
    {
        $pending = $_SESSION[self::KEY] ?? null;
        unset($_SESSION[self::KEY]);

        return $pending;
    }
}
