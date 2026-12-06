(function () {
    'use strict';

    const list = document.querySelector('[data-list-position]');
    if (!list) return;

    list.addEventListener('click', (event) => {
        const detail = event.target.closest?.('a[data-list-detail]');
        if (!detail || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
        }

        const url = new URL(detail.href);
        url.searchParams.set(list.dataset.listPosition + '[scroll_y]', String(Math.max(0, Math.round(window.scrollY))));
        detail.href = url.href;
    });

    window.addEventListener('pageshow', () => {
        const prefix = '#' + list.dataset.scrollFragment;
        if (!window.location.hash.startsWith(prefix)) return;

        const position = window.location.hash.slice(prefix.length);
        if (!/^\d+$/.test(position)) return;

        window.requestAnimationFrame(() => {
            window.scrollTo({ top: Number(position), behavior: 'instant' });
            const url = new URL(window.location.href);
            url.hash = '';
            window.history.replaceState(window.history.state, '', url.href);
        });
    });
})();
