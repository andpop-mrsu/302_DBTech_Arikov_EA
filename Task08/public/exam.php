<?php
require __DIR__ . '/../db.php';

$originalStudent = (int) input($_GET, 'student');
$student = studentById($originalStudent);
$editing = input($_GET, 'attempt') !== '';
$deleting = input($_GET, 'delete') === '1';
$key = [
    $originalStudent,
    (int) input($_GET, 'discipline'),
    (int) input($_GET, 'semester'),
    (int) input($_GET, 'attempt'),
    'exam'
];
$original = null;

if ($editing) {
    $original = query('SELECT a.*, d.name AS discipline_name
        FROM assessments a JOIN disciplines d USING (discipline_id)
        WHERE student_id = ? AND discipline_id = ? AND semester = ?
        AND attempt_no = ? AND assessment_type = ?', $key)->fetch();

    if (!$original) {
        notFound();
    }
}

if ($deleting && !$editing) {
    notFound();
}

$groups = groups();
$students = query('SELECT s.*, g.admission_year, p.duration_years
    FROM students s
    JOIN study_groups g USING (group_id, program_id)
    JOIN programs p USING (program_id)
    ORDER BY s.last_name, s.first_name, s.patronymic')->fetchAll();
$curriculum = query('SELECT c.program_id, c.discipline_id, c.semester, d.name
    FROM curriculum c JOIN disciplines d USING (discipline_id)
    WHERE c.assessment_type = ? ORDER BY d.name, c.semester', ['exam'])->fetchAll();

$form = [
    'group_id' => (string) $student['group_id'],
    'student_id' => (string) $student['student_id'],
    'assessed_on' => $original['assessed_on'] ?? '',
    'discipline' => $original ? $original['discipline_id'] . ':' . $original['semester'] : '',
    'points' => $original['points'] ?? '',
    'exam_grade' => $original['exam_grade'] ?? ''
];
$error = '';
$title = $deleting ? 'Удаление экзамена' : ($editing ? 'Редактирование экзамена' : 'Добавление экзамена');
$back = 'exams.php?student=' . $originalStudent;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($deleting) {
        try {
            query('DELETE FROM assessments
                WHERE student_id = ? AND discipline_id = ? AND semester = ?
                AND attempt_no = ? AND assessment_type = ?', $key);
            redirect($back);
        } catch (PDOException $exception) {
            $error = 'Не удалось удалить результат экзамена.';
        }
    } else {
        foreach ($form as $field => $value) {
            $form[$field] = input($_POST, $field);
        }

        $target = query('SELECT s.*, g.admission_year, p.duration_years
            FROM students s JOIN study_groups g USING (group_id, program_id)
            JOIN programs p USING (program_id)
            WHERE s.student_id = ? AND s.group_id = ?',
            [$form['student_id'], $form['group_id']])->fetch();

        [$discipline, $semester] = array_pad(explode(':', $form['discipline'], 2), 2, '');
        $date = $form['assessed_on'];
        $points = filter_var($form['points'], FILTER_VALIDATE_INT);
        $grade = filter_var($form['exam_grade'], FILTER_VALIDATE_INT);
        $course = $target && validDate($date) ? courseAt($date, $target['admission_year']) : 0;
        $subject = $target ? query('SELECT * FROM curriculum
            WHERE program_id = ? AND discipline_id = ? AND semester = ? AND assessment_type = ?',
            [$target['program_id'], $discipline, $semester, 'exam'])->fetch() : false;

        if (!$target || !validDate($date) || $date > date('Y-m-d')
            || $course < 1 || $course > $target['duration_years']) {
            $error = 'Выберите группу, студента и дату экзамена в период его обучения.';
        } elseif (!$subject || intdiv($subject['semester'] + 1, 2) !== $course) {
            $error = 'Дисциплина должна соответствовать направлению и курсу студента на дату экзамена.';
        } elseif ($points === false || $points < 0 || $points > 100
            || $grade === false || $grade < 2 || $grade > 5) {
            $error = 'Укажите баллы от 0 до 100 и оценку от 2 до 5.';
        } else {
            try {
                $db->beginTransaction();
                $destination = [
                    $target['student_id'], $target['program_id'],
                    $subject['discipline_id'], $subject['semester']
                ];

                if ($editing && $destination === [
                    $original['student_id'], $original['program_id'],
                    $original['discipline_id'], $original['semester']
                ]) {
                    $attempt = $original['attempt_no'];
                } else {
                    $attempt = query('SELECT COALESCE(MAX(attempt_no), 0) + 1 FROM assessments
                        WHERE student_id = ? AND program_id = ? AND discipline_id = ? AND semester = ?',
                        $destination)->fetchColumn();
                }

                if ($editing) {
                    query('UPDATE assessments SET student_id = ?, program_id = ?, discipline_id = ?,
                        semester = ?, attempt_no = ?, assessed_on = ?, points = ?, exam_grade = ?
                        WHERE student_id = ? AND discipline_id = ? AND semester = ?
                        AND attempt_no = ? AND assessment_type = ?',
                        [...$destination, $attempt, $date, $points, $grade, ...$key]);
                } else {
                    query('INSERT INTO assessments (student_id, program_id, discipline_id, semester,
                        attempt_no, assessment_type, assessed_on, points, exam_grade, is_passed)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NULL)',
                        [...$destination, $attempt, 'exam', $date, $points, $grade]);
                }
                $db->commit();
                redirect('exams.php?student=' . $target['student_id']);
            } catch (PDOException $exception) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                $error = 'Не удалось сохранить результат экзамена.';
            }
        }
    }
}

