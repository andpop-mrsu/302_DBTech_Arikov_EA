<?php
declare(strict_types=1);

$database = __DIR__ . '/data/students.db';

if (!is_file($database)) {
    $lock = fopen(__DIR__ . '/data/.init.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        throw new RuntimeException('Не удалось получить блокировку базы данных.');
    }

    try {
        if (!is_file($database)) {
            $temporary = tempnam(__DIR__ . '/data', '.students-');
            if ($temporary === false) {
                throw new RuntimeException('Не удалось создать файл базы данных.');
            }

            try {
                $initial = new PDO('sqlite:' . $temporary, null, null, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
                ]);
                $sql = file_get_contents(__DIR__ . '/../Task07/db_init.sql');
                if ($sql === false) {
                    throw new RuntimeException('Не удалось прочитать SQL-сценарий.');
                }

                $initial->exec($sql);
                $initial = null;

                if (!rename($temporary, $database)) {
                    throw new RuntimeException('Не удалось сохранить файл базы данных.');
                }
            } finally {
                if (is_file($temporary)) {
                    unlink($temporary);
                }
            }
        }
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

$db = new PDO('sqlite:' . $database, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
]);
$db->exec('PRAGMA foreign_keys = ON');
$db->exec('PRAGMA busy_timeout = 5000');

function query(string $sql, array $params = []): PDOStatement
{
    global $db;
    $statement = $db->prepare($sql);
    $statement->execute($params);
    return $statement;
}

function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function input(array $source, string $key, string $default = ''): string
{
    return isset($source[$key]) && is_string($source[$key]) ? trim($source[$key]) : $default;
}

function validDate(string $date): bool
{
    if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $date)) {
        return false;
    }

    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $parsed !== false && $parsed->format('Y-m-d') === $date && (int) $parsed->format('Y') > 0;
}

function courseAt(string $date, int $admissionYear): int
{
    return (int) substr($date, 0, 4) - $admissionYear + ((int) substr($date, 5, 2) >= 9 ? 1 : 0);
}

function redirect(string $url): never
{
    header('Location: ' . $url, true, 303);
    exit;
}

function notFound(): never
{
    http_response_code(404);
    exit('Запись не найдена.');
}

function groups(): array
{
    return query('SELECT g.*, n.group_number, n.course_no, p.name AS program_name, p.duration_years
        FROM study_groups g
        JOIN current_groups n USING (group_id, program_id)
        JOIN programs p USING (program_id)
        ORDER BY n.group_number, g.admission_year')->fetchAll();
}

function groupLabel(array $group): string
{
    return $group['group_number'] . ' (' . $group['admission_year'] . ' г. набора)';
}

function fullName(array $student): string
{
    return trim($student['last_name'] . ' ' . $student['first_name'] . ' ' . ($student['patronymic'] ?? ''));
}

function studentById(int $id): array
{
    $student = query('SELECT s.*, g.admission_year, g.group_suffix, p.duration_years,
               n.group_number
        FROM students s
        JOIN study_groups g USING (group_id, program_id)
        JOIN programs p USING (program_id)
        JOIN current_groups n USING (group_id, program_id)
        WHERE s.student_id = ?', [$id])->fetch();

    if (!$student) {
        notFound();
    }

    return $student;
}

function examKey(array $exam): array
{
    return [
        'student' => $exam['student_id'],
        'discipline' => $exam['discipline_id'],
        'semester' => $exam['semester'],
        'attempt' => $exam['attempt_no']
    ];
}
