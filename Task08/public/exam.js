const {students, curriculum} = JSON.parse(document.getElementById('exam-data').textContent);
const group = document.getElementById('group');
const student = document.getElementById('student');
const date = document.getElementById('date');
const discipline = document.getElementById('discipline');
const courseInfo = document.getElementById('course');

function fillStudents() {
    const previous = student.value;
    student.replaceChildren(new Option('Выберите студента', ''));

    for (const item of students) {
        if (String(item.group_id) === group.value) {
            const name = [item.last_name, item.first_name, item.patronymic].filter(Boolean).join(' ');
            student.add(new Option(name, String(item.student_id)));
        }
    }

    if (Array.from(student.options).some(option => option.value === previous)) {
        student.value = previous;
    }
    fillDisciplines();
}

function fillDisciplines() {
    const previous = discipline.value;
    discipline.replaceChildren(new Option('Выберите дисциплину', ''));
    courseInfo.textContent = '';
    const selected = students.find(item => String(item.student_id) === student.value);
    if (!selected || !date.value) {
        courseInfo.textContent = 'Выберите студента и дату, чтобы увидеть дисциплины.';
        return;
    }

    const year = Number(date.value.slice(0, 4));
    const month = Number(date.value.slice(5, 7));
    const course = year - selected.admission_year + (month >= 9 ? 1 : 0);

    if (course < 1 || course > selected.duration_years || date.value > date.max) {
        courseInfo.textContent = 'Укажите дату в период обучения студента.';
        return;
    }

    courseInfo.textContent = 'Курс на дату экзамена: ' + course;

    for (const subject of curriculum) {
        if (subject.program_id === selected.program_id && Math.ceil(subject.semester / 2) === course) {
            discipline.add(new Option(subject.name + ' (семестр ' + subject.semester + ')',
                subject.discipline_id + ':' + subject.semester));
        }
    }

    if (discipline.options.length === 1) {
        courseInfo.textContent += '. В учебном плане нет экзаменов за этот курс.';
    }

    if (Array.from(discipline.options).some(option => option.value === previous)) {
        discipline.value = previous;
    }
}

group.addEventListener('change', fillStudents);
student.addEventListener('change', fillDisciplines);
date.addEventListener('change', fillDisciplines);
fillDisciplines();
