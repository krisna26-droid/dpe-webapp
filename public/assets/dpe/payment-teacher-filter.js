(function () {
    'use strict';

    for (const form of document.querySelectorAll('[data-teacher-options-url]')) {
        const teacher = form.elements.namedItem('teacher_filter_id');
        const sources = ['branch_id', 'month'].map((name) => form.elements.namedItem(name)).filter(Boolean);
        const status = form.querySelector('[data-teacher-options-status]');
        if (!teacher || sources.length === 0) continue;

        let requestId = 0;
        let controller;
        let selected = teacher.value;
        teacher.addEventListener('change', () => { selected = teacher.value; });

        const loadTeachers = async () => {
            controller?.abort();
            controller = new AbortController();
            const current = ++requestId;
            const url = new URL(form.dataset.teacherOptionsUrl, window.location.href);
            for (const source of sources) {
                if (source.value) url.searchParams.set(source.name, source.value);
            }

            teacher.replaceChildren(new Option('Memuat guru…', ''));
            teacher.disabled = true;
            teacher.setAttribute('aria-busy', 'true');
            if (status) status.hidden = true;

            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: controller.signal });
                if (!response.ok) throw new Error('HTTP ' + response.status);

                const { teachers } = await response.json();
                if (current !== requestId) return;

                teacher.replaceChildren(new Option('Semua guru', ''),
                    ...teachers.map(({ label, id }) => new Option(label, id, false, id === selected)));
                selected = teacher.value;
            } catch (error) {
                if (current !== requestId || error.name === 'AbortError') return;

                teacher.replaceChildren(new Option('Semua guru', ''));
                selected = '';
                if (status) status.hidden = false;
            } finally {
                if (current === requestId) {
                    teacher.disabled = false;
                    teacher.removeAttribute('aria-busy');
                }
            }
        };

        for (const source of sources) source.addEventListener('change', loadTeachers);
    }
})();
