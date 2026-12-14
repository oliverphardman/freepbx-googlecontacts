<?php

namespace FreePBX\modules\Googlecontacts\Sync;

use PDO;
use Throwable;

final class PdoTransaction implements Transaction
{
    public function __construct(private readonly PDO $database)
    {
    }

    public function run(callable $work): mixed
    {
        $this->database->beginTransaction();
        try {
            $result = $work();
            $this->database->commit();

            return $result;
        } catch (Throwable $error) {
            $this->database->rollBack();
            throw $error;
        }
    }
}
