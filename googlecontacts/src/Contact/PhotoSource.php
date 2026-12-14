<?php

namespace FreePBX\modules\Googlecontacts\Contact;

interface PhotoSource
{
    public function fetch(string $url): ?string;
}
