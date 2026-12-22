// Shared by every page: loading a page in place, the toast, menus, "back to top".
window.App = (() => {
  const root = document.documentElement;
  const calm = matchMedia('(prefers-reduced-motion: reduce)');
  const toast = document.getElementById('toast');
  let toastTimer;

  /** Short message at the bottom, optionally with an undo button. */
  function say(text, undo) {
    toast.textContent = text;
    if (undo) {
      const button = document.createElement('button');
      button.type = 'button';
      button.textContent = 'Hoàn tác';
      button.onclick = () => { toast.hidden = true; undo(); };
      toast.append(button);
    }
    toast.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { toast.hidden = true; }, 6000);
  }

  /** Fetches a page of this app. Returns { doc, url }; throws when it is not a normal page. */
  async function fetchPage(url, options = {}) {
    const response = await fetch(url, { headers: { Accept: 'text/html' }, ...options });
    if (!response.ok) throw new Error(String(response.status));
    return { doc: new DOMParser().parseFromString(await response.text(), 'text/html'), url: response.url };
  }

  /** Replaces the contents of the given ids with those of another copy of the page. */
  function replace(doc, ids, keepFailures = false) {
    for (const id of ids) {
      const fresh = doc.getElementById(id);
      const old = document.getElementById(id);
      if (!fresh || !old) continue;
      // The server reports a finished crawl once: a failure must not vanish with the next update.
      const failures = keepFailures && id === 'notices' ? [...old.querySelectorAll('.notice-bad')].filter((el) => ![...fresh.children].some((other) => other.textContent === el.textContent)) : [];
      old.replaceWith(fresh);
      if (id === 'notices') fresh.append(...failures);
    }
  }

  /** Runs a DOM change as a short cross-fade where the browser supports it. */
  function fade(change) {
    if (!document.startViewTransition || calm.matches || document.hidden) { change(); return Promise.resolve(); }
    return document.startViewTransition(change).updateCallbackDone;
  }

  document.addEventListener('click', (event) => {
    if (event.target.closest('.scroll-top')) {
      event.preventDefault();
      scrollTo({ top: 0 });
    }
    document.querySelectorAll('details[data-menu][open]').forEach((menu) => {
      if (!menu.contains(event.target)) menu.open = false;
    });
  });
  // Phones: "back to top" shows when the reader turns back up, not over the buttons on the way down.
  const upButton = document.querySelector('.scroll-top');
  let lastY = scrollY;
  const placeUpButton = () => {
    if (scrollY < 400) upButton.classList.add('is-away');
    else if (Math.abs(scrollY - lastY) > 8) upButton.classList.toggle('is-away', scrollY > lastY);
    lastY = scrollY;
  };
  addEventListener('scroll', placeUpButton, { passive: true });
  placeUpButton();

  document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    document.querySelectorAll('details[data-menu][open]').forEach((menu) => {
      menu.open = false;
      menu.querySelector('summary').focus();
    });
  });

  // Pages marked data-refresh (groups, while a crawl runs) update themselves until it is over.
  async function refresh() {
    const page = document.getElementById('page');
    if (!page.hasAttribute('data-refresh')) return;
    const busy = document.hidden || page.querySelector('details[open]') || page.contains(document.activeElement);
    if (!busy) {
      try { replace((await fetchPage(location.href)).doc, ['notices', 'page', 'latest-crawl'], true); } catch { /* try again next time */ }
    }
    setTimeout(refresh, 6000);
  }
  setTimeout(refresh, 6000);

  return { say, fetchPage, replace, fade, calm, loading: (on) => root.classList.toggle('is-loading', on) };
})();
