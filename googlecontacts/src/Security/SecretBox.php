<?php

namespace FreePBX\modules\Googlecontacts\Security;

use FreePBX\modules\Googlecontacts\SyncException;

final class SecretBox
{
    public function __construct(private readonly KeyFile $keyFile)
    {
    }

    public function seal(string $secret): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return base64_encode($nonce . sodium_crypto_secretbox($secret, $nonce, $this->keyFile->key()));
    }

    public function open(string $sealed): string
    {
        $data = (string) base64_decode($sealed, true);
        $nonce = substr($data, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $secret = strlen($nonce) === SODIUM_CRYPTO_SECRETBOX_NONCEBYTES
            ? sodium_crypto_secretbox_open(substr($data, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, $this->keyFile->key())
            : false;
        if ($secret === false) {
            throw new SyncException('A stored secret cannot be read. Save the client secret and connect the account again.');
        }

        return $secret;
    }
}
