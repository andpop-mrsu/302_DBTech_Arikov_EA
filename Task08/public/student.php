<?php
require __DIR__ . '/../db.php';

$id = (int) input($_GET, 'id');
$deleting = input($_GET, 'delete') === '1';
$student = $id ? studentById($id) : [
    'group_id' => input($_GET, 'group'),
    'last_name' => '',
    'first_name' => '',
    'patronymic' => '',
    'birth_date' => '',
    'sex' => 'М'
];
$groups = groups();
$error = '';
$title = $deleting ? 'Удаление студента' : ($id ? 'Редактирование студента' : 'Добавление студента');

if ($deleting && !$id) {
    notFound();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($deleting) {
        try {
            $db->beginTransaction();
            query('DELETE FROM assessments WHERE student_id = ?', [$id]);
            query('DELETE FROM students WHERE student_id = ?', [$id]);
            $db->commit();
            redirect('index.php');
        } catch (PDOException $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $error = 'Не удалось удалить студента.';
        }
    } else {
        $student = [
            'group_id' => input($_POST, 'group_id'),
            'last_name' => input($_POST, 'last_name'),
            'first_name' => input($_POST, 'first_name'),
            'patronymic' => input($_POST, 'patronymic'),
            'birth_date' => input($_POST, 'birth_date'),
            'sex' => input($_POST, 'sex')
        ];
        $group = query('SELECT g.*, p.duration_years
            FROM study_groups g JOIN programs p USING (program_id)
            WHERE g.group_id = ?', [$student['group_id']])->fetch();

        if (!$group || $student['last_name'] === '' || $student['first_name'] === ''
            || !validDate($student['birth_date']) || $student['birth_date'] > date('Y-m-d')
            || !in_array($student['sex'], ['М', 'Ж'], true)) {
            $error = 'Заполните обязательные поля корректными значениями.';
        } else {
            try {
                $db->beginTransaction();

                if ($id) {
                    $assessments = query('SELECT program_id, semester, assessed_on FROM assessments
                        WHERE student_id = ?', [$id])->fetchAll();

                    foreach ($assessments as $assessment) {
                        $course = courseAt($assessment['assessed_on'], $group['admission_year']);
                        if ($assessment['program_id'] !== $group['program_id']
                            || $course !== intdiv($assessment['semester'] + 1, 2)) {
                            throw new DomainException('Выбранная группа не соответствует уже сохранённым результатам аттестаций.');
                        }
                    }
                }

                $values = [
                    $group['group_id'], $group['program_id'], $student['last_name'],
                    $student['first_name'], $student['patronymic'] ?: null,
                    $student['birth_date'], $student['sex']
                ];

                if ($id) {
                    query('UPDATE students SET group_id = ?, program_id = ?, last_name = ?,
                        first_name = ?, patronymic = ?, birth_date = ?, sex = ?
                        WHERE student_id = ?', [...$values, $id]);
                } else {
                    query('INSERT INTO students (group_id, program_id, last_name, first_name,
                        patronymic, birth_date, sex) VALUES (?, ?, ?, ?, ?, ?, ?)', $values);
                }
                $db->commit();
                redirect('index.php');
            } catch (DomainException | PDOException $exception) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                $error = $exception instanceof DomainException
                    ? $exception->getMessage() : 'Не удалось сохранить данные студента.';
            }
        }
    }
}

require __DIR__ . '/../templates/header.php';
?>
<?php if ($error): ?>
    <p class="error" role="alert"><?= h($error) ?></p>
<?php endif; ?>
<form method="post" class="editor">
    <?php if ($deleting): ?>
        <p>Удалить студента <?= h(fullName($student)) ?> и все его результаты аттестаций?</p>
        <button class="delete">Удалить</button>
    <?php else: ?>
        <label>Группа
            <select name="group_id" required>
                <option value="">Выберите группу</option>
                <?php foreach ($groups as $group): ?>
                    <option value="<?= h($group['group_id']) ?>" <?= (string) $student['group_id'] === (string) $group['group_id'] ? 'selected' : '' ?>><?= h(groupLabel($group)) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Фамилия <input name="last_name" value="<?= h($student['last_name']) ?>" required></label>
        <label>Имя <input name="first_name" value="<?= h($student['first_name']) ?>" required></label>
        <label>Отчество <input name="patronymic" value="<?= h($student['patronymic']) ?>"></label>
        <label>Дата рождения <input type="date" name="birth_date" max="<?= h(date('Y-m-d')) ?>" value="<?= h($student['birth_date']) ?>" required></label>
        <fieldset>
            <legend>Пол</legend>
            <label><input type="radio" name="sex" value="М" <?= $student['sex'] === 'М' ? 'checked' : '' ?> required> Мужской</label>
            <label><input type="radio" name="sex" value="Ж" <?= $student['sex'] === 'Ж' ? 'checked' : '' ?> required> Женский</label>
        </fieldset>
        <button>Сохранить</button>
    <?php endif; ?>
    <a class="cancel" href="index.php">Отмена</a>
</form>
<?php require __DIR__ . '/../templates/footer.php'; ?>
