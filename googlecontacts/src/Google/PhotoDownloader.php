<?php

namespace FreePBX\modules\Googlecontacts\Google;

use FreePBX\modules\Googlecontacts\Contact\PhotoSource;
use FreePBX\modules\Googlecontacts\Http\HttpClient;
use FreePBX\modules\Googlecontacts\SyncException;

final class PhotoDownloader implements PhotoSource
{
    private const HOST = '.googleusercontent.com';

    public function __construct(private readonly HttpClient $http)
    {
    }

    public function fetch(string $url): ?string
    {
        if (!str_ends_with((string) parse_url($url, PHP_URL_HOST), self::HOST)) {
            return null;
        }
        try {
            $response = $this->http->get($url);
        } catch (SyncException) {
            return null;
        }

        return $response->status === 200 && @getimagesizefromstring($response->body) !== false
            ? $response->body
            : null;
    }
}
