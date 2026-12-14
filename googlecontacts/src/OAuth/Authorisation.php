<?php

namespace FreePBX\modules\Googlecontacts\OAuth;

use Closure;
use FreePBX\modules\Googlecontacts\SyncException;

final class Authorisation
{
    public function __construct(
        private readonly GoogleOAuth $oauth,
        private readonly PendingStore $pending,
        private readonly Closure $random,
        private readonly string $domain,
    ) {
    }

    public function begin(string $redirectUri): string
    {
        $state = bin2hex(($this->random)(32));
        $verifier = bin2hex(($this->random)(32));
        $this->pending->put(['state' => $state, 'verifier' => $verifier, 'redirectUri' => $redirectUri]);

        return $this->oauth->authorisationUrl($redirectUri, $state, $verifier, $this->domain);
    }

    public function complete(array $query): Grant
    {
        $pending = $this->pending->take();
        if ($pending === null || !hash_equals($pending['state'], (string) ($query['state'] ?? ''))) {
            throw new SyncException('This sign-in did not start here or has already been used. Try connecting again.');
        }
        if (isset($query['error'])) {
            throw new SyncException('Google sign-in was cancelled or refused.');
        }
        $grant = $this->oauth->exchange((string) ($query['code'] ?? ''), $pending['redirectUri'], $pending['verifier']);
        if ($this->domain !== '' && strcasecmp($grant->hostedDomain, $this->domain) !== 0) {
            throw new SyncException("Only accounts from $this->domain can be connected.");
        }

        return $grant;
    }
}
