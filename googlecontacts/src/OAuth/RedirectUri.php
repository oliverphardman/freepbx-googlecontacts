<?php

namespace FreePBX\modules\Googlecontacts\OAuth;

use FreePBX\modules\Googlecontacts\SyncException;

final class RedirectUri
{
    private const HOST = '/^(?=[^:]*[a-z])(?:[a-z0-9-]+\.)+[a-z][a-z0-9-]*(?::\d{1,5})?$/i';

    public static function fromServer(array $server): string
    {
        $host = (string) ($server['HTTP_HOST'] ?? '');
        $https = !in_array(strtolower((string) ($server['HTTPS'] ?? '')), ['', 'off'], true);
        if (!$https || !preg_match(self::HOST, $host)) {
            throw new SyncException('Open this page over HTTPS using the PBX\'s domain name. Google does not accept IP addresses or plain HTTP.');
        }

        return "https://$host{$server['SCRIPT_NAME']}?display=googlecontacts";
    }
}
