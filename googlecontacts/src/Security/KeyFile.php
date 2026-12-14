<?php

namespace FreePBX\modules\Googlecontacts\Security;

use FreePBX\modules\Googlecontacts\SyncException;

final class KeyFile
{
    public function __construct(private readonly string $path)
    {
    }

    public function key(): string
    {
        if (!is_file($this->path)) {
            $this->create();
        }
        $key = (string) file_get_contents($this->path);
        if (strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new SyncException("The key file $this->path is damaged.");
        }

        return $key;
    }

    private function create(): void
    {
        $mask = umask(0077);
        try {
            $handle = @fopen($this->path, 'x');
        } finally {
            umask($mask);
        }
        if ($handle === false) {
            if (is_file($this->path)) {
                return;
            }
            throw new SyncException("Cannot create the key file $this->path.");
        }
        fwrite($handle, sodium_crypto_secretbox_keygen());
        fclose($handle);
    }
}
