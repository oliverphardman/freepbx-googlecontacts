<?php

use FreePBX\modules\Googlecontacts\Account\PdoAccountRepository;
use FreePBX\modules\Googlecontacts\Sync\FileLock;
use FreePBX\modules\Googlecontacts\Sync\PdoEntryMap;
use FreePBX\modules\Googlecontacts\Sync\PdoTransaction;
use FreePBX\modules\Googlecontacts\Sync\Synchroniser;
use FreePBX\modules\Googlecontacts\Sync\SyncService;
use FreePBX\modules\Googlecontacts\SyncException;
use PHPUnit\Framework\TestCase;

final class SynchroniserTest extends TestCase
{
    private PDO $database;
    private FakeSource $source;
    private FakeGroup $group;
    private FakePhotos $photos;
    private PdoAccountRepository $accounts;
    private PdoEntryMap $entries;
    private Synchroniser $synchroniser;

    protected function setUp(): void
    {
        $this->database = database();
        $this->source = new FakeSource();
        $this->group = new FakeGroup();
        $this->photos = new FakePhotos();
        $this->accounts = new PdoAccountRepository($this->database, secretBox());
        $this->entries = new PdoEntryMap($this->database);
        $this->synchroniser = new Synchroniser($this->source, $this->photos, $this->group, $this->accounts, $this->entries, new PdoTransaction($this->database));
        $this->accounts->connect('ada@example.com', 'token');
    }

    private function sync(): array
    {
        $result = $this->synchroniser->sync($this->accounts->find(1));

        return [$result->added, $result->updated, $result->removed];
    }

    private function names(): array
    {
        return array_values(array_map(static fn ($c) => $c->displayName, $this->group->groups[$this->accounts->find(1)->groupId]));
    }

    public function testFirstSyncCreatesAGroupAndAddsContacts(): void
    {
        $this->source->contacts = [contact('people/1'), contact('people/2', 'Alan Turing')];

        self::assertSame([2, 0, 0], $this->sync());
        self::assertSame(['Ada Lovelace', 'Alan Turing'], $this->names());
        self::assertCount(1, $this->group->published);
    }

    public function testUnchangedContactsAreNotRewrittenOrPublished(): void
    {
        $this->source->contacts = [contact('people/1')];
        $this->sync();

        self::assertSame([0, 0, 0], $this->sync());
        self::assertCount(1, $this->group->published);
    }

    public function testChangesAndDeletionsAreApplied(): void
    {
        $this->source->contacts = [contact('people/1'), contact('people/2', 'Alan Turing')];
        $this->sync();
        $this->source->contacts = [contact('people/1', 'Ada King')];

        self::assertSame([0, 1, 1], $this->sync());
        self::assertSame(['Ada King'], $this->names());
    }

    public function testManuallyDeletedEntryIsRestored(): void
    {
        $this->source->contacts = [contact('people/1')];
        $this->sync();
        $this->group->remove($this->entries->forAccount(1)['people/1']['entryId']);

        self::assertSame([1, 0, 0], $this->sync());
    }

    public function testDeletedGroupIsRecreated(): void
    {
        $this->source->contacts = [contact('people/1')];
        $this->sync();
        $this->group->delete($this->accounts->find(1)->groupId);

        self::assertSame([1, 0, 0], $this->sync());
        self::assertSame(['Ada Lovelace'], $this->names());
    }

    public function testManualAdditionsAreLeftAlone(): void
    {
        $this->sync();
        $this->group->add($this->accounts->find(1)->groupId, contact('manual', 'By Hand'));

        self::assertSame([0, 0, 0], $this->sync());
        self::assertSame(['By Hand'], $this->names());
    }

    public function testFailureWhileWritingRollsBack(): void
    {
        $this->database->exec('DROP TABLE googlecontacts_entries');

        try {
            $this->sync();
            self::fail('Expected a failure');
        } catch (PDOException) {
            self::assertSame(0, $this->accounts->find(1)->groupId);
        }
    }

    private function images(): array
    {
        return array_values($this->group->images);
    }

    public function testPhotosAreFetchedOnlyForNewOrChangedContacts(): void
    {
        $this->photos->images = ['one' => 'first', 'two' => 'second'];
        $this->source->contacts = [contact('people/1', photoUrl: 'one')];
        $this->sync();
        $this->sync();

        self::assertSame(['one'], $this->photos->fetched);
        self::assertSame(['first'], $this->images());

        $this->source->contacts = [contact('people/1', photoUrl: 'two')];

        self::assertSame([0, 1, 0], $this->sync());
        self::assertSame(['second'], $this->images());
    }

