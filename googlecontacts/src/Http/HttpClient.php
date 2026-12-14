<?php

namespace FreePBX\modules\Googlecontacts\Http;

interface HttpClient
{
    /** @param array<string, string> $headers */
    public function get(string $url, array $headers = []): HttpResponse;

    /** @param array<string, string> $fields */
    public function post(string $url, array $fields): HttpResponse;
}
