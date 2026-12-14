<?php

namespace FreePBX\modules\Googlecontacts\Google;

use FreePBX\modules\Googlecontacts\Contact\Contact;
use FreePBX\modules\Googlecontacts\Contact\ContactSource;
use FreePBX\modules\Googlecontacts\Contact\NumberType;
use FreePBX\modules\Googlecontacts\Contact\PhoneNumber;
use FreePBX\modules\Googlecontacts\Http\HttpClient;
use FreePBX\modules\Googlecontacts\OAuth\GoogleOAuth;
use FreePBX\modules\Googlecontacts\SyncException;

final class PeopleContactSource implements ContactSource
{
    private const URL = 'https://people.googleapis.com/v1/people/me/connections';

    public function __construct(
        private readonly GoogleOAuth $oauth,
        private readonly HttpClient $http,
    ) {
    }

    public function contacts(string $refreshToken): array
    {
        $headers = ['Authorization' => 'Bearer ' . $this->oauth->accessToken($refreshToken)];
        $query = ['personFields' => 'names,phoneNumbers,emailAddresses,organizations,photos', 'pageSize' => 1000];
        $contacts = [];
        do {
            $response = $this->http->get(self::URL . '?' . http_build_query($query), $headers);
            if ($response->status !== 200) {
                $reason = $response->json()['error']['message'] ?? "HTTP $response->status";
                throw new SyncException("Google would not list the contacts: $reason");
            }
            $page = $response->json();
            foreach ($page['connections'] ?? [] as $person) {
                $contact = $this->toContact($person);
                if ($contact !== null) {
                    $contacts[] = $contact;
                }
            }
            $query['pageToken'] = $page['nextPageToken'] ?? '';
        } while ($query['pageToken'] !== '');

        return $contacts;
    }

    private function toContact(array $person): ?Contact
    {
        $numbers = [];
        foreach ($person['phoneNumbers'] ?? [] as $phone) {
            $value = trim($phone['value'] ?? '');
            $type = strtolower($phone['type'] ?? '');
            if ($value !== '' && !str_contains($type, 'fax')) {
                $numbers[$this->numberKey($phone, $value)] ??= new PhoneNumber($value, match ($type) {
                    'mobile' => NumberType::Mobile,
                    'home' => NumberType::Home,
                    'work' => NumberType::Work,
                    default => NumberType::Other,
                });
            }
        }
        if ($numbers === []) {
            return null;
        }

        $name = $person['names'][0] ?? [];
        $organisation = $person['organizations'][0] ?? [];
        $company = trim($organisation['name'] ?? '');
        $displayName = trim($name['displayName'] ?? '') ?: $company;
        if ($displayName === '') {
            return null;
        }

        return new Contact(
            $person['resourceName'],
            $displayName,
            trim($name['givenName'] ?? ''),
            trim($name['familyName'] ?? ''),
            $company,
            trim($organisation['title'] ?? ''),
            array_values($numbers),
            array_values(array_filter(array_column($person['emailAddresses'] ?? [], 'value'))),
            $this->photoUrl($person['photos'] ?? []),
        );
    }

    private function numberKey(array $phone, string $value): string
    {
        return $phone['canonicalForm'] ?? (preg_replace('/[^0-9+*#]/', '', $value) ?: $value);
    }

    private function photoUrl(array $photos): ?string
    {
        foreach ($photos as $photo) {
            if (empty($photo['default']) && !empty($photo['url'])) {
                return preg_replace('/=s\d+$/', '=s256', $photo['url']);
            }
        }

        return null;
    }
}
