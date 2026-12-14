<?php

namespace FreePBX\modules\Googlecontacts\Contact;

final class PhoneNumber
{
    public function __construct(
        public readonly string $number,
        public readonly NumberType $type,
        public readonly bool $sms = false,
    ) {
    }
}
