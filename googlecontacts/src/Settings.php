<?php

namespace FreePBX\modules\Googlecontacts;

use FreePBX\modules\Googlecontacts\OAuth\Credentials;
use FreePBX\modules\Googlecontacts\Security\SecretBox;
use FreePBX\modules\Googlecontacts\Storage\KeyValueStore;
use InvalidArgumentException;

final class Settings
{
    public const SCHEDULES = [
        15 => '*/15 * * * *',
        60 => '7 * * * *',
        360 => '7 */6 * * *',
        1440 => '7 3 * * *',
    ];

    private const DEFAULT_INTERVAL = 60;

    private const DOMAIN = '/^(?:[a-z0-9-]+\.)+[a-z]{2,}$/';

    public function __construct(
        private readonly KeyValueStore $store,
        private readonly SecretBox $secrets,
    ) {
    }

    public function clientId(): string
    {
        return (string) $this->store->get('clientId');
    }

    public function domain(): string
    {
        return (string) $this->store->get('domain');
    }

    public function interval(): int
    {
        return (int) ($this->store->get('interval') ?? self::DEFAULT_INTERVAL);
    }

    public function smsOnMobile(): bool
    {
        return (bool) ($this->store->get('smsOnMobile') ?? true);
    }

    public function schedule(): string
    {
        return self::SCHEDULES[$this->interval()];
    }

    public function hasClientSecret(): bool
    {
        return (string) $this->store->get('clientSecret') !== '';
    }

    public function isConfigured(): bool
    {
        return $this->clientId() !== '' && $this->hasClientSecret();
    }

    public function credentials(): Credentials
    {
        if (!$this->isConfigured()) {
            throw new SyncException('Save your Google client ID and secret first.');
        }

        return new Credentials($this->clientId(), $this->secrets->open($this->store->get('clientSecret')));
    }

    public function save(string $clientId, string $clientSecret, string $domain, int $interval, bool $smsOnMobile): void
    {
        $clientId = trim($clientId);
        $clientSecret = trim($clientSecret);
        $domain = strtolower(trim($domain));
        if ($clientId !== '' && !preg_match('/^[\w.-]+\.apps\.googleusercontent\.com$/', $clientId)) {
            throw new InvalidArgumentException('The client ID should end in .apps.googleusercontent.com.');
        }
        if ($clientSecret !== '' && $clientSecret === $clientId) {
            throw new InvalidArgumentException('The client secret is the same as the client ID. Paste the secret from your OAuth client.');
        }
        if ($domain !== '' && !preg_match(self::DOMAIN, $domain)) {
            throw new InvalidArgumentException('Enter a domain such as example.com, or leave it blank.');
        }
        if (!isset(self::SCHEDULES[$interval])) {
            throw new InvalidArgumentException('Choose one of the listed sync intervals.');
        }
        $this->store->set('clientId', $clientId);
        $this->store->set('domain', $domain);
        $this->store->set('interval', $interval);
        $this->store->set('smsOnMobile', (int) $smsOnMobile);
        if ($clientSecret !== '') {
            $this->store->set('clientSecret', $this->secrets->seal($clientSecret));
        }
    }
}
