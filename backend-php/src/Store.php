<?php

declare(strict_types=1);

namespace App;

use PDO;

/** All SQL lives here; every query is a prepared statement. */
final class Store
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function migrate(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                email TEXT NOT NULL UNIQUE,
                name TEXT NOT NULL,
                password_hash TEXT NOT NULL,
                created_at TEXT NOT NULL
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS sessions (
                token_hash TEXT PRIMARY KEY,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                expires_at INTEGER NOT NULL
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS records (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                hotel TEXT NOT NULL,
                lead_time INTEGER NOT NULL,
                arrival_date TEXT NOT NULL,
                adr REAL NOT NULL,
                is_canceled INTEGER,
                features_json TEXT NOT NULL
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS predictions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                record_id INTEGER REFERENCES records(id) ON DELETE SET NULL,
                features_json TEXT NOT NULL,
                prediction INTEGER NOT NULL,
                p_not_canceled REAL NOT NULL,
                p_canceled REAL NOT NULL,
                created_at TEXT NOT NULL
            )'
        );
    }

    // ---- users & sessions ------------------------------------------------

    /** @return array{id: int, email: string, name: string, password_hash: string}|null */
    public function findUserByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, email, name, password_hash FROM users WHERE email = :email');
        $stmt->execute([':email' => $email]);

        return $this->user($stmt->fetch());
    }

    public function createUser(string $email, string $name, string $passwordHash): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (email, name, password_hash, created_at) VALUES (:e, :n, :p, :c)'
        );
        $stmt->execute([':e' => $email, ':n' => $name, ':p' => $passwordHash, ':c' => gmdate('c')]);

        return (int) $this->pdo->lastInsertId();
    }

    public function createSession(int $userId, string $tokenHash, int $expiresAt): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO sessions (token_hash, user_id, expires_at) VALUES (:t, :u, :x)'
        );
        $stmt->execute([':t' => $tokenHash, ':u' => $userId, ':x' => $expiresAt]);
    }

    public function deleteSession(string $tokenHash): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM sessions WHERE token_hash = :t');
        $stmt->execute([':t' => $tokenHash]);
    }

    /** @return array{id: int, email: string, name: string, password_hash: string}|null */
    public function userForToken(string $tokenHash, int $now): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT u.id, u.email, u.name, u.password_hash
               FROM sessions s JOIN users u ON u.id = s.user_id
              WHERE s.token_hash = :t AND s.expires_at > :now'
        );
        $stmt->execute([':t' => $tokenHash, ':now' => $now]);

        return $this->user($stmt->fetch());
    }

    // ---- records (research dataset catalogue) -----------------------------

    public function recordCount(): int
    {
        $count = $this->pdo->query('SELECT COUNT(*) FROM records');

        return $count === false ? 0 : (int) $count->fetchColumn();
    }

    /** @param array<string, int|float|string> $features */
    public function insertRecord(array $features, ?int $isCanceled): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO records (hotel, lead_time, arrival_date, adr, is_canceled, features_json)
             VALUES (:h, :l, :d, :a, :c, :j)'
        );
        $stmt->execute([
            ':h' => (string) $features['hotel'],
            ':l' => (int) $features['lead_time'],
            ':d' => sprintf(
                '%s-%s-%02d',
                (string) $features['arrival_date_year'],
                (string) $features['arrival_date_month'],
                (int) $features['arrival_date_day_of_month'],
            ),
            ':a' => (float) $features['adr'],
            ':c' => $isCanceled,
            ':j' => json_encode($features, JSON_THROW_ON_ERROR),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /** @return array{items: list<array<string, mixed>>, total: int} */
    public function recordsPage(int $page, int $perPage, ?string $hotel): array
    {
        $where = $hotel === null ? '' : ' WHERE hotel = :hotel';
        $count = $this->pdo->prepare('SELECT COUNT(*) FROM records' . $where);
        if ($hotel !== null) {
            $count->bindValue(':hotel', $hotel);
        }
        $count->execute();
        $total = (int) $count->fetchColumn();

        $stmt = $this->pdo->prepare(
            'SELECT id, hotel, lead_time, arrival_date, adr, is_canceled FROM records'
            . $where . ' ORDER BY id LIMIT :limit OFFSET :offset'
        );
        if ($hotel !== null) {
            $stmt->bindValue(':hotel', $hotel);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $stmt->execute();

        $items = [];
        foreach ($stmt->fetchAll() as $row) {
            if (is_array($row)) {
                $items[] = $this->castRecord($row);
            }
        }

        return ['items' => $items, 'total' => $total];
    }

    /** @return array<string, mixed>|null summary columns plus decoded `features` */
    public function findRecord(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, hotel, lead_time, arrival_date, adr, is_canceled, features_json FROM records WHERE id = :id'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }
        $record = $this->castRecord($row);
        $features = json_decode((string) ($row['features_json'] ?? ''), true);
        $record['features'] = is_array($features) ? $features : [];

        return $record;
    }

    // ---- predictions -------------------------------------------------------

    /** @param array<string, int|float|string> $features */
    public function createPrediction(
        int $userId,
        ?int $recordId,
        array $features,
        int $prediction,
        float $pNotCanceled,
        float $pCanceled,
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO predictions (user_id, record_id, features_json, prediction, p_not_canceled, p_canceled, created_at)
             VALUES (:u, :r, :f, :p, :n, :c, :t)'
        );
        $stmt->execute([
            ':u' => $userId,
            ':r' => $recordId,
            ':f' => json_encode($features, JSON_THROW_ON_ERROR),
            ':p' => $prediction,
            ':n' => $pNotCanceled,
            ':c' => $pCanceled,
            ':t' => gmdate('c'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /** @return list<array<string, mixed>> */
    public function predictionsForUser(int $userId, int $limit): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, record_id, prediction, p_not_canceled, p_canceled, created_at
               FROM predictions WHERE user_id = :u ORDER BY id DESC LIMIT :limit'
        );
        $stmt->bindValue(':u', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $items = [];
        foreach ($stmt->fetchAll() as $row) {
            if (!is_array($row)) {
                continue;
            }
            $items[] = [
                'id' => (int) $row['id'],
                'record_id' => $row['record_id'] === null ? null : (int) $row['record_id'],
                'prediction' => (int) $row['prediction'],
                'probabilities' => [
                    'not_canceled' => (float) $row['p_not_canceled'],
                    'canceled' => (float) $row['p_canceled'],
                ],
                'created_at' => (string) $row['created_at'],
            ];
        }

        return $items;
    }

    // ---- helpers -----------------------------------------------------------

    /**
     * @param mixed $row
     * @return array{id: int, email: string, name: string, password_hash: string}|null
     */
    private function user(mixed $row): ?array
    {
        if (!is_array($row)) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'email' => (string) $row['email'],
            'name' => (string) $row['name'],
            'password_hash' => (string) $row['password_hash'],
        ];
    }

    /**
     * @param array<mixed> $row
     * @return array<string, mixed>
     */
    private function castRecord(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'hotel' => (string) $row['hotel'],
            'lead_time' => (int) $row['lead_time'],
            'arrival_date' => (string) $row['arrival_date'],
            'adr' => (float) $row['adr'],
            'is_canceled' => $row['is_canceled'] === null ? null : (int) $row['is_canceled'],
        ];
    }
}
