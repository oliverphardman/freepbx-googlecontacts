<?php

namespace FreePBX\modules\Googlecontacts\Contact;

interface ContactSource
{
    /** @return list<Contact> */
    public function contacts(string $refreshToken): array;
}
