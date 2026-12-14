<?php

namespace FreePBX\modules\Googlecontacts\OAuth;

final class Grant
{
    public function __construct(
        public readonly string $email,
        public readonly string $hostedDomain,
        public readonly string $refreshToken,
    ) {
    }
}
