<?php

namespace FreePBX\modules\Googlecontacts\Storage;

final class ModuleConfigStore implements KeyValueStore
{
    public function __construct(private readonly object $module)
    {
    }

    public function get(string $key): mixed
    {
        $value = $this->module->getConfig($key);

        return $value === false ? null : $value;
    }

    public function set(string $key, mixed $value): void
    {
        $this->module->setConfig($key, $value);
    }
}
