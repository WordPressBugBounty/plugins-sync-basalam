(() => {
  document.querySelectorAll('[data-woosalam-migration-start]').forEach((form) => {
    const button = form.querySelector('button[type="submit"]');
    const progress = form.querySelector('[data-migration-progress]');
    const fallback = form.querySelector('[data-migration-fallback]');
    const list = form.querySelector('[data-migration-steps]');
    const rows = new Map(Array.from(list.querySelectorAll('[data-step]'), (row) => [row.dataset.step, row]));
    const order = Array.from(rows.keys());
    const retryMessage = 'ادامهٔ انتقال ممکن نشد. دوباره تلاش کنید.';
    let current = null;
    let planned = false;

    // The button is back whenever the seller can start again.
    function resetButton() {
      button.removeAttribute('aria-busy');
      button.removeAttribute('aria-disabled');
      button.hidden = false;
    }

    function mark(row, state) {
      row.dataset.state = state;
      row.querySelector('[data-step-state]').textContent = list.dataset[state] || '';
    }

    function show(step) {
      const row = rows.get(step);
      if (!row || !row.hidden) {
        return;
      }
      row.hidden = false;
      // Stagger only the rows that appear together.
      row.style.setProperty('--step-order', String(list.querySelectorAll('[data-step]:not([hidden])').length - 1));
    }

    // Steps before the one that runs next are done; that one is in progress.
    function reach(step) {
      if (!rows.has(step)) {
        return;
      }
      show(step);
      const index = order.indexOf(step);
      for (const [key, row] of rows) {
        if (!row.hidden && order.indexOf(key) < index && row.dataset.state !== 'done') {
          mark(row, 'done');
        }
      }
      mark(rows.get(step), 'active');
      current = step;
    }

    function fail(message) {
      const row = rows.get(current);
      if (!row) {
        return;
      }
      mark(row, 'failed');
      const error = row.querySelector('[data-step-error]');
      error.textContent = message;
      error.hidden = false;
    }

    function reset() {
      for (const row of rows.values()) {
        row.hidden = true;
        row.style.removeProperty('--step-order');
        mark(row, 'pending');
        const error = row.querySelector('[data-step-error]');
        error.textContent = '';
        error.hidden = true;
      }
      list.hidden = true;
      form.classList.remove('is-migrating');
      current = null;
      planned = false;
    }

    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (button.getAttribute('aria-busy') === 'true') {
        return;
      }
      button.setAttribute('aria-busy', 'true');
      button.setAttribute('aria-disabled', 'true');
      fallback.hidden = true;
      reset();
      list.hidden = false;
      form.classList.add('is-migrating');
      reach('prepare');
      // The checklist replaces the button while it runs. Focus moves to the
      // list first, so it is not lost with the button; the status region
      // below announces the progress.
      list.focus({ preventScroll: true });
      button.hidden = true;
      progress.textContent = 'در حال آماده‌سازی انتقال…';
      const body = new URLSearchParams(new FormData(form));
      try {
        // Prepare, install, activate, and hand off on a request that loads Hamsalam.
        for (let step = 0; step < 4; step += 1) {
          const response = await fetch(form.dataset.ajaxUrl, { method: 'POST', body, credentials: 'same-origin' });
          const result = await response.json();
          if (!response.ok || !result.success) {
            const message = result.data?.message || retryMessage;
            progress.textContent = message;
            fail(message);
            fallback.hidden = !result.data?.fallback;
            resetButton();
            return;
          }
          progress.textContent = result.data.message;
          if (!planned && Array.isArray(result.data.steps)) {
            planned = true;
            result.data.steps.forEach(show);
          }
          reach(result.data.step);
          if (result.data.handoff) {
            reach('approve');
            const handoff = document.createElement('form');
            handoff.action = form.dataset.handoffUrl;
            handoff.method = 'post';
            for (const name of ['action', 'intent', '_wpnonce']) {
              const field = document.createElement('input');
              field.type = 'hidden';
              field.name = name;
              field.value = result.data.handoff[name];
              handoff.append(field);
            }
            document.body.append(handoff);
            handoff.submit();
            return;
          }
          body.set('attempt_id', result.data.attempt_id);
        }
      } catch {
        // The request may have succeeded before its reply was lost. Start again from server state.
        fallback.hidden = false;
      }
      progress.textContent = retryMessage;
      fail(retryMessage);
      resetButton();
    });

    window.addEventListener('pageshow', (event) => {
      if (event.persisted) {
        resetButton();
        reset();
        progress.textContent = '';
      }
    });
  });

  const dialog = document.getElementById('woosalam-migration-dialog');
  const launcher = document.getElementById('woosalam-migration-launcher');

  if (!dialog || !launcher || typeof dialog.showModal !== 'function') {
    return;
  }

  launcher.setAttribute('aria-haspopup', 'dialog');
  launcher.setAttribute('aria-controls', dialog.id);
  const video = dialog.querySelector('video');
  const dismissForm = dialog.querySelector('[data-woosalam-migration-dismiss]');
  let dismissed = false;
  let openedManually = false;

  function openPromotion() {
    dialog.showModal();
    if (video?.preload === 'none') {
      video.preload = 'metadata';
    }
  }

  launcher.addEventListener('click', (event) => {
    if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
      return;
    }
    event.preventDefault();
    openedManually = true;
    openPromotion();
  });

  function animateClose(event) {
    event?.preventDefault();
    if (dialog.classList.contains('is-closing')) {
      return;
    }

    dialog.classList.add('is-closing');
    const exit = dialog.getAnimations?.().find(
      (animation) => animation.animationName === 'woosalam-migration-exit'
    );
    if (exit) {
      const close = () => {
        if (dialog.open) dialog.close();
      };
      exit.finished.then(close, close);
    } else {
      dialog.close();
    }
  }

  function removeLauncher(restoreFocus) {
    (launcher.closest('.woosalam-migration-entry') || launcher).remove();
    if (restoreFocus) {
      const content = document.getElementById('wpbody-content');
      if (content) {
        if (!content.hasAttribute('tabindex')) {
          content.setAttribute('tabindex', '-1');
        }
        content.focus({ preventScroll: true });
      }
    }
  }

  dismissForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const button = dismissForm.querySelector('button[type="submit"]');
    const error = dismissForm.querySelector('[data-dismiss-error]');
    if (button.getAttribute('aria-busy') === 'true') {
      return;
    }
    button.setAttribute('aria-busy', 'true');
    button.setAttribute('aria-disabled', 'true');
    error.hidden = true;
    try {
      const response = await fetch(dismissForm.getAttribute('action'), {
        method: 'POST',
        credentials: 'same-origin',
        body: new URLSearchParams(new FormData(dismissForm)),
      });
      if (!response.ok || !(await response.json()).success) {
        throw new Error('Dismissal was not saved');
      }
      dismissed = true;
      if (dialog.open) {
        animateClose();
      } else {
        removeLauncher(document.activeElement === launcher);
      }
    } catch {
      error.hidden = false;
      error.textContent = 'ذخیره نشد. دوباره تلاش کنید.';
    } finally {
      button.removeAttribute('aria-busy');
      button.removeAttribute('aria-disabled');
    }
  });

  dialog.addEventListener('cancel', animateClose);
  dialog.querySelector('form[method="dialog"]').addEventListener('submit', animateClose);
  dialog.addEventListener('close', () => {
    dialog.classList.remove('is-closing');
    video?.pause();
    if (dismissed) {
      removeLauncher(true);
    } else {
      launcher.focus({ preventScroll: true });
    }
  });

  if (dismissForm && dialog.dataset.autoShowNonce && !document.querySelector('dialog[open]')) {
    fetch(dismissForm.getAttribute('action'), {
      method: 'POST',
      credentials: 'same-origin',
      body: new URLSearchParams({ action: dialog.dataset.autoShowAction, _ajax_nonce: dialog.dataset.autoShowNonce }),
    })
      .then((response) => response.ok ? response.json() : null)
      .then((result) => {
        if (result?.success && result.data?.show && !openedManually && !dismissed && !document.querySelector('dialog[open]')) {
          openPromotion();
        }
      })
      .catch(() => { /* The manual launcher remains available if the server cannot save the display. */ });
  }
})();
