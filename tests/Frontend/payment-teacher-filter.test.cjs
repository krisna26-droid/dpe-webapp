const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');
const { test } = require('node:test');
const { runInNewContext } = require('node:vm');

const script = readFileSync(join(__dirname, '../../public/assets/dpe/payment-teacher-filter.js'), 'utf8');

function setup({ month, selected = '' } = {}) {
    const field = (name, value) => ({
        name, value,
        addEventListener(event, handler) { this[event] = handler; },
    });
    const branch = field('branch_id', '');
    const teacher = Object.assign(field('teacher_filter_id', selected), {
        replaceChildren(...options) {
            this.options = options;
            this.value = options.find((option) => option.selected)?.value ?? options[0].value;
        },
        setAttribute() {},
        removeAttribute() {},
    });
    const monthField = month ? field('month', month) : null;
    const status = { hidden: true };
    const form = {
        dataset: { teacherOptionsUrl: '/teacher-options' },
        elements: { namedItem: (name) => ({ branch_id: branch, teacher_filter_id: teacher, month: monthField }[name]) },
        querySelector: () => status,
    };
    const requests = [];
    const fetch = (url, options) => new Promise((resolve) => requests.push({ url, signal: options.signal, resolve }));
    runInNewContext(script, {
        document: { querySelectorAll: () => [form] },
        window: { location: new URL('https://example.test/admin/monthly-charges') },
        URL, fetch, AbortController,
        Option: function (text, value, defaultSelected, isSelected) { Object.assign(this, { text, value, selected: isSelected }); },
    });
    return { branch, teacher, monthField, status, requests };
}

test('changing branch refreshes teachers for the selected billing month and keeps a valid choice', async () => {
    const { branch, teacher, requests } = setup({ month: '2026-11', selected: 'guru-a' });
    branch.value = 'cabang-1';
    const pending = branch.change();

    assert.equal(teacher.disabled, true);
    assert.equal(requests[0].url.searchParams.get('branch_id'), 'cabang-1');
    assert.equal(requests[0].url.searchParams.get('month'), '2026-11');
    requests[0].resolve({ ok: true, json: async () => ({ teachers: [{ id: 'guru-a', label: 'Guru A' }] }) });
    await pending;
    assert.equal(teacher.value, 'guru-a');
    assert.equal(teacher.disabled, false);
});

test('rapid branch changes discard stale options and reset a teacher from another branch', async () => {
    const { branch, teacher, requests } = setup({ selected: 'guru-a' });
    branch.value = 'cabang-1';
    const old = branch.change();
    branch.value = 'cabang-2';
    const newest = branch.change();

    assert.equal(requests[0].signal.aborted, true);
    assert.equal(requests[1].url.searchParams.has('month'), false);
    requests[1].resolve({ ok: true, json: async () => ({ teachers: [{ id: 'guru-b', label: 'Guru B' }] }) });
    await newest;
    requests[0].resolve({ ok: true, json: async () => ({ teachers: [{ id: 'guru-a', label: 'Guru A' }] }) });
    await old;

    assert.deepEqual(teacher.options.map((option) => option.value), ['', 'guru-b']);
    assert.equal(teacher.value, '');
});

test('an unavailable options request leaves the branch filter usable', async () => {
    const { branch, teacher, status, requests } = setup();
    branch.value = 'cabang-1';
    const pending = branch.change();
    requests[0].resolve({ ok: false, status: 500 });
    await pending;

    assert.equal(teacher.disabled, false);
    assert.equal(teacher.value, '');
    assert.equal(status.hidden, false);
});
