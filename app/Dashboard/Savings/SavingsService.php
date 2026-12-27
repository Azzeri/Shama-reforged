<?php

declare(strict_types=1);

namespace App\Dashboard\Savings;

use App\Dashboard\Game\ValidationError;
use PDO;

/**
 * Oszczędności (przeniesione z timetrackera, bez hasła): salda notowane po przelewach, symulacje celów
 * (kwota i data) i dzień wypłaty. Kwoty w groszach.
 */
final readonly class SavingsService
{
    public const MAX_PAYDAY_DAY = 28;

    private const MAX_NOTE_LENGTH = 250;

    private const MAX_NAME_LENGTH = 60;

    private const DEFAULT_PAYDAY_DAY = 10;

    private const PAYDAY_KEY = 'savings_payday';

    public function __construct(private PDO $pdo) {}

    /** @return array<string, mixed> wszystko, co pokazuje widok */
    public function overview(string $today): array
    {
        $entries = $this->pdo->query('SELECT date, balance_cents, note FROM savings_entries ORDER BY date')->fetchAll();
        $balances = [];
        $rows = [];
        $previous = null;
        foreach ($entries as $e) {
            $balance = (int) $e['balance_cents'];
            $balances[$e['date']] = $balance;
            $rows[] = ['date' => $e['date'], 'balance' => $balance, 'note' => $e['note'], 'change' => $previous === null ? null : $balance - $previous];
            $previous = $balance;
        }
        $payday = $this->payday();
        $goals = $this->pdo->query('SELECT * FROM savings_goals ORDER BY position, id')->fetchAll();

        return [
            'goals' => array_map(static fn (array $g): array => [
                'id' => $g['id'],
                'name' => $g['name'],
                'targetAmount' => (int) $g['target_cents'],
                'targetDate' => $g['target_date'],
                'projection' => SavingsProjection::calculate($balances, (int) $g['target_cents'], $g['target_date'], $payday, $today)->toArray(),
            ], $goals),
            'paydayDay' => $payday,
            'entries' => array_reverse($rows),
        ];
    }

    public function saveEntry(string $date, string $balance, string $note, string $today): void
    {
        $amount = self::parseAmount($balance);
        if ($amount === null) {
            throw new ValidationError('Podaj saldo jako kwotę, np. 25 000 albo 25000,50');
        }
        if (! self::isDate($date) || $date > $today) {
            throw new ValidationError('Podaj datę nie późniejszą niż dzisiaj');
        }
        $this->pdo->prepare('REPLACE INTO savings_entries (date, balance_cents, note) VALUES (?, ?, ?)')
            ->execute([$date, $amount, mb_substr(trim($note), 0, self::MAX_NOTE_LENGTH)]);
    }

    public function deleteEntry(string $date): void
    {
        $this->pdo->prepare('DELETE FROM savings_entries WHERE date = ?')->execute([$date]);
    }

    public function createGoal(string $name, string $targetAmount, string $targetDate): string
    {
        [$name, $amount, $date] = self::goalFields($name, $targetAmount, $targetDate);
        $id = 'g_'.bin2hex(random_bytes(6));
        $position = (int) $this->pdo->query('SELECT COALESCE(MAX(position), -1) + 1 FROM savings_goals')->fetchColumn();
        $this->insertGoal($id, $name, $amount, $date, $position);

        return $id;
    }

    public function updateGoal(string $id, string $name, string $targetAmount, string $targetDate): void
    {
        [$name, $amount, $date] = self::goalFields($name, $targetAmount, $targetDate);
        $stmt = $this->pdo->prepare('UPDATE savings_goals SET name = ?, target_cents = ?, target_date = ? WHERE id = ?');
        $stmt->execute([$name, $amount, $date, $id]);
        if ($stmt->rowCount() === 0) {
            throw new ValidationError('Nie ma takiej symulacji');
        }
    }

    public function deleteGoal(string $id): void
    {
        if ((int) $this->pdo->query('SELECT COUNT(*) FROM savings_goals')->fetchColumn() <= 1) {
            throw new ValidationError('Ostatniej symulacji nie można usunąć');
        }
        $this->pdo->prepare('DELETE FROM savings_goals WHERE id = ?')->execute([$id]);
    }

    /** @param list<string> $ids */
    public function reorderGoals(array $ids): void
    {
        $stmt = $this->pdo->prepare('UPDATE savings_goals SET position = ? WHERE id = ?');
        foreach (array_values(array_unique($ids)) as $position => $id) {
            $stmt->execute([$position, $id]);
        }
    }

    public function savePayday(mixed $day): void
    {
        $payday = filter_var($day, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_PAYDAY_DAY]]);
        if ($payday === false) {
            throw new ValidationError('Dzień wypłaty musi być liczbą od 1 do 28');
        }
        $this->pdo->prepare('REPLACE INTO dashboard_settings (name, value) VALUES (?, ?)')->execute([self::PAYDAY_KEY, (string) $payday]);
    }

    /**
     * Import z pliku savings.json timetrackera (bez hasła i sesji). Dopisuje symulacje, których jeszcze nie ma,
     * i wpisy salda (ta sama data nadpisuje).
     *
     * @param  array<string, mixed>  $data
     * @return array{goals: int, entries: int}
     */
    public function import(array $data): array
    {
        $own = ! $this->pdo->inTransaction();
        if ($own) {
            $this->pdo->beginTransaction();
        }
        $goals = 0;
        $exists = $this->pdo->prepare('SELECT 1 FROM savings_goals WHERE id = ?');
        $position = (int) $this->pdo->query('SELECT COALESCE(MAX(position), -1) + 1 FROM savings_goals')->fetchColumn();
        foreach ($data['goals'] ?? [] as $g) {
            $exists->execute([$g['id']]);
            if ($exists->fetchColumn() === false) {
                $this->insertGoal((string) $g['id'], (string) $g['name'], (int) $g['targetAmount'], (string) $g['targetDate'], $position++);
                $goals++;
            }
        }
        $entry = $this->pdo->prepare('REPLACE INTO savings_entries (date, balance_cents, note) VALUES (?, ?, ?)');
        foreach ($data['entries'] ?? [] as $date => $e) {
            $entry->execute([(string) $date, (int) $e['balance'], (string) ($e['note'] ?? '')]);
        }
        if (isset($data['paydayDay'])) {
            $this->savePayday($data['paydayDay']);
        }
        if ($own) {
            $this->pdo->commit();
        }

        return ['goals' => $goals, 'entries' => count($data['entries'] ?? [])];
    }

    private function payday(): int
    {
        $stmt = $this->pdo->prepare('SELECT value FROM dashboard_settings WHERE name = ?');
        $stmt->execute([self::PAYDAY_KEY]);
        $value = $stmt->fetchColumn();

        return $value === false ? self::DEFAULT_PAYDAY_DAY : (int) $value;
    }

    private function insertGoal(string $id, string $name, int $amount, string $date, int $position): void
    {
        $this->pdo->prepare('INSERT INTO savings_goals (id, name, target_cents, target_date, position) VALUES (?, ?, ?, ?, ?)')
            ->execute([$id, $name, $amount, $date, $position]);
    }

    /** @return array{0: string, 1: int, 2: string} */
    private static function goalFields(string $name, string $targetAmount, string $targetDate): array
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        $amount = self::parseAmount($targetAmount);
        if ($name === '' || mb_strlen($name) > self::MAX_NAME_LENGTH) {
            throw new ValidationError('Podaj nazwę symulacji (do 60 znaków)');
        }
        if ($amount === null || $amount === 0) {
            throw new ValidationError('Podaj kwotę celu większą od zera');
        }
        if (! self::isDate($targetDate)) {
            throw new ValidationError('Podaj poprawną datę celu');
        }

        return [$name, $amount, $targetDate];
    }

    /** „25 000”, „25000,50”, „25000.5 zł” → grosze; null, gdy to nie kwota */
    private static function parseAmount(string $text): ?int
    {
        $normalized = str_replace([' ', "\u{a0}", 'zł', 'PLN', ','], ['', '', '', '', '.'], trim($text));
        if (! is_numeric($normalized) || (float) $normalized < 0) {
            return null;
        }

        return (int) round((float) $normalized * 100);
    }

    private static function isDate(string $date): bool
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $d !== false && $d->format('Y-m-d') === $date;
    }
}
