<?php
require __DIR__ . '/../db.php';

$title = 'Студенты';
$groups = query('SELECT DISTINCT group_number FROM current_groups ORDER BY group_number')->fetchAll();
$groupNumber = input($_GET, 'group');
$students = query('SELECT s.*, g.admission_year, n.group_number
    FROM students s
    JOIN study_groups g USING (group_id, program_id)
    JOIN current_groups n USING (group_id, program_id)
    WHERE (? = \'\') OR CAST(n.group_number AS TEXT) = ?
    ORDER BY n.group_number, s.last_name, s.first_name, s.patronymic, s.student_id',
    [$groupNumber, $groupNumber])->fetchAll();

require __DIR__ . '/../templates/header.php';
?>
<form method="get" class="filter">
    <label for="group">Группа</label>
    <select name="group" id="group">
        <option value="">Все группы</option>
        <?php foreach ($groups as $group): ?>
            <option value="<?= h($group['group_number']) ?>" <?= $groupNumber === (string) $group['group_number'] ? 'selected' : '' ?>><?= h($group['group_number']) ?></option>
        <?php endforeach; ?>
    </select>
    <button>Показать</button>
</form>
<div class="table-wrap">
<table>
    <thead>
        <tr><th>Группа</th><th>ФИО</th><th>Дата рождения</th><th>Пол</th><th>Действия</th></tr>
    </thead>
    <tbody>
        <?php foreach ($students as $student): ?>
            <tr>
                <td><?= h($student['group_number']) ?></td>
                <td><?= h(fullName($student)) ?></td>
                <td><?= h($student['birth_date']) ?></td>
                <td><?= h($student['sex']) ?></td>
                <td class="actions">
                    <a href="student.php?id=<?= h($student['student_id']) ?>">Редактировать</a>
                    <a class="danger" href="student.php?id=<?= h($student['student_id']) ?>&amp;delete=1">Удалить</a>
                    <a href="exams.php?student=<?= h($student['student_id']) ?>">Результаты экзаменов</a>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$students): ?>
            <tr><td colspan="5">Студенты не найдены.</td></tr>
        <?php endif; ?>
    </tbody>
</table>
</div>
<a class="button" href="student.php">Добавить</a>
<?php require __DIR__ . '/../templates/footer.php'; ?>
