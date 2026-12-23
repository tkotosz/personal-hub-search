<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\DocumentKey;
use App\Domain\InvalidDocument;
use App\Domain\Meaning\Meaning;
use App\Domain\Meaning\Meanings;
use App\Domain\Meaning\Waiting;
use PDO;
use PDOException;
use RuntimeException;

use function Safe\base64_decode;
use function Safe\json_decode;
use function Safe\json_encode;
use function Safe\unpack;

/** The passages and their vectors in the service's PostgreSQL database (`migrations/002-meanings.sql`). */
final readonly class PostgresMeanings implements Meanings
{
    public function __construct(private PDO $pdo)
    {
    }

    public function replace(DocumentKey $key, array $passages): ?Meaning
    {
        $named = [$key->service, $key->type, $key->id];
        if ($passages === []) {
            $this->run('DELETE FROM meanings WHERE service = ? AND type = ? AND id = ?', $named);

            return null;
        }
        // the vectors stay while the passages do
        $row = $this->run(
            'INSERT INTO meanings (service, type, id, passages) VALUES (?, ?, ?, ?) '
            . 'ON CONFLICT (service, type, id) DO UPDATE SET passages = EXCLUDED.passages, '
            . 'model = CASE WHEN meanings.passages = EXCLUDED.passages THEN meanings.model END, '
            . 'vectors = CASE WHEN meanings.passages = EXCLUDED.passages THEN meanings.vectors END '
            . 'RETURNING model, vectors',
            [...$named, self::json($passages)],
        )[0] ?? [];
        $model = $row['model'] ?? null;
        $vectors = $row['vectors'] ?? null;

        return is_string($model) && is_string($vectors)
            ? new Meaning($model, self::read($vectors, count($passages)))
            : null;
    }

    public function next(): ?Waiting
    {
        $row = $this->run(
            'SELECT service, type, id, passages FROM meanings WHERE vectors IS NULL ORDER BY service, type, id LIMIT 1',
            [],
        )[0] ?? null;
        if ($row === null) {
            return null;
        }
        $key = DocumentKey::from(
            is_string($row['service'] ?? null) ? $row['service'] : '',
            $row['type'] ?? null,
            $row['id'] ?? null,
        );
        $passages = json_decode(is_string($row['passages'] ?? null) ? $row['passages'] : '', true);
        $texts = is_array($passages) ? array_values(array_filter($passages, is_string(...))) : [];
        if ($key instanceof InvalidDocument || $texts === []) {
            throw new RuntimeException('A stored document waiting for its meaning has no valid key or no passages');
        }

        return new Waiting($key, $texts);
    }

    public function keep(Waiting $waiting, Meaning $meaning): void
    {
        $this->run(
            'UPDATE meanings SET model = ?, vectors = ? WHERE service = ? AND type = ? AND id = ? AND passages = ?',
            [
                $meaning->model,
                self::written($meaning->vectors),
                $waiting->key->service,
                $waiting->key->type,
                $waiting->key->id,
                self::json($waiting->passages),
            ],
        );
    }

    public function forgetOtherModels(string $model): int
    {
        return count($this->run(
            'UPDATE meanings SET model = NULL, vectors = NULL WHERE model <> ? RETURNING id',
            [$model],
        ));
    }

    /**
     * @param list<string> $parameters
     * @return list<array<array-key, mixed>>
     */
    private function run(string $sql, array $parameters): array
    {
        try {
            $statement = $this->pdo->prepare($sql);
            $statement->execute($parameters);
            $rows = [];
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $rows[] = is_array($row) ? $row : [];
            }

            return $rows;
        } catch (PDOException $exception) {
            throw new RuntimeException("The meanings could not be used: {$exception->getMessage()}", 0, $exception);
        }
    }

    /** @param list<string> $passages */
    private static function json(array $passages): string
    {
        return json_encode($passages, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @param non-empty-list<non-empty-list<float>> $vectors */
    private static function written(array $vectors): string
    {
        return base64_encode(implode('', array_map(static fn (array $v): string => pack('g*', ...$v), $vectors)));
    }

    /** @return non-empty-list<non-empty-list<float>> */
    private static function read(string $vectors, int $count): array
    {
        $numbers = array_values(array_filter(unpack('g*', base64_decode($vectors, true)), is_float(...)));
        $size = intdiv(count($numbers), max(1, $count));
        if ($size < 1 || $size * $count !== count($numbers)) {
            throw new RuntimeException("The stored vectors are not $count vectors of one size");
        }

        $read = array_chunk($numbers, $size);

        return $read === [] ? throw new RuntimeException('There are no stored vectors') : $read;
    }
}
