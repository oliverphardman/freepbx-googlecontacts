<?php

namespace FreePBX\modules\Googlecontacts\Sync;

use Closure;
use FreePBX\modules\Googlecontacts\Account\Account;
use FreePBX\modules\Googlecontacts\Account\AccountRepository;
use FreePBX\modules\Googlecontacts\Contact\ContactGroup;
use FreePBX\modules\Googlecontacts\SyncException;
use Throwable;

final class SyncService
{
    public function __construct(
        private readonly Closure $synchroniser,
        private readonly AccountRepository $accounts,
        private readonly EntryMap $entries,
        private readonly ContactGroup $group,
        private readonly Transaction $transaction,
        private readonly Lock $lock,
        private readonly Closure $clock,
    ) {
    }

    /** @return array<string, SyncResult|string> result or error message, keyed by account email */
    public function syncAll(): array
    {
        return $this->lock->run(function (): array {
            $outcomes = [];
            foreach ($this->accounts->all() as $account) {
                try {
                    $outcomes[$account->email] = ($this->synchroniser)()->sync($account);
                    $this->accounts->recordSuccess($account->id, ($this->clock)());
                } catch (Throwable $error) {
                    $outcomes[$account->email] = $error->getMessage();
                    $this->accounts->recordFailure($account->id, $error->getMessage());
                }
            }

            return $outcomes;
        });
    }

    public function changeGroup(int $accountId, int $groupId): void
    {
        $this->lock->run(function () use ($accountId, $groupId): void {
            $account = $this->accounts->find($accountId) ?? throw new SyncException('That account is no longer connected.');
            if ($groupId === $account->groupId) {
                return;
            }
            if ($groupId !== 0 && !isset($this->group->available()[$groupId])) {
                throw new SyncException('Choose one of the listed groups.');
            }
            $kept = $this->transaction->run(function () use ($account, $groupId): ?int {
                $kept = $this->release($account);
                $this->accounts->assignGroup($account->id, $groupId, $groupId === 0);

                return $kept;
            });
            $this->publish($kept);
        });
    }

    public function disconnect(int $accountId, Closure $revoke): ?string
    {
        return $this->lock->run(function () use ($accountId, $revoke): ?string {
            $account = $this->accounts->find($accountId);
            if ($account === null) {
                return null;
            }
            $warning = null;
            try {
                $revoke($this->accounts->refreshToken($accountId));
            } catch (Throwable) {
                $warning = "The account was removed, but Google did not confirm that access was revoked. Remove it at https://myaccount.google.com/connections.";
            }
            $kept = $this->transaction->run(function () use ($account): ?int {
                $kept = $this->release($account);
                $this->accounts->delete($account->id);

                return $kept;
            });
            $this->publish($kept);

            return $warning;
        });
    }

    private function release(Account $account): ?int
    {
        $synced = $this->entries->forAccount($account->id);
        $this->entries->forget($account->id);
        if (!$this->group->exists($account->groupId)) {
            return null;
        }
        $present = $this->group->entryIds($account->groupId);
        foreach (array_intersect(array_column($synced, 'entryId'), $present) as $entryId) {
            $this->group->remove($entryId);
        }
        if ($account->ownsGroup && $this->group->entryIds($account->groupId) === []) {
            $this->group->delete($account->groupId);

            return null;
        }

        return $account->groupId;
    }

    private function publish(?int $groupId): void
    {
        if ($groupId !== null) {
            $this->group->publish($groupId);
        }
    }
}
