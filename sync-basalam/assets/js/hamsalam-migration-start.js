(function () {
    const notice = document.getElementById('woosalam-hamsalam-migration-start');
    if (!notice) {
        return;
    }
    for (const form of document.querySelectorAll('form.hamsalam-wc-inline-form')) {
        if (!form.closest('[data-hamsalam-wc-migration]')
            && form.querySelector('input[type="hidden"][name="action"][value="hamsalam_wc_start"]')
            && form.querySelector('input[type="hidden"][name="intent"][value="migrate_woosalam"]')) {
            form.replaceWith(notice.content.cloneNode(true));
        }
    }
}());
