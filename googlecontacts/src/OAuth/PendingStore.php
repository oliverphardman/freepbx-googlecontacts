<?php

namespace FreePBX\modules\Googlecontacts\OAuth;

interface PendingStore
{
    public function put(array $pending): void;

    public function take(): ?array;
}
