<?php

namespace FreePBX\modules\Googlecontacts\Sync;

interface Lock
{
    public function run(callable $work): mixed;
}
