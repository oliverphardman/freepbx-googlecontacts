<?php

use FreePBX\modules\Googlecontacts\Contact\Contact;
use FreePBX\modules\Googlecontacts\Contact\NumberType;
use FreePBX\modules\Googlecontacts\Contact\PhoneNumber;
use FreePBX\modules\Googlecontacts\Contact\SmsContactSource;
use PHPUnit\Framework\TestCase;

final class SmsContactSourceTest extends TestCase
{
    public function testOnlyMobileNumbersAreEnabledForSms(): void
    {
        $source = new FakeSource();
        $numbers = array_map(static fn (NumberType $type) => new PhoneNumber($type->value, $type), NumberType::cases());
        $original = new Contact('people/1', 'Ada', 'Ada', '', 'Engines', 'Analyst', $numbers, ['ada@example.com'], 'url');
        $source->contacts = [$original];

        [$contact] = (new SmsContactSource($source))->contacts('token');

        self::assertSame([false, false, true, false], array_column($contact->numbers, 'sms'));
        self::assertEquals($original, $contact->withNumbers($numbers));
        self::assertNotSame($original->fingerprint(), $contact->fingerprint());
    }
}
