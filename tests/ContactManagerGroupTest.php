<?php

use FreePBX\modules\Googlecontacts\Contact\ContactManagerGroup;
use FreePBX\modules\Googlecontacts\Contact\NumberType;
use FreePBX\modules\Googlecontacts\Contact\PhoneNumber;
use FreePBX\modules\Googlecontacts\SyncException;
use PHPUnit\Framework\TestCase;

final class ContactManagerGroupTest extends TestCase
{
    public function testAddsAnExternalGroupAndEntry(): void
    {
        $manager = new class () {
            public array $calls = [];

            public function addGroup(...$arguments): array
            {
                $this->calls['group'] = $arguments;

                return ['status' => true, 'id' => '4'];
            }

            public function addEntryByGroupID(...$arguments): array
            {
                $this->calls['entry'] = $arguments;

                return ['status' => true, 'id' => '9'];
            }
        };
        $group = new ContactManagerGroup($manager);

        self::assertSame(4, $group->create('Google: ada@example.com'));
        self::assertSame(9, $group->add(4, contact('people/1'), null));
        self::assertSame(['Google: ada@example.com', 'external', -1, false], $manager->calls['group']);
        self::assertSame(
            [['number' => '+441234567890', 'type' => 'cell', 'locale' => 'AUTO', 'flags' => []]],
            $manager->calls['entry'][1]['numbers'],
        );
        self::assertFalse($manager->calls['entry'][2]);
    }

    public function testSmsNumbersAreFlagged(): void
    {
        $manager = new class () {
            public array $numbers = [];

            public function addEntryByGroupID(int $groupId, array $entry, bool $publish): array
            {
                $this->numbers = $entry['numbers'];

                return ['status' => true, 'id' => 1];
            }
        };

        (new ContactManagerGroup($manager))->add(1, contact('people/1')->withNumbers([new PhoneNumber('1', NumberType::Mobile, true)]), null);

        self::assertSame(['sms'], $manager->numbers[0]['flags']);
    }

    public function testPhotosReplaceAndRemovalsClearStoredImages(): void
    {
        $manager = new class () {
            public array $calls = [];

            public function resizeImage(string $data, string $name): string
            {
                return "$data.png";
            }

            public function delImageByID(int $id): void
            {
                $this->calls[] = "delImage $id";
            }

            public function updateEntry(int $id, array $entry, bool $publish): array
            {
                $this->calls[] = "update $id {$entry['image']}";

                return ['status' => true];
            }

            public function deleteEntryByID(int $id, bool $publish): array
            {
                $this->calls[] = "delete $id";

                return ['status' => true];
            }
        };
        $group = new ContactManagerGroup($manager);
        $withPhoto = contact('people/1', photoUrl: 'url');

        $group->update(1, 2, $withPhoto, 'new');
        $group->update(1, 2, $withPhoto, null);
        $group->update(1, 2, contact('people/1'), null);
        $group->remove(2);

        self::assertSame(
            ['delImage 2', 'update 2 new.png', 'update 2 ', 'delImage 2', 'update 2 ', 'delImage 2', 'delete 2'],
            $manager->calls,
        );
    }

    public function testEntryIdsComeFromTheKeys(): void
    {
        $manager = new class () {
            public function getEntriesByGroupID(int $id): array
            {
                return [3 => ['uid' => 3], 5 => ['uid' => 5]];
            }
        };

        self::assertSame([3, 5], (new ContactManagerGroup($manager))->entryIds(1));
    }

    public function testOnlyExternalGroupsAreOffered(): void
    {
        $manager = new class () {
            public function getGroups(): array
            {
                return [['id' => '1', 'type' => 'internal', 'name' => 'Staff'], ['id' => '3', 'type' => 'external', 'name' => 'Suppliers']];
            }
        };

        self::assertSame([3 => 'Suppliers'], (new ContactManagerGroup($manager))->available());
    }

    public function testRefusalsBecomeErrors(): void
    {
        $manager = new class () {
            public function addGroup(...$arguments): array
            {
                return ['status' => false, 'message' => 'reserved'];
            }
        };

        $this->expectException(SyncException::class);
        (new ContactManagerGroup($manager))->create('x');
    }
}
