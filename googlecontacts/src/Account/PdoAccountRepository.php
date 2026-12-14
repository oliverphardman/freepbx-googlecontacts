<?php

namespace FreePBX\modules\Googlecontacts\Account;

use FreePBX\modules\Googlecontacts\Security\SecretBox;
use FreePBX\modules\Googlecontacts\SyncException;
use PDO;

final class PdoAccountRepository implements AccountRepository
{
    public function __construct(
        private readonly PDO $database,
        private readonly SecretBox $secrets,
    ) {
    }

    public function all(): array
    {
        return array_map($this->hydrate(...), $this->rows('SELECT * FROM googlecontacts_accounts ORDER BY email'));
    }

    public function find(int $id): ?Account
    {
        $rows = $this->rows('SELECT * FROM googlecontacts_accounts WHERE id = ?', [$id]);

        return $rows === [] ? null : $this->hydrate($rows[0]);
    }

    public function connect(string $email, string $refreshToken): Account
    {
        $sealed = $this->secrets->seal($refreshToken);
        $rows = $this->rows('SELECT id FROM googlecontacts_accounts WHERE email = ?', [$email]);
        if ($rows === []) {
            $this->run('INSERT INTO googlecontacts_accounts (email, refresh_token, group_id) VALUES (?, ?, 0)', [$email, $sealed]);
            $id = (int) $this->database->lastInsertId();
        } else {
            $id = (int) $rows[0]['id'];
            $this->run('UPDATE googlecontacts_accounts SET refresh_token = ?, last_error = NULL WHERE id = ?', [$sealed, $id]);
        }

        return $this->find($id);
    }

    public function refreshToken(int $id): string
    {
        $rows = $this->rows('SELECT refresh_token FROM googlecontacts_accounts WHERE id = ?', [$id]);
        if ($rows === []) {
            throw new SyncException('That account is no longer connected.');
        }

        return $this->secrets->open($rows[0]['refresh_token']);
    }

    public function assignGroup(int $id, int $groupId, bool $owned): void
    {
        $this->run('UPDATE googlecontacts_accounts SET group_id = ?, owns_group = ? WHERE id = ?', [$groupId, (int) $owned, $id]);
    }

    public function recordSuccess(int $id, int $time): void
    {
        $this->run('UPDATE googlecontacts_accounts SET last_sync = ?, last_error = NULL WHERE id = ?', [$time, $id]);
    }

    public function recordFailure(int $id, string $error): void
    {
        $this->run('UPDATE googlecontacts_accounts SET last_error = ? WHERE id = ?', [$error, $id]);
    }

    public function delete(int $id): void
    {
        $this->run('DELETE FROM googlecontacts_accounts WHERE id = ?', [$id]);
    }

    private function run(string $sql, array $parameters = []): \PDOStatement
    {
        $statement = $this->database->prepare($sql);
        $statement->execute($parameters);

        return $statement;
    }

    private function rows(string $sql, array $parameters = []): array
    {
        return $this->run($sql, $parameters)->fetchAll(PDO::FETCH_ASSOC);
    }

    private function hydrate(array $row): Account
    {
        return new Account(
            (int) $row['id'],
            $row['email'],
            (int) $row['group_id'],
            (bool) $row['owns_group'],
            $row['last_sync'] === null ? null : (int) $row['last_sync'],
            $row['last_error'],
        );
    }
}
