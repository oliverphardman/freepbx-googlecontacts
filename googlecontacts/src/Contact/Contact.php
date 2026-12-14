<?php

namespace FreePBX\modules\Googlecontacts\Contact;

final class Contact
{
    /**
     * @param list<PhoneNumber> $numbers
     * @param list<string>      $emails
     */
    public function __construct(
        public readonly string $id,
        public readonly string $displayName,
        public readonly string $firstName,
        public readonly string $lastName,
        public readonly string $company,
        public readonly string $title,
        public readonly array $numbers,
        public readonly array $emails,
        public readonly ?string $photoUrl = null,
    ) {
    }

    /** @param list<PhoneNumber> $numbers */
    public function withNumbers(array $numbers): self
    {
        return new self(
            $this->id,
            $this->displayName,
            $this->firstName,
            $this->lastName,
            $this->company,
            $this->title,
            $numbers,
            $this->emails,
            $this->photoUrl,
        );
    }

    public function fingerprint(): string
    {
        return hash('sha256', serialize($this));
    }
}
