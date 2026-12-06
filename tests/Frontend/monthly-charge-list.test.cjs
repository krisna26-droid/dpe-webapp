const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');
const { runInNewContext } = require('node:vm');

const script = readFileSync(join(__dirname, '../../public/assets/dpe/list-position.js'), 'utf8');

function chargeListPage(href, scrollY = 0, listPosition = 'charge_list', scrollFragment = 'monthly-charge-scroll-') {
    const handlers = {};
    const scrolls = [];
    const replacements = [];
    const document = {
        querySelector: () => ({
            dataset: { listPosition, scrollFragment },
            addEventListener(name, handler) { handlers[name] = handler; },
        }),
    };
    const window = {
        location: new URL(href),
        scrollY,
        history: {
            state: { charges: true },
            replaceState(state, title, url) { replacements.push({ state, url }); },
        },
        addEventListener(name, handler) { handlers[name] = handler; },
        requestAnimationFrame(callback) { callback(); },
        scrollTo(options) { scrolls.push({ ...options }); },
    };
    runInNewContext(script, { document, window, URL });

    return { handlers, scrolls, replacements };
}

test('detail links carry the current scroll position with their existing filter parameters', () => {
    const { handlers } = chargeListPage('https://example.test/admin/monthly-charges?page=2', 1462.2);
    const link = { href: 'https://example.test/admin/monthly-charges/item?charge_list%5Bpage%5D=2&charge_list%5Bq%5D=Ayu' };
    handlers.click({ target: { closest: () => link }, button: 0 });

    const detail = new URL(link.href);
    assert.equal(detail.searchParams.get('charge_list[page]'), '2');
    assert.equal(detail.searchParams.get('charge_list[q]'), 'Ayu');
    assert.equal(detail.searchParams.get('charge_list[scroll_y]'), '1462');
});

test('returning restores the exact vertical position and keeps the applied filters', () => {
    const href = 'https://example.test/superadmin/monthly-charges?month=2026-11&page=2';
    const { handlers, scrolls, replacements } = chargeListPage(href + '#monthly-charge-scroll-1462');
    handlers.pageshow();

    assert.deepEqual(scrolls, [{ top: 1462, behavior: 'instant' }]);
    assert.deepEqual(replacements, [{ state: { charges: true }, url: href }]);
});

test('ordinary links and row anchors retain browser navigation behavior', () => {
    const href = 'https://example.test/admin/monthly-charges?page=2#monthly-charge-item';
    const { handlers, scrolls, replacements } = chargeListPage(href, 125);
    const link = { href: 'https://example.test/admin/monthly-charges/item' };
    handlers.click({ target: { closest: () => link }, button: 0, ctrlKey: true });
    handlers.pageshow();

    assert.equal(link.href, 'https://example.test/admin/monthly-charges/item');
    assert.deepEqual(scrolls, []);
    assert.deepEqual(replacements, []);
});

test('the proof review list captures and restores its own scroll position', () => {
    const href = 'https://example.test/admin/payment-review?status=pending&page=2';
    const { handlers, scrolls, replacements } = chargeListPage(href + '#payment-review-scroll-780', 780, 'review_list', 'payment-review-scroll-');
    const link = { href: 'https://example.test/admin/payments/proofs/1/review?review_list%5Bstatus%5D=pending' };
    handlers.click({ target: { closest: () => link }, button: 0 });
    handlers.pageshow();

    const parameters = new URL(link.href).searchParams;
    assert.equal(parameters.get('review_list[scroll_y]'), '780');
    assert.equal(parameters.get('review_list[status]'), 'pending');
    assert.deepEqual(scrolls, [{ top: 780, behavior: 'instant' }]);
    assert.equal(replacements[0].url, href);
});
