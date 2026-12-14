<?php

namespace FreePBX\modules\Googlecontacts\Sync;

use FreePBX\modules\Googlecontacts\Account\Account;
use FreePBX\modules\Googlecontacts\Account\AccountRepository;
use FreePBX\modules\Googlecontacts\Contact\ContactGroup;
use FreePBX\modules\Googlecontacts\Contact\Contact;
use FreePBX\modules\Googlecontacts\Contact\ContactSource;
use FreePBX\modules\Googlecontacts\Contact\PhotoSource;

final class Synchroniser
{
    public function __construct(
        private readonly ContactSource $source,
        private readonly PhotoSource $photos,
        private readonly ContactGroup $group,
        private readonly AccountRepository $accounts,
        private readonly EntryMap $entries,
        private readonly Transaction $transaction,
    ) {
    }

    public function sync(Account $account): SyncResult
    {
        $contacts = $this->source->contacts($this->accounts->refreshToken($account->id));
        $photos = $this->photosFor($account, $contacts);
        [$groupId, $result] = $this->transaction->run(fn (): array => $this->apply($account, $contacts, $photos));
        if ($result->changed()) {
            $this->group->publish($groupId);
        }

        return $result;
    }

    /**
     * @param list<Contact> $contacts
     *
     * @return array<string, ?string> image data keyed by contact id
     */
    private function photosFor(Account $account, array $contacts): array
    {
        $known = $this->entries->forAccount($account->id);
        $present = $this->group->exists($account->groupId) ? array_flip($this->group->entryIds($account->groupId)) : [];
        $photos = [];
        foreach ($contacts as $contact) {
            $previous = $known[$contact->id] ?? null;
            $unchanged = $previous !== null
                && isset($present[$previous['entryId']])
                && $previous['hash'] === $contact->fingerprint();
            if (!$unchanged && $contact->photoUrl !== null) {
                $photos[$contact->id] = $this->photos->fetch($contact->photoUrl);
            }
        }

        return $photos;
    }

    private function apply(Account $account, array $contacts, array $photos): array
    {
        $groupId = $account->groupId;
        if ($groupId === 0 || !$this->group->exists($groupId)) {
            $groupId = $this->group->create("Google: $account->email");
            $this->accounts->assignGroup($account->id, $groupId, true);
            $this->entries->forget($account->id);
        }
        $known = $this->entries->forAccount($account->id);
        $present = array_flip($this->group->entryIds($groupId));
        $added = $updated = $removed = 0;

        foreach ($contacts as $contact) {
            $previous = $known[$contact->id] ?? null;
            unset($known[$contact->id]);
            $photo = $photos[$contact->id] ?? null;
            $hash = $contact->photoUrl !== null && $photo === null ? '' : $contact->fingerprint();
            if ($previous === null || !isset($present[$previous['entryId']])) {
                $this->entries->save($account->id, $contact->id, $this->group->add($groupId, $contact, $photo), $hash);
                $added++;
            } elseif ($previous['hash'] !== $contact->fingerprint()) {
                $this->group->update($groupId, $previous['entryId'], $contact, $photo);
                $this->entries->save($account->id, $contact->id, $previous['entryId'], $hash);
                $updated++;
            }
        }

        foreach ($known as $contactId => $entry) {
            if (isset($present[$entry['entryId']])) {
                $this->group->remove($entry['entryId']);
                $removed++;
            }
            $this->entries->forget($account->id, (string) $contactId);
        }

        return [$groupId, new SyncResult($added, $updated, $removed)];
    }
}
