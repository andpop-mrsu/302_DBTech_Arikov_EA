-- Лабораторная работа 7. Учет успеваемости студентов ФМиИТ.
-- Для каждого нового подключения SQLite следует включать foreign_keys.
PRAGMA foreign_keys = ON;

BEGIN;

CREATE TABLE programs (
    program_id INTEGER PRIMARY KEY,
    code TEXT NOT NULL UNIQUE CHECK (length(trim(code)) > 0),
    name TEXT NOT NULL CHECK (length(trim(name)) > 0),
    duration_years INTEGER NOT NULL CHECK (duration_years BETWEEN 1 AND 9)
) STRICT;

CREATE TABLE disciplines (
    discipline_id INTEGER PRIMARY KEY,
    name TEXT NOT NULL UNIQUE CHECK (length(trim(name)) > 0)
) STRICT;

-- Суффикс — две последние цифры номера группы, общие для всех ее курсов.
CREATE TABLE study_groups (
    group_id INTEGER PRIMARY KEY,
    program_id INTEGER NOT NULL,
    admission_year INTEGER NOT NULL CHECK (admission_year BETWEEN 1900 AND 9990),
    group_suffix INTEGER NOT NULL CHECK (group_suffix BETWEEN 1 AND 99),
    UNIQUE (admission_year, group_suffix),
    UNIQUE (group_id, program_id),
    FOREIGN KEY (program_id) REFERENCES programs (program_id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) STRICT;

CREATE TABLE students (
    student_id INTEGER PRIMARY KEY,
    group_id INTEGER NOT NULL,
    program_id INTEGER NOT NULL,
    last_name TEXT NOT NULL CHECK (length(trim(last_name)) > 0),
    first_name TEXT NOT NULL CHECK (length(trim(first_name)) > 0),
    patronymic TEXT CHECK (length(trim(patronymic)) > 0),
    birth_date TEXT NOT NULL CHECK (
        birth_date GLOB '[0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9]'
        AND date(birth_date, '+0 days') IS birth_date
    ),
    sex TEXT NOT NULL CHECK (sex IN ('М', 'Ж')),
    UNIQUE (student_id, program_id),
    FOREIGN KEY (group_id, program_id) REFERENCES study_groups (group_id, program_id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) STRICT;

CREATE TABLE curriculum (
    program_id INTEGER NOT NULL,
    discipline_id INTEGER NOT NULL,
    semester INTEGER NOT NULL CHECK (semester BETWEEN 1 AND 18),
    lecture_hours INTEGER NOT NULL DEFAULT 0 CHECK (lecture_hours >= 0),
    practice_hours INTEGER NOT NULL DEFAULT 0 CHECK (practice_hours >= 0),
    assessment_type TEXT NOT NULL CHECK (assessment_type IN ('exam', 'credit')),
    CHECK (lecture_hours > 0 OR practice_hours > 0),
    PRIMARY KEY (program_id, discipline_id, semester),
    UNIQUE (program_id, discipline_id, semester, assessment_type),
    FOREIGN KEY (program_id) REFERENCES programs (program_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (discipline_id) REFERENCES disciplines (discipline_id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) STRICT;

-- Общий program_id связывает студента с его планом. Вид аттестации
-- в результате должен совпадать с видом аттестации в учебном плане.
CREATE TABLE assessments (
    student_id INTEGER NOT NULL,
    program_id INTEGER NOT NULL,
    discipline_id INTEGER NOT NULL,
    semester INTEGER NOT NULL,
    attempt_no INTEGER NOT NULL DEFAULT 1 CHECK (attempt_no > 0),
    assessment_type TEXT NOT NULL,
    assessed_on TEXT NOT NULL CHECK (
        assessed_on GLOB '[0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9]'
        AND date(assessed_on, '+0 days') IS assessed_on
    ),
    points INTEGER NOT NULL CHECK (points BETWEEN 0 AND 100),
    exam_grade INTEGER,
    is_passed INTEGER,
    CHECK (
        (assessment_type = 'exam'
            AND exam_grade IS NOT NULL AND exam_grade BETWEEN 2 AND 5
            AND is_passed IS NULL)
        OR
        (assessment_type = 'credit'
            AND is_passed IS NOT NULL AND is_passed IN (0, 1)
            AND exam_grade IS NULL)
    ),
    PRIMARY KEY (student_id, program_id, discipline_id, semester, attempt_no),
    FOREIGN KEY (student_id, program_id) REFERENCES students (student_id, program_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (program_id, discipline_id, semester, assessment_type)
        REFERENCES curriculum (program_id, discipline_id, semester, assessment_type)
        ON UPDATE CASCADE ON DELETE RESTRICT
) STRICT;

CREATE INDEX study_groups_program_idx ON study_groups (program_id);
CREATE INDEX students_group_idx ON students (group_id, program_id);
CREATE INDEX curriculum_discipline_idx ON curriculum (discipline_id);
CREATE INDEX assessments_curriculum_idx
    ON assessments (program_id, discipline_id, semester, assessment_type);

CREATE TRIGGER curriculum_semester_insert
BEFORE INSERT ON curriculum
WHEN NEW.semester > (SELECT duration_years * 2 FROM programs WHERE program_id = NEW.program_id)
BEGIN
    SELECT RAISE(ABORT, 'Семестр выходит за пределы срока обучения');
END;

CREATE TRIGGER curriculum_semester_update
BEFORE UPDATE OF semester, program_id ON curriculum
WHEN NEW.semester > (SELECT duration_years * 2 FROM programs WHERE program_id = NEW.program_id)
BEGIN
    SELECT RAISE(ABORT, 'Семестр выходит за пределы срока обучения');
END;

CREATE TRIGGER programs_duration_update
BEFORE UPDATE OF duration_years ON programs
WHEN EXISTS (
    SELECT 1 FROM curriculum
    WHERE program_id = OLD.program_id AND semester > NEW.duration_years * 2
)
BEGIN
    SELECT RAISE(ABORT, 'Срок обучения короче учебного плана');
END;

-- Интервалы номеров по учебным годам. NULL означает бессрочный интервал.
-- Для исторического отчета достаточно подставить нужный начальный год интервала.
CREATE VIEW group_number_periods AS
WITH RECURSIVE courses(course_no) AS (
    VALUES (1)
    UNION ALL
    SELECT course_no + 1 FROM courses WHERE course_no < 9
)
SELECT g.group_id, g.program_id, c.course_no,
       g.admission_year + c.course_no - 1 AS from_year,
       CASE WHEN c.course_no < p.duration_years
            THEN g.admission_year + c.course_no - 1
       END AS through_year,
       c.course_no * 100 + g.group_suffix AS group_number
FROM study_groups AS g
JOIN programs AS p USING (program_id)
JOIN courses AS c ON c.course_no <= p.duration_years;

-- Учебный год начинается 1 сентября по местному времени приложения.
CREATE VIEW current_groups AS
WITH academic_year(start_year) AS (
    SELECT CAST(strftime('%Y', 'now', 'localtime', 'start of month', '-8 months') AS INTEGER)
)
SELECT n.group_id, n.program_id, n.course_no, n.group_number,
       y.start_year AS academic_year
FROM group_number_periods AS n
JOIN academic_year AS y ON n.from_year <= y.start_year
    AND (n.through_year IS NULL OR y.start_year <= n.through_year);

-- Для сводок и рейтингов берется последняя попытка, для истории — все попытки.
CREATE VIEW final_assessments AS
SELECT a.*
FROM assessments AS a
WHERE NOT EXISTS (
    SELECT 1
    FROM assessments AS later
    WHERE later.student_id = a.student_id
      AND later.program_id = a.program_id
      AND later.discipline_id = a.discipline_id
      AND later.semester = a.semester
      AND later.attempt_no > a.attempt_no
);

INSERT INTO programs (program_id, code, name, duration_years) VALUES
    (1, '01.03.02', 'Прикладная математика и информатика', 4),
    (2, '02.03.02', 'Фундаментальная информатика и информационные технологии', 4);

INSERT INTO disciplines (discipline_id, name) VALUES
    (1, 'Математический анализ'),
    (2, 'Базы данных'),
    (3, 'Программирование');

INSERT INTO study_groups (group_id, program_id, admission_year, group_suffix) VALUES
    (1, 1, 2018, 3),
    (2, 1, 2018, 4),
    (3, 2, 2019, 5),
    (4, 1, 2025, 3);

INSERT INTO students
    (student_id, group_id, program_id, last_name, first_name, patronymic, birth_date, sex)
VALUES
    (1, 1, 1, 'Козлова',   'Анна',    'Олеговна',    '2000-02-29', 'Ж'),
    (2, 1, 1, 'Лебедев',   'Игорь',   'Андреевич',   '1999-10-13', 'М'),
    (3, 1, 1, 'Орлова',    'Дарья',   'Викторовна',  '2000-03-19', 'Ж'),
    (4, 1, 1, 'Соколов',   'Павел',   'Ильич',       '2000-05-24', 'М'),
    (5, 2, 1, 'Белова',    'Елена',   'Сергеевна',   '2000-01-18', 'Ж'),
    (6, 3, 2, 'Волков',    'Максим',  'Дмитриевич',  '2001-08-03', 'М'),
    (7, 3, 2, 'Новикова',  'Мария',   'Ивановна',    '2001-09-11', 'Ж'),
    (8, 4, 1, 'Крылов',    'Матвей',  NULL,          '2007-07-14', 'М');

INSERT INTO curriculum
    (program_id, discipline_id, semester, lecture_hours, practice_hours, assessment_type)
VALUES
    (1, 1, 1, 36, 36, 'exam'),
    (1, 2, 5, 18, 36, 'credit'),
    (1, 2, 6, 36, 36, 'exam'),
    (1, 3, 2,  0, 54, 'credit'),
    (2, 2, 4, 36, 54, 'exam'),
    (2, 3, 1, 18, 36, 'exam');

INSERT INTO assessments
    (student_id, program_id, discipline_id, semester, assessment_type,
     assessed_on, points, exam_grade, is_passed)
VALUES
    (1, 1, 1, 1, 'exam',   '2019-01-18', 95, 5, NULL),
    (2, 1, 1, 1, 'exam',   '2019-01-18', 86, 4, NULL),
    (3, 1, 1, 1, 'exam',   '2019-01-18', 71, 3, NULL),
    (4, 1, 1, 1, 'exam',   '2019-01-18', 38, 2, NULL),
    (5, 1, 1, 1, 'exam',   '2019-01-18', 90, 5, NULL),
    (1, 1, 3, 2, 'credit', '2019-05-26', 91, NULL, 1),
    (2, 1, 3, 2, 'credit', '2019-05-26', 79, NULL, 1),
    (3, 1, 3, 2, 'credit', '2019-05-26', 83, NULL, 1),
    (4, 1, 3, 2, 'credit', '2019-05-26', 45, NULL, 0),
    (5, 1, 3, 2, 'credit', '2019-05-26', 89, NULL, 1),
    (1, 1, 2, 5, 'credit', '2020-12-22', 96, NULL, 1),
    (2, 1, 2, 5, 'credit', '2020-12-22', 92, NULL, 1),
    (3, 1, 2, 5, 'credit', '2020-12-22', 73, NULL, 1),
    (4, 1, 2, 5, 'credit', '2020-12-22', 65, NULL, 1),
    (5, 1, 2, 5, 'credit', '2020-12-22', 99, NULL, 1),
    (1, 1, 2, 6, 'exam',   '2021-06-17', 98, 5, NULL),
    (2, 1, 2, 6, 'exam',   '2021-06-17', 93, 5, NULL),
    (3, 1, 2, 6, 'exam',   '2021-06-17', 80, 4, NULL),
    (4, 1, 2, 6, 'exam',   '2021-06-17', 66, 3, NULL),
    (5, 1, 2, 6, 'exam',   '2021-06-17', 98, 5, NULL),
    (6, 2, 3, 1, 'exam',   '2020-01-21', 87, 4, NULL),
    (7, 2, 3, 1, 'exam',   '2020-01-21', 94, 5, NULL),
    (6, 2, 2, 4, 'exam',   '2021-06-16', 75, 4, NULL);

INSERT INTO assessments
    (student_id, program_id, discipline_id, semester, attempt_no, assessment_type,
     assessed_on, points, exam_grade, is_passed)
VALUES
    (4, 1, 3, 2, 2, 'credit', '2019-06-06', 62, NULL, 1);

COMMIT;
