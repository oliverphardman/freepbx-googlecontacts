<?php

namespace FreePBX\modules\Googlecontacts\Contact;

final class SmsContactSource implements ContactSource
{
    public function __construct(private readonly ContactSource $source)
    {
    }

    public function contacts(string $refreshToken): array
    {
        return array_map(static fn (Contact $contact): Contact => $contact->withNumbers(array_map(
            static fn (PhoneNumber $number): PhoneNumber => new PhoneNumber(
                $number->number,
                $number->type,
                $number->type === NumberType::Mobile,
            ),
            $contact->numbers,
        )), $this->source->contacts($refreshToken));
    }
}
