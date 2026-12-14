<?php

namespace FreePBX\modules\Googlecontacts\Sync;

interface Transaction
{
    public function run(callable $work): mixed;
}
