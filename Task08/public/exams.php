<?php
require __DIR__ . '/../db.php';

$id = (int) input($_GET, 'student');
$student = studentById($id);
$title = 'Результаты экзаменов';
$exams = query('SELECT a.*, d.name AS discipline_name
    FROM assessments a JOIN disciplines d USING (discipline_id)
    WHERE a.student_id = ? AND a.assessment_type = ?
    ORDER BY a.assessed_on, d.name, a.semester, a.attempt_no', [$id, 'exam'])->fetchAll();

require __DIR__ . '/../templates/header.php';
?>
<p><a href="index.php">Все студенты</a></p>
<h2><?= h(fullName($student)) ?> — группа <?= h($student['group_number']) ?></h2>
<div class="table-wrap">
<table>
    <thead>
        <tr><th>Дата</th><th>Группа на дату экзамена</th><th>Дисциплина</th><th>Семестр</th><th>Попытка</th><th>Баллы</th><th>Оценка</th><th>Действия</th></tr>
    </thead>
    <tbody>
        <?php foreach ($exams as $exam): ?>
            <tr>
                <td><?= h($exam['assessed_on']) ?></td>
                <td><?= h(courseAt($exam['assessed_on'], $student['admission_year']) * 100 + $student['group_suffix']) ?></td>
                <td><?= h($exam['discipline_name']) ?></td>
                <td><?= h($exam['semester']) ?></td>
                <td><?= h($exam['attempt_no']) ?></td>
                <td><?= h($exam['points']) ?></td>
                <td><?= h($exam['exam_grade']) ?></td>
                <td class="actions">
                    <a href="exam.php?<?= h(http_build_query(examKey($exam))) ?>">Редактировать</a>
                    <a class="danger" href="exam.php?<?= h(http_build_query(examKey($exam) + ['delete' => 1])) ?>">Удалить</a>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$exams): ?>
            <tr><td colspan="8">Экзамены пока не добавлены.</td></tr>
        <?php endif; ?>
    </tbody>
</table>
</div>
<a class="button" href="exam.php?student=<?= h($id) ?>">Добавить</a>
<?php require __DIR__ . '/../templates/footer.php'; ?>
