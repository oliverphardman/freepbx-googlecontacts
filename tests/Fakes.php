<?php

use FreePBX\modules\Googlecontacts\Contact\Contact;
use FreePBX\modules\Googlecontacts\Contact\ContactGroup;
use FreePBX\modules\Googlecontacts\Contact\ContactSource;
use FreePBX\modules\Googlecontacts\Contact\NumberType;
use FreePBX\modules\Googlecontacts\Contact\PhoneNumber;
use FreePBX\modules\Googlecontacts\Contact\PhotoSource;
use FreePBX\modules\Googlecontacts\Http\HttpClient;
use FreePBX\modules\Googlecontacts\Http\HttpResponse;
use FreePBX\modules\Googlecontacts\OAuth\PendingStore;
use FreePBX\modules\Googlecontacts\Security\KeyFile;
use FreePBX\modules\Googlecontacts\Security\SecretBox;
use FreePBX\modules\Googlecontacts\Storage\KeyValueStore;

final class FakeHttp implements HttpClient
{
    public array $requests = [];

    private array $responses = [];

    public function will(int $status, array $body): self
    {
        $this->responses[] = new HttpResponse($status, json_encode($body));

        return $this;
    }

    public function willRaw(int $status, string $body): self
    {
        $this->responses[] = new HttpResponse($status, $body);

        return $this;
    }

    public function get(string $url, array $headers = []): HttpResponse
    {
        $this->requests[] = [$url, $headers];

        return array_shift($this->responses);
    }

    public function post(string $url, array $fields): HttpResponse
    {
        $this->requests[] = [$url, $fields];

        return array_shift($this->responses);
    }
}

final class ArrayStore implements KeyValueStore
{
    public array $values = [];

    public function get(string $key): mixed
    {
        return $this->values[$key] ?? null;
    }

    public function set(string $key, mixed $value): void
    {
        $this->values[$key] = $value;
    }
}

final class ArrayPendingStore implements PendingStore
{
    public ?array $pending = null;

    public function put(array $pending): void
    {
        $this->pending = $pending;
    }

    public function take(): ?array
    {
        [$pending, $this->pending] = [$this->pending, null];

        return $pending;
    }
}

final class FakeSource implements ContactSource
{
    public array $contacts = [];

    public ?Throwable $failure = null;

    public function contacts(string $refreshToken): array
    {
        return $this->failure === null ? $this->contacts : throw $this->failure;
    }
}

final class FakePhotos implements PhotoSource
{
    public array $images = [];

    public array $fetched = [];

    public function fetch(string $url): ?string
    {
        $this->fetched[] = $url;

        return $this->images[$url] ?? null;
    }
}

final class FakeGroup implements ContactGroup
{
    public array $groups = [];

    public array $published = [];

    public array $images = [];

    private int $nextId = 1;

    public function available(): array
    {
        return array_combine(array_keys($this->groups), array_map(static fn (int $id) => "Group $id", array_keys($this->groups)));
    }

    public function create(string $name): int
    {
        $this->groups[$this->nextId] = [];

        return $this->nextId++;
    }

    public function exists(int $groupId): bool
    {
        return isset($this->groups[$groupId]);
    }

    public function entryIds(int $groupId): array
    {
        return array_keys($this->groups[$groupId]);
    }

    public function add(int $groupId, Contact $contact, ?string $photo = null): int
    {
        $this->groups[$groupId][$this->nextId] = $contact;
        $this->images[$this->nextId] = $photo;

        return $this->nextId++;
    }

    public function update(int $groupId, int $entryId, Contact $contact, ?string $photo): void
    {
        $this->groups[$groupId][$entryId] = $contact;
        if ($photo !== null || $contact->photoUrl === null) {
            $this->images[$entryId] = $photo;
        }
    }

    public function remove(int $entryId): void
    {
        foreach ($this->groups as &$entries) {
            unset($entries[$entryId]);
        }
    }

    public function delete(int $groupId): void
    {
        unset($this->groups[$groupId]);
    }

    public function publish(int $groupId): void
    {
        $this->published[] = $groupId;
    }
}

function contact(string $id, string $name = 'Ada Lovelace', string $number = '+441234567890', ?string $photoUrl = null): Contact
{
    return new Contact($id, $name, 'Ada', 'Lovelace', '', '', [new PhoneNumber($number, NumberType::Mobile)], [], $photoUrl);
}

function secretBox(): SecretBox
{
    static $path;
    $path ??= sys_get_temp_dir() . '/googlecontacts-test-' . bin2hex(random_bytes(6));
    register_shutdown_function(static fn () => is_file($path) && unlink($path));

    return new SecretBox(new KeyFile($path));
}

function database(): PDO
{
    $database = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $database->exec('CREATE TABLE googlecontacts_accounts (id INTEGER PRIMARY KEY, email TEXT, refresh_token TEXT, group_id INTEGER DEFAULT 0, owns_group INTEGER DEFAULT 1, last_sync INTEGER, last_error TEXT)');
    $database->exec('CREATE TABLE googlecontacts_entries (account_id INTEGER, resource_name TEXT, entry_id INTEGER, hash TEXT, PRIMARY KEY (account_id, resource_name))');

    return $database;
}
