<?php

use FreePBX\modules\Googlecontacts\OAuth\Authorisation;
use FreePBX\modules\Googlecontacts\OAuth\Credentials;
use FreePBX\modules\Googlecontacts\OAuth\GoogleOAuth;
use FreePBX\modules\Googlecontacts\OAuth\RedirectUri;
use FreePBX\modules\Googlecontacts\SyncException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OAuthTest extends TestCase
{
    private const SCOPE = 'openid https://www.googleapis.com/auth/contacts.readonly';

    private const REDIRECT = 'https://pbx.example.com/admin/config.php?display=googlecontacts';

    private FakeHttp $http;
    private ArrayPendingStore $pending;

    protected function setUp(): void
    {
        $this->http = new FakeHttp();
        $this->pending = new ArrayPendingStore();
    }

    private function authorisation(string $domain = ''): Authorisation
    {
        $oauth = new GoogleOAuth($this->http, new Credentials('id', 'secret'));

        return new Authorisation($oauth, $this->pending, static fn (int $n) => str_repeat('a', $n), $domain);
    }

    private function tokenResponse(array $claims = [], array $data = []): void
    {
        $claims += ['aud' => 'id', 'iss' => 'https://accounts.google.com', 'email' => 'ada@example.com', 'email_verified' => true];
        $this->http->will(200, $data + [
            'scope' => self::SCOPE,
            'refresh_token' => 'refresh',
            'id_token' => 'x.' . rtrim(strtr(base64_encode(json_encode($claims)), '+/', '-_'), '=') . '.y',
        ]);
    }

    private function complete(string $domain = '')
    {
        $authorisation = $this->authorisation($domain);
        $authorisation->begin(self::REDIRECT);

        return $authorisation->complete(['state' => $this->pending->pending['state'], 'code' => 'code']);
    }

    public function testBeginRequestsOfflineReadOnlyAccessWithPkce(): void
    {
        parse_str(parse_url($this->authorisation('example.com')->begin(self::REDIRECT), PHP_URL_QUERY), $query);

        self::assertSame('offline', $query['access_type']);
        self::assertSame('S256', $query['code_challenge_method']);
        self::assertSame('example.com', $query['hd']);
        self::assertSame(self::REDIRECT, $query['redirect_uri']);
        self::assertStringContainsString('contacts.readonly', $query['scope']);
    }

    public function testCompleteExchangesTheCodeWithTheVerifier(): void
    {
        $this->tokenResponse();

        $grant = $this->complete();

        self::assertSame(['ada@example.com', 'refresh'], [$grant->email, $grant->refreshToken]);
        self::assertSame(str_repeat('61', 32), $this->http->requests[0][1]['code_verifier']);
    }

    public function testStateCannotBeForgedOrReused(): void
    {
        $authorisation = $this->authorisation();
        $authorisation->begin(self::REDIRECT);

        try {
            $authorisation->complete(['state' => 'forged', 'code' => 'c']);
            self::fail('Expected a failure');
        } catch (SyncException) {
            self::assertNull($this->pending->pending);
            self::assertSame([], $this->http->requests);
        }
    }

    public function testCancelledSignIn(): void
    {
        $authorisation = $this->authorisation();
        $authorisation->begin(self::REDIRECT);

        $this->expectExceptionMessage('cancelled');
        $authorisation->complete(['state' => $this->pending->pending['state'], 'error' => 'access_denied']);
    }

    public static function rejectedGrants(): array
    {
        return [
            'contacts not granted' => [[], ['scope' => 'openid'], '', 'contacts'],
            'no refresh token' => [[], ['refresh_token' => ''], '', 'refresh token'],
            'other audience' => [['aud' => 'other'], [], '', 'verified identity'],
            'unverified email' => [['email_verified' => false], [], '', 'verified identity'],
            'personal account when restricted' => [[], [], 'example.com', 'Only accounts from'],
            'other workspace' => [['hd' => 'other.com'], [], 'example.com', 'Only accounts from'],
        ];
    }

    #[DataProvider('rejectedGrants')]
    public function testRejectedGrants(array $claims, array $data, string $domain, string $message): void
    {
        $this->tokenResponse($claims, $data);

        $this->expectExceptionMessage($message);
        $this->complete($domain);
    }

    public function testAllowedWorkspaceDomain(): void
    {
        $this->tokenResponse(['hd' => 'Example.com']);

        self::assertSame('ada@example.com', $this->complete('example.com')->email);
    }

    public function testExpiredGrantIsExplained(): void
    {
        $this->http->will(400, ['error' => 'invalid_grant']);

        $this->expectExceptionMessage('Connect the account again');
        (new GoogleOAuth($this->http, new Credentials('id', 'secret')))->accessToken('old');
    }

    public function testRedirectUriUsesTheRequestedHost(): void
    {
        self::assertSame(
            'https://pbx.example.com:8443/admin/config.php?display=googlecontacts',
            RedirectUri::fromServer(['HTTPS' => 'on', 'HTTP_HOST' => 'pbx.example.com:8443', 'SCRIPT_NAME' => '/admin/config.php']),
        );
    }

    public static function unusableHosts(): array
    {
        return [
            ['on', '192.168.0.10'],
            ['on', '[::1]'],
            ['on', 'localhost'],
            ['on', 'pbx.example.com/evil'],
            ['off', 'pbx.example.com'],
            ['', 'pbx.example.com'],
        ];
    }

    #[DataProvider('unusableHosts')]
    public function testUnusableRedirectUri(string $https, string $host): void
    {
        $this->expectException(SyncException::class);
        RedirectUri::fromServer(['HTTPS' => $https, 'HTTP_HOST' => $host, 'SCRIPT_NAME' => '/admin/config.php']);
    }
}
