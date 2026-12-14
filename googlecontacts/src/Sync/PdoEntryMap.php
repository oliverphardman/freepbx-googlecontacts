<?php

namespace FreePBX\modules\Googlecontacts\Sync;

use PDO;

final class PdoEntryMap implements EntryMap
{
    public function __construct(private readonly PDO $database)
    {
    }

    public function forAccount(int $accountId): array
    {
        $entries = [];
        foreach ($this->run('SELECT * FROM googlecontacts_entries WHERE account_id = ?', [$accountId]) as $row) {
            $entries[$row['resource_name']] = ['entryId' => (int) $row['entry_id'], 'hash' => $row['hash']];
        }

        return $entries;
    }

    public function accountOf(int $entryId): ?int
    {
        $rows = $this->run('SELECT account_id FROM googlecontacts_entries WHERE entry_id = ?', [$entryId]);

        return $rows === [] ? null : (int) $rows[0]['account_id'];
    }

    public function save(int $accountId, string $contactId, int $entryId, string $hash): void
    {
        $this->forget($accountId, $contactId);
        $this->run(
            'INSERT INTO googlecontacts_entries (account_id, resource_name, entry_id, hash) VALUES (?, ?, ?, ?)',
            [$accountId, $contactId, $entryId, $hash],
        );
    }

    public function forget(int $accountId, ?string $contactId = null): void
    {
        $sql = 'DELETE FROM googlecontacts_entries WHERE account_id = ?';
        $this->run(
            $contactId === null ? $sql : "$sql AND resource_name = ?",
            $contactId === null ? [$accountId] : [$accountId, $contactId],
        );
    }

    private function run(string $sql, array $parameters): array
    {
        $statement = $this->database->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
