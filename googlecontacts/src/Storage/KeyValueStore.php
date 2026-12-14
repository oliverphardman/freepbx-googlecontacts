<?php

namespace FreePBX\modules\Googlecontacts\Storage;

interface KeyValueStore
{
    public function get(string $key): mixed;

    public function set(string $key, mixed $value): void;
}
