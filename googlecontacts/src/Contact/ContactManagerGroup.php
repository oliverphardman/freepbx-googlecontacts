<?php

namespace FreePBX\modules\Googlecontacts\Contact;

use FreePBX\modules\Googlecontacts\SyncException;

final class ContactManagerGroup implements ContactGroup
{
    private const OWNER = -1;

    public function __construct(private readonly object $contactManager)
    {
    }

    public function available(): array
    {
        $groups = [];
        foreach ($this->contactManager->getGroups() as $group) {
            if ($group['type'] === 'external') {
                $groups[(int) $group['id']] = $group['name'];
            }
        }

        return $groups;
    }

    public function create(string $name): int
    {
        return (int) $this->checked($this->contactManager->addGroup($name, 'external', self::OWNER, false))['id'];
    }

    public function exists(int $groupId): bool
    {
        return (bool) $this->contactManager->getGroupByID($groupId);
    }

    public function entryIds(int $groupId): array
    {
        return array_keys($this->contactManager->getEntriesByGroupID($groupId));
    }

    public function add(int $groupId, Contact $contact, ?string $photo): int
    {
        $entry = $this->entry($groupId, $contact, $photo);

        return (int) $this->checked($this->contactManager->addEntryByGroupID($groupId, $entry, false))['id'];
    }

    public function update(int $groupId, int $entryId, Contact $contact, ?string $photo): void
    {
        if ($photo !== null || $contact->photoUrl === null) {
            $this->contactManager->delImageByID($entryId);
        }
        $this->checked($this->contactManager->updateEntry($entryId, $this->entry($groupId, $contact, $photo), false));
    }

    public function remove(int $entryId): void
    {
        $this->contactManager->delImageByID($entryId);
        $result = $this->contactManager->deleteEntryByID($entryId, false);
        if ($result !== true) {
            $this->checked($result);
        }
    }

    public function delete(int $groupId): void
    {
        if ($this->exists($groupId)) {
            $this->checked($this->contactManager->deleteGroupByID($groupId));
        }
    }

    public function publish(int $groupId): void
    {
        $this->contactManager->updateContactUpdatedDetails(self::OWNER, [$groupId]);
    }

    private function image(?string $photo): string
    {
        return $photo === null ? '' : $this->contactManager->resizeImage($photo, 'googlecontacts-' . bin2hex(random_bytes(8)));
    }

    private function entry(int $groupId, Contact $contact, ?string $photo): array
    {
        return [
            'image' => $this->image($photo),
            'groupid' => $groupId,
            'displayname' => $contact->displayName,
            'fname' => $contact->firstName,
            'lname' => $contact->lastName,
            'company' => $contact->company,
            'title' => $contact->title,
            'address' => '',
            'numbers' => array_map(static fn (PhoneNumber $number): array => [
                'number' => $number->number,
                'type' => $number->type->value,
                'locale' => 'AUTO',
                'flags' => $number->sms ? ['sms'] : [],
            ], $contact->numbers),
            'emails' => array_map(static fn (string $email): array => ['email' => $email], $contact->emails),
        ];
    }

    private function checked(array $result): array
    {
        if (empty($result['status'])) {
            throw new SyncException('Contact Manager refused the change: ' . ($result['message'] ?? 'unknown error'));
        }

        return $result;
    }
}
