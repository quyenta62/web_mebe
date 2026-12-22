// /posts: tabs, filters and pages without reloading, photo viewer, quick actions, live alerts.
(() => {
  const { say, fetchPage, replace, fade, calm, loading } = window.App;
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const $ = (id) => document.getElementById(id);
  const store = {
    get: (key) => { try { return localStorage.getItem(key); } catch { return null; } },
    set: (key, value) => { try { localStorage.setItem(key, value); } catch { /* private mode */ } },
  };
  const readConfig = () => JSON.parse($('feed-config').textContent);
  let config = readConfig();

  // "MỚI" = stored since the previous visit; the mark stays while this page is open.
  const seen = Number(store.get('feed.seenId') || 0) || config.newestId;

  /** Runs on the first page and after every swap. */
  function prepare() {
    config = readConfig();
    store.set('feed.seenId', String(Math.max(seen, config.newestId)));
    document.querySelectorAll('article[data-post]').forEach((card) => {
      if (Number(card.dataset.post) > seen) card.querySelector('.new-badge').classList.remove('d-none');
      const text = card.querySelector('.is-long');
      if (text && text.scrollHeight <= text.clientHeight + 2) { // it fits after all
        text.classList.remove('is-long');
        card.querySelector('.expand').remove();
      }
    });
    const tab = document.querySelector('.tabs [aria-current]');
    const tabs = tab?.closest('.tabs');
    if (tabs) tabs.scrollTo({ left: tab.offsetLeft - (tabs.clientWidth - tab.offsetWidth) / 2, behavior: 'instant' });
    drawToggle();
    schedule(); // a crawl may just have been started: check back sooner
  }

  // --- Moving around without reloading ---------------------------------------------------------
  let shown = location.pathname + location.search;
  let request;
  async function go(url, { push = true, top = true, y, options, fallback } = {}) {
    request?.abort();
    const mine = request = new AbortController();
    loading(true);
    try {
      const page = await fetchPage(url, { ...options, signal: mine.signal });
      if (!page.doc.getElementById('feed')) throw new Error('not the feed');
      const chips = document.querySelector('#filters .scroller').scrollLeft;
      const focused = document.activeElement?.closest('#filters') ? document.activeElement.name : null;
      const next = new URL(page.url);
      const address = next.pathname + next.search;
      if (push && address !== shown) {
        history.replaceState({ y: scrollY }, '');
        history.pushState({}, '', address);
      }
      shown = address;
      await fade(() => {
        document.title = page.doc.title;
        replace(page.doc, ['notices', 'latest-crawl', 'feed']);
        document.querySelector('#filters .scroller').scrollLeft = chips;
        if (focused) $('filters').elements[focused]?.focus?.({ preventScroll: true });
        if (y !== undefined) scrollTo({ top: y, behavior: 'instant' });
        else if (top) scrollTo({ top: 0, behavior: 'instant' });
        prepare();
      });
    } catch (error) {
      if (error.name !== 'AbortError') (fallback ?? (() => { location.href = url; }))();
    } finally {
      if (request === mine) loading(false);
    }
  }
  addEventListener('popstate', (event) => {
    if (location.pathname + location.search !== shown) go(location.href, { push: false, y: event.state?.y ?? 0 });
  });

  // --- Photo viewer ------------------------------------------------------------------------------
  const viewer = $('viewer');
  const reel = viewer.querySelector('.reel');
  const position = () => Math.round(reel.scrollLeft / (reel.clientWidth || 1));
  function drawPosition() {
    const at = position();
    const total = reel.children.length;
    $('viewer-count').textContent = `${at + 1} / ${total}`;
    viewer.querySelector('.prev').hidden = at === 0;
    viewer.querySelector('.next').hidden = at >= total - 1;
  }
  const step = (by) => reel.scrollTo({ left: (position() + by) * reel.clientWidth, behavior: calm.matches ? 'instant' : 'smooth' });
  function openViewer(shot) {
    const card = shot.closest('article');
    const shots = [...card.querySelectorAll('.shot')];
    reel.replaceChildren(...shots.map((item) => {
      const image = item.querySelector('img').cloneNode();
      image.removeAttribute('onerror');
      image.loading = 'eager';
      return image;
    }));
    const link = card.querySelector('.js-copy-open')?.cloneNode(true);
    if (link) link.dataset.card = card.dataset.post;
    viewer.querySelector('footer').replaceChildren(...(link ? [link] : []));
    viewer.showModal();
    reel.scrollTo({ left: shots.indexOf(shot) * reel.clientWidth, behavior: 'instant' });
    drawPosition();
  }
  reel.addEventListener('scroll', drawPosition, { passive: true });
  viewer.addEventListener('keydown', (event) => {
    if (event.key === 'ArrowLeft') step(-1);
    if (event.key === 'ArrowRight') step(1);
  });
  viewer.addEventListener('click', (event) => {
    if (event.target.closest('.prev')) step(-1);
    else if (event.target.closest('.next')) step(1);
    else if (event.target.closest('[data-close]')) viewer.close();
  });

  // --- Clicks --------------------------------------------------------------------------------------
  document.addEventListener('click', (event) => {
    const plain = event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey;
    const shot = event.target.closest('.shot');
    if (shot && plain) {
      event.preventDefault();
      openViewer(shot);
      return;
    }

    const post = event.target.closest('.js-copy-open');
    if (post) {
      const card = post.closest('article') ?? document.querySelector(`article[data-post="${post.dataset.card}"]`);
      card?.querySelector('.checked-badge').classList.remove('d-none');
      // An offer when the author wants to buy, a question when they sell.
      const wantsToBuy = post.dataset.intent === 'buy';
      navigator.clipboard?.writeText(wantsToBuy ? config.messages.buy : config.messages.other).then(
        () => say(`Đã chép tin nhắn ${wantsToBuy ? 'chào bán' : 'hỏi mua'}. Dán vào Messenger hoặc bình luận.`),
        () => {},
      );
      return;
    }

    const expand = event.target.closest('.expand');
    if (expand) {
      const open = expand.previousElementSibling.classList.toggle('is-open');
      expand.textContent = open ? 'Thu gọn' : 'Xem thêm';
      expand.setAttribute('aria-expanded', String(open));
      return;
    }

    if (event.target.closest('#alert-toggle')) { toggleAlerts(); return; }

    const link = event.target.closest('#feed a[href]');
    if (link && plain && !link.target) {
      const url = new URL(link.href);
      if (url.pathname === '/posts') {
        event.preventDefault();
        go(location.origin + url.pathname + url.search);
      }
    }
  });
  document.addEventListener('change', (event) => {
    if (event.target.matches('[data-autosubmit]')) event.target.form.requestSubmit();
  });

  // --- Forms: filters, "Tải dữ liệu mới", save / hide / bought, block -------------------------------
  const post = async (form, data) => {
    const response = await fetch(form.action, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
      body: JSON.stringify(data),
    });
    if (!response.ok) throw new Error(String(response.status));
  };
  function drawStatus(card, status) {
    card.dataset.status = status;
    const saved = status === 'saved' || status === 'bought';
    const press = (role, on, value) => {
      const button = card.querySelector(`[data-role="${role}"]`);
      button.classList.toggle('is-on', on);
      button.setAttribute('aria-pressed', String(on));
      button.value = value;
      return button;
    };
    press('save', saved, saved ? '' : 'saved');
    press('bought', status === 'bought', status === 'bought' ? 'saved' : 'bought').hidden = !saved;
  }
  async function vanish(cards) {
    if (!calm.matches) {
      await Promise.all(cards.map((card) => card.animate({ opacity: 0, scale: 0.96 }, { duration: 160, easing: 'ease-out' }).finished));
    }
    cards.forEach((card) => card.classList.add('is-gone'));
  }
  async function changeStatus(form, button) {
    const card = form.closest('article');
    const before = card.dataset.status;
    const status = button.value;
    const role = button.dataset.role;
    const leaves = role === 'hide' || role === 'unhide';
    const restore = () => { drawStatus(card, before); card.classList.remove('is-gone'); };
    // Show it at once, take it back if the server disagrees.
    drawStatus(card, status);
    const gone = leaves ? vanish([card]) : null;
    try {
      await post(form, { status: status || null });
    } catch {
      await gone;
      restore();
      say('Không lưu được. Tải lại trang rồi thử lại.');
      return;
    }
    if (!leaves) return;
    say(role === 'hide' ? 'Đã bỏ qua tin này.' : 'Đã hiện lại tin này.', async () => {
      try {
        await post(form, { status: before || null });
        restore();
      } catch { say('Không hoàn tác được. Tải lại trang rồi thử lại.'); }
    });
  }
  async function blockAuthor(form) {
    const { author } = form.closest('article').dataset;
    try {
      await post(form, {});
    } catch {
      say('Không chặn được. Tải lại trang rồi thử lại.');
      return;
    }
    say(`Đã chặn ${author}. Bỏ chặn ở trang Cài đặt.`);
    vanish([...document.querySelectorAll('article[data-author]')].filter((card) => card.dataset.author === author));
  }
  document.addEventListener('submit', (event) => {
    const form = event.target;
    if (event.defaultPrevented) return; // "Huỷ" in the confirm box
    if (form.id === 'filters') {
      event.preventDefault();
      const filled = [...new FormData(form)].filter(([, value]) => value.trim() !== '');
      go(`/posts${filled.length ? `?${new URLSearchParams(filled)}` : ''}`);
    } else if (form.matches('[data-swap]')) {
      event.preventDefault();
      const button = form.querySelector('button');
      button.disabled = true;
      button.querySelector('.icon').classList.add('spin');
      go(form.action, { top: false, options: { method: 'POST', body: new FormData(form) }, fallback: () => location.reload() });
    } else if (form.matches('.js-status') && event.submitter) {
      event.preventDefault();
      changeStatus(form, event.submitter);
    } else if (form.matches('.js-block')) {
      event.preventDefault();
      blockAuthor(form);
    }
  });

  // --- Alerts: sound and browser notification -----------------------------------------------------
  let alertsOn = store.get('feed.alerts') === '1';
  let audio;
  function beep() {
    try {
      audio ??= new AudioContext();
      [0, 0.18].forEach((delay, i) => {
        const tone = audio.createOscillator();
        const volume = audio.createGain();
        tone.frequency.value = i ? 1175 : 880;
        volume.gain.value = 0.15;
        tone.connect(volume).connect(audio.destination);
        tone.start(audio.currentTime + delay);
        tone.stop(audio.currentTime + delay + 0.14);
      });
    } catch { /* no sound available */ }
  }
  function drawToggle() {
    const toggle = $('alert-toggle');
    toggle.querySelector('span').textContent = alertsOn ? 'Đang báo tin' : 'Báo tin mới';
    toggle.classList.toggle('is-on', alertsOn);
    toggle.setAttribute('aria-pressed', String(alertsOn));
    toggle.hidden = false;
  }
  async function toggleAlerts() {
    alertsOn = !alertsOn;
    store.set('feed.alerts', alertsOn ? '1' : '0');
    drawToggle();
    if (!alertsOn) { say('Đã tắt báo tin.'); return; }
    beep(); // also unlocks sound: browsers only allow it after a click
    if ('Notification' in window && Notification.permission === 'default') await Notification.requestPermission();
    say('Đã bật: khi có tin khớp Săn đồ, trang này sẽ kêu và hiện thông báo (cần để tab mở).');
  }
  function notify(alert) {
    if (!('Notification' in window) || Notification.permission !== 'granted') return;
    try {
      const popup = new Notification(alert.title, { body: alert.text, tag: `post-${alert.id}` });
      popup.onclick = () => { window.open(alert.url, '_blank', 'noopener'); popup.close(); };
    } catch { /* Android Chrome only allows this from a service worker: sound still works */ }
  }

  // --- Polling --------------------------------------------------------------------------------------
  // New posts are announced, not injected: the list must not jump while it is being read.
  const alerted = new Set();
  let crawling = config.crawling;
  let timer;
  function schedule() {
    clearTimeout(timer);
    timer = setTimeout(pulse, crawling || config.crawling ? 5000 : 20000);
  }
  async function pulse() {
    const asked = config;
    try {
      const url = new URL(asked.pulse);
      url.searchParams.set('after', String(asked.newestId));
      const response = await fetch(url.pathname + url.search, { headers: { Accept: 'application/json' } });
      if (response.ok) {
        const data = await response.json();
        const finished = (crawling || config.crawling) && !data.crawling;
        crawling = data.crawling;
        if (asked === config) { // the filters did not change meanwhile
          const pill = $('new-posts');
          pill.hidden = data.new === 0;
          pill.textContent = `${data.new} tin mới, bấm để xem`;
          document.title = document.title.replace(/^\(\d+\) /, '');
          if (data.new > 0) document.title = `(${data.new}) ${document.title}`;
        }
        if (finished) {
          if (data.new === 0) say('Đã tải xong, chưa có tin mới khớp bộ lọc này.');
          const page = await fetchPage(shown);
          replace(page.doc, ['notices', 'latest-crawl', 'feed-head'], true);
          config.crawling = false;
          drawToggle();
        }
        const fresh = data.alerts.filter((alert) => !alerted.has(alert.id));
        fresh.forEach((alert) => alerted.add(alert.id));
        if (fresh.length > 0 && alertsOn) {
          beep();
          fresh.forEach(notify);
          say(`${fresh[0].title}: ${fresh[0].text}`);
        }
      }
    } catch { /* offline for a moment: try again next time */ }
    schedule();
  }

  prepare();
})();