$selectedStudent = null;
foreach ($students as $candidate) {
    if ((string) $candidate['student_id'] === $form['student_id']
        && (string) $candidate['group_id'] === $form['group_id']) {
        $selectedStudent = $candidate;
        break;
    }
}
$selectedCourse = $selectedStudent && validDate($form['assessed_on'])
    ? courseAt($form['assessed_on'], $selectedStudent['admission_year']) : 0;

require __DIR__ . '/../templates/header.php';
?>
<p><a href="<?= h($back) ?>">Результаты экзаменов</a></p>
<?php if ($error): ?>
    <p class="error" role="alert"><?= h($error) ?></p>
<?php endif; ?>
<form method="post" class="editor">
    <?php if ($deleting): ?>
        <p>Удалить экзамен «<?= h($original['discipline_name']) ?>» от <?= h($original['assessed_on']) ?> студента <?= h(fullName($student)) ?>?</p>
        <button class="delete">Удалить</button>
    <?php else: ?>
        <label>Группа
            <select name="group_id" id="group" required>
                <option value="">Выберите группу</option>
                <?php foreach ($groups as $group): ?>
                    <option value="<?= h($group['group_id']) ?>" <?= $form['group_id'] === (string) $group['group_id'] ? 'selected' : '' ?>><?= h(groupLabel($group)) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Студент
            <select name="student_id" id="student" required>
                <option value="">Выберите студента</option>
                <?php foreach ($students as $candidate): ?>
                    <?php if ((string) $candidate['group_id'] === $form['group_id']): ?>
                        <option value="<?= h($candidate['student_id']) ?>" <?= $form['student_id'] === (string) $candidate['student_id'] ? 'selected' : '' ?>><?= h(fullName($candidate)) ?></option>
                    <?php endif; ?>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Дата экзамена
            <input id="date" type="date" name="assessed_on" value="<?= h($form['assessed_on']) ?>" max="<?= h(date('Y-m-d')) ?>" required>
        </label>
        <p id="course" aria-live="polite"></p>
        <label>Дисциплина
            <select name="discipline" id="discipline" required>
                <option value="">Выберите дисциплину</option>
                <?php foreach ($curriculum as $subject): ?>
                    <?php if ($selectedStudent && $subject['program_id'] === $selectedStudent['program_id'] && intdiv($subject['semester'] + 1, 2) === $selectedCourse): ?>
                        <?php $value = $subject['discipline_id'] . ':' . $subject['semester']; ?>
                        <option value="<?= h($value) ?>" <?= $form['discipline'] === $value ? 'selected' : '' ?>><?= h($subject['name']) ?> (семестр <?= h($subject['semester']) ?>)</option>
                    <?php endif; ?>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Баллы <input type="number" name="points" min="0" max="100" step="1" value="<?= h($form['points']) ?>" required></label>
        <label>Оценка
            <select name="exam_grade" required>
                <option value="">Выберите оценку</option>
                <?php for ($grade = 2; $grade <= 5; $grade++): ?>
                    <option value="<?= $grade ?>" <?= (string) $form['exam_grade'] === (string) $grade ? 'selected' : '' ?>><?= $grade ?></option>
                <?php endfor; ?>
            </select>
        </label>
        <button>Сохранить</button>
    <?php endif; ?>
    <a class="cancel" href="<?= h($back) ?>">Отмена</a>
</form>
<?php if (!$deleting): ?>
    <script type="application/json" id="exam-data"><?= json_encode(['students' => $students, 'curriculum' => $curriculum], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) ?></script>
    <script src="exam.js"></script>
<?php endif; ?>
<?php require __DIR__ . '/../templates/footer.php'; ?>
