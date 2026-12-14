<?php

use FreePBX\modules\Googlecontacts\Account\PdoAccountRepository;
use FreePBX\modules\Googlecontacts\Security\KeyFile;
use FreePBX\modules\Googlecontacts\Security\SecretBox;
use FreePBX\modules\Googlecontacts\Settings;
use FreePBX\modules\Googlecontacts\SyncException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StorageTest extends TestCase
{
    public function testSecretsRoundTripAndAreNotStoredInPlainText(): void
    {
        $box = secretBox();
        $sealed = $box->seal('secret');

        self::assertStringNotContainsString('secret', base64_decode($sealed));
        self::assertSame('secret', $box->open($sealed));
    }

    public function testKeyFileIsPrivateAndAnotherKeyCannotOpen(): void
    {
        $path = sys_get_temp_dir() . '/googlecontacts-key-' . bin2hex(random_bytes(6));
        try {
            $sealed = secretBox()->seal('secret');
            $other = new SecretBox(new KeyFile($path));
            $other->seal('x');

            self::assertSame(0600, fileperms($path) & 0777);
            $this->expectException(SyncException::class);
            $other->open($sealed);
        } finally {
            unlink($path);
        }
    }

    public function testReconnectingKeepsTheAccountAndItsGroup(): void
    {
        $accounts = new PdoAccountRepository(database(), secretBox());
        $first = $accounts->connect('ada@example.com', 'one');
        $accounts->assignGroup($first->id, 7, false);
        $accounts->recordFailure($first->id, 'revoked');

        $second = $accounts->connect('ada@example.com', 'two');

        self::assertSame([$first->id, 7, false, null], [$second->id, $second->groupId, $second->ownsGroup, $second->lastError]);
        self::assertSame('two', $accounts->refreshToken($second->id));
    }

    public function testSettingsSaveAndKeepTheSecretWhenBlank(): void
    {
        $store = new ArrayStore();
        $settings = new Settings($store, secretBox());
        $settings->save('1-a.apps.googleusercontent.com', 'secret', ' Example.COM ', 360, false);
        $settings->save('1-a.apps.googleusercontent.com', '', 'example.com', 360, false);

        self::assertTrue($settings->isConfigured());
        self::assertFalse($settings->smsOnMobile());
        self::assertNotSame('secret', $store->values['clientSecret']);
        self::assertSame('secret', $settings->credentials()->clientSecret);
        self::assertSame(['example.com', '7 */6 * * *'], [$settings->domain(), $settings->schedule()]);
    }

    public function testDefaultsNeedCredentials(): void
    {
        $settings = new Settings(new ArrayStore(), secretBox());

        self::assertSame(60, $settings->interval());
        self::assertTrue($settings->smsOnMobile());
        self::assertFalse($settings->isConfigured());
        $this->expectException(SyncException::class);
        $settings->credentials();
    }

    public static function invalidSettings(): array
    {
        return [
            ['nonsense', '', '', 60],
            ['1-a.apps.googleusercontent.com', '1-a.apps.googleusercontent.com', '', 60],
            ['', '', 'not a domain', 60],
            ['', '', '', 5],
        ];
    }

    #[DataProvider('invalidSettings')]
    public function testInvalidSettingsAreRejected(string $clientId, string $secret, string $domain, int $interval): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Settings(new ArrayStore(), secretBox()))->save($clientId, $secret, $domain, $interval, true);
    }
}
