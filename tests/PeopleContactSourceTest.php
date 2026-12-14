<?php

use FreePBX\modules\Googlecontacts\Contact\NumberType;
use FreePBX\modules\Googlecontacts\Google\PeopleContactSource;
use FreePBX\modules\Googlecontacts\OAuth\Credentials;
use FreePBX\modules\Googlecontacts\OAuth\GoogleOAuth;
use PHPUnit\Framework\TestCase;

final class PeopleContactSourceTest extends TestCase
{
    private function source(FakeHttp $http): PeopleContactSource
    {
        return new PeopleContactSource(new GoogleOAuth($http, new Credentials('id', 'secret')), $http);
    }

    public function testMapsAndPagesThroughContacts(): void
    {
        $http = (new FakeHttp())
            ->will(200, ['access_token' => 'access'])
            ->will(200, ['nextPageToken' => 'two', 'connections' => [[
                'resourceName' => 'people/1',
                'names' => [['displayName' => 'Ada Lovelace', 'givenName' => 'Ada', 'familyName' => 'Lovelace']],
                'organizations' => [['name' => 'Engines', 'title' => 'Analyst']],
                'emailAddresses' => [['value' => 'ada@example.com']],
                'photos' => [['url' => 'https://lh3.googleusercontent.com/a=s100', 'default' => true], ['url' => 'https://lh3.googleusercontent.com/b=s100']],
                'phoneNumbers' => [
                    ['value' => ' 01234 567890 ', 'type' => 'mobile'],
                    ['value' => '01234 567890', 'type' => 'home'],
                    ['value' => '111', 'type' => 'workFax'],
                    ['value' => '222'],
                ],
            ]]])
            ->will(200, ['connections' => [
                ['resourceName' => 'people/2', 'organizations' => [['name' => 'Acme']], 'phoneNumbers' => [['value' => '333', 'type' => 'work']]],
                ['resourceName' => 'people/3', 'names' => [['displayName' => 'No Number']]],
                ['resourceName' => 'people/4', 'phoneNumbers' => [['value' => '444']]],
            ]]);

        [$ada, $acme] = $contacts = $this->source($http)->contacts('refresh');

        self::assertCount(2, $contacts);
        self::assertSame(['Ada Lovelace', 'Engines', 'Analyst', ['ada@example.com']], [$ada->displayName, $ada->company, $ada->title, $ada->emails]);
        self::assertSame(['01234 567890', '222'], array_column($ada->numbers, 'number'));
        self::assertSame([NumberType::Mobile, NumberType::Other], array_column($ada->numbers, 'type'));
        self::assertSame('Acme', $acme->displayName);
        self::assertSame(['https://lh3.googleusercontent.com/b=s256', null], [$ada->photoUrl, $acme->photoUrl]);
        self::assertSame(['Authorization' => 'Bearer access'], $http->requests[1][1]);
        self::assertStringContainsString('pageToken=two', $http->requests[2][0]);
    }

    public function testRepeatedNumbersAreListedOnce(): void
    {
        $http = (new FakeHttp())
            ->will(200, ['access_token' => 'access'])
            ->will(200, ['connections' => [['resourceName' => 'people/1', 'names' => [['displayName' => 'Ada']], 'phoneNumbers' => [
                ['value' => '07700 900123', 'canonicalForm' => '+447700900123'],
                ['value' => '07700900123', 'canonicalForm' => '+447700900123'],
                ['value' => '+44 7700 900123', 'canonicalForm' => '+447700900123'],
                ['value' => '(020) 7946-0001'],
                ['value' => '02079460001'],
                ['value' => '02079460002'],
            ]]]]);

        [$ada] = $this->source($http)->contacts('refresh');

        self::assertSame(['07700 900123', '(020) 7946-0001', '02079460002'], array_column($ada->numbers, 'number'));
    }

    public function testApiErrorsAreReported(): void
    {
        $http = (new FakeHttp())
            ->will(200, ['access_token' => 'access'])
            ->will(403, ['error' => ['message' => 'People API has not been used']]);

        $this->expectExceptionMessage('People API has not been used');
        $this->source($http)->contacts('refresh');
    }
}
