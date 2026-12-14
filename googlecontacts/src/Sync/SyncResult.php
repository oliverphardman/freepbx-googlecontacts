<?php

namespace FreePBX\modules\Googlecontacts\Sync;

final class SyncResult
{
    public function __construct(
        public readonly int $added,
        public readonly int $updated,
        public readonly int $removed,
    ) {
    }

    public function changed(): bool
    {
        return $this->added + $this->updated + $this->removed > 0;
    }
}
