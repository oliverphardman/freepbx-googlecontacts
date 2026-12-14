<?php

namespace FreePBX\modules\Googlecontacts\Sync;

use FreePBX\modules\Googlecontacts\SyncException;

final class FileLock implements Lock
{
    public function __construct(private readonly string $path)
    {
    }

    public function run(callable $work): mixed
    {
        $handle = fopen($this->path, 'c');
        if ($handle === false) {
            throw new SyncException("Cannot open the lock file $this->path.");
        }
        try {
            if (!flock($handle, LOCK_EX | LOCK_NB)) {
                throw new SyncException('A sync is already running. Try again shortly.');
            }

            return $work();
        } finally {
            fclose($handle);
        }
    }
}