    public function testRemovedPhotoIsCleared(): void
    {
        $this->photos->images = ['one' => 'first'];
        $this->source->contacts = [contact('people/1', photoUrl: 'one')];
        $this->sync();
        $this->source->contacts = [contact('people/1')];
        $this->sync();

        self::assertSame([null], $this->images());
    }

    public function testFailedPhotoKeepsTheOldOneAndIsRetried(): void
    {
        $this->photos->images = ['one' => 'first'];
        $this->source->contacts = [contact('people/1', photoUrl: 'one')];
        $this->sync();
        $this->source->contacts = [contact('people/1', photoUrl: 'two')];

        self::assertSame([0, 1, 0], $this->sync());
        self::assertSame(['first'], $this->images());

        $this->photos->images['two'] = 'second';

        self::assertSame([0, 1, 0], $this->sync());
        self::assertSame(['second'], $this->images());
        self::assertSame([0, 0, 0], $this->sync());
    }

    private function service(?FileLock $lock = null): SyncService
    {
        return new SyncService(
            fn () => $this->synchroniser,
            $this->accounts,
            $this->entries,
            $this->group,
            new PdoTransaction($this->database),
            $lock ?? new FileLock(tempnam(sys_get_temp_dir(), 'lock')),
            static fn () => 1000,
        );
    }

    public function testSyncAllRecordsSuccessAndFailure(): void
    {
        self::assertSame(0, $this->service()->syncAll()['ada@example.com']->added);
        self::assertSame(1000, $this->accounts->find(1)->lastSync);

        $this->source->failure = new SyncException('nope');

        self::assertSame(['ada@example.com' => 'nope'], $this->service()->syncAll());
        self::assertSame('nope', $this->accounts->find(1)->lastError);
    }

    public function testConcurrentSyncIsRefused(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'lock');
        $handle = fopen($path, 'c');
        flock($handle, LOCK_EX);

        $this->expectException(SyncException::class);
        $this->service(new FileLock($path))->syncAll();
    }

    public function testDisconnectRevokesAndRemovesEverything(): void
    {
        $this->source->contacts = [contact('people/1')];
        $this->sync();
        $revoked = null;

        $warning = $this->service()->disconnect(1, function (string $token) use (&$revoked): void {
            $revoked = $token;
        });

        self::assertNull($warning);
        self::assertSame('token', $revoked);
        self::assertSame([], $this->accounts->all());
        self::assertSame([], $this->group->groups);
        self::assertSame([], $this->entries->forAccount(1));
    }

    public function testMovingToAChosenGroupTakesTheSyncedContacts(): void
    {
        $this->source->contacts = [contact('people/1')];
        $this->sync();
        $chosen = $this->group->create('Suppliers');
        $this->group->add($chosen, contact('manual', 'By Hand'));

        $this->service()->changeGroup(1, $chosen);

        self::assertSame([1, 0, 0], $this->sync());
        self::assertSame([$chosen], array_keys($this->group->groups));
        self::assertSame(['By Hand', 'Ada Lovelace'], $this->names());
        self::assertFalse($this->accounts->find(1)->ownsGroup);
    }

    public function testDisconnectKeepsAChosenGroup(): void
    {
        $chosen = $this->group->create('Suppliers');
        $this->service()->changeGroup(1, $chosen);
        $this->source->contacts = [contact('people/1')];
        $this->sync();

        $this->service()->disconnect(1, static fn () => null);

        self::assertSame([$chosen => []], $this->group->groups);
    }

    public function testOwnGroupWithManualAdditionsIsKept(): void
    {
        $this->source->contacts = [contact('people/1')];
        $this->sync();
        $groupId = $this->accounts->find(1)->groupId;
        $this->group->add($groupId, contact('manual', 'By Hand'));

        $this->service()->disconnect(1, static fn () => null);

        self::assertCount(1, $this->group->groups[$groupId]);
        self::assertContains($groupId, $this->group->published);
    }

    public function testChoosingANewGroupCreatesOneOnTheNextSync(): void
    {
        $chosen = $this->group->create('Suppliers');
        $this->service()->changeGroup(1, $chosen);
        $this->service()->changeGroup(1, 0);
        $this->sync();

        self::assertNotSame($chosen, $this->accounts->find(1)->groupId);
        self::assertTrue($this->accounts->find(1)->ownsGroup);
        self::assertArrayHasKey($chosen, $this->group->groups);
    }

    public function testUnknownGroupIsRefused(): void
    {
        $this->expectException(SyncException::class);
        $this->service()->changeGroup(1, 99);
    }

    public function testDisconnectStillRemovesWhenRevocationFails(): void
    {
        $warning = $this->service()->disconnect(1, static fn () => throw new SyncException('offline'));

        self::assertStringContainsString('did not confirm', $warning);
        self::assertSame([], $this->accounts->all());
    }
}
