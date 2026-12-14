<?php

namespace FreePBX\modules\Googlecontacts\OAuth;

use FreePBX\modules\Googlecontacts\Http\HttpClient;
use FreePBX\modules\Googlecontacts\Http\HttpResponse;
use FreePBX\modules\Googlecontacts\SyncException;

final class GoogleOAuth
{
    private const AUTHORISE_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';

    private const CONTACTS_SCOPE = 'https://www.googleapis.com/auth/contacts.readonly';

    private const ISSUERS = ['https://accounts.google.com', 'accounts.google.com'];

    public function __construct(
        private readonly HttpClient $http,
        private readonly Credentials $credentials,
    ) {
    }

    public function authorisationUrl(string $redirectUri, string $state, string $verifier, string $domain): string
    {
        return self::AUTHORISE_URL . '?' . http_build_query([
            'client_id' => $this->credentials->clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email ' . self::CONTACTS_SCOPE,
            'access_type' => 'offline',
            'prompt' => 'consent select_account',
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ] + ($domain === '' ? [] : ['hd' => $domain]));
    }

    public function exchange(string $code, string $redirectUri, string $verifier): Grant
    {
        $data = $this->token([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $verifier,
        ]);
        if (!in_array(self::CONTACTS_SCOPE, explode(' ', $data['scope'] ?? ''), true)) {
            throw new SyncException('Access to contacts was not granted. Connect again and tick the contacts permission.');
        }
        if (empty($data['refresh_token'])) {
            throw new SyncException('Google did not return a refresh token.');
        }
        $claims = $this->claims($data['id_token'] ?? '');

        return new Grant($claims['email'], $claims['hd'] ?? '', $data['refresh_token']);
    }

    public function accessToken(string $refreshToken): string
    {
        $data = $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken]);

        return $data['access_token'] ?? throw new SyncException('Google did not return an access token.');
    }

    public function revoke(string $refreshToken): void
    {
        $response = $this->http->post(self::REVOKE_URL, ['token' => $refreshToken]);
        if ($response->status !== 200) {
            throw new SyncException($this->describe($response));
        }
    }

    private function token(array $fields): array
    {
        $response = $this->http->post(self::TOKEN_URL, $fields + [
            'client_id' => $this->credentials->clientId,
            'client_secret' => $this->credentials->clientSecret,
        ]);
        if ($response->status !== 200) {
            throw new SyncException($this->describe($response));
        }

        return $response->json();
    }

    private function describe(HttpResponse $response): string
    {
        $error = $response->json()['error'] ?? "HTTP $response->status";

        return $error === 'invalid_grant'
            ? 'Google access has expired or been revoked. Connect the account again.'
            : 'Google refused the request: ' . (is_string($error) ? $error : "HTTP $response->status");
    }

    private function claims(string $idToken): array
    {
        $claims = json_decode((string) base64_decode(strtr(explode('.', $idToken)[1] ?? '', '-_', '+/')), true);
        if (
            !is_array($claims)
            || ($claims['aud'] ?? null) !== $this->credentials->clientId
            || !in_array($claims['iss'] ?? null, self::ISSUERS, true)
            || empty($claims['email'])
            || ($claims['email_verified'] ?? false) !== true
        ) {
            throw new SyncException('Google did not return a verified identity for this account.');
        }

        return $claims;
    }
}
