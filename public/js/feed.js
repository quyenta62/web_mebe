// Live part of /posts: announces new posts, alerts on watch matches, quick actions.
(() => {
  const config = JSON.parse(document.getElementById('feed-config').textContent);
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const store = {
    get: (key) => { try { return localStorage.getItem(key); } catch { return null; } },
    set: (key, value) => { try { localStorage.setItem(key, value); } catch { /* private mode */ } },
  };

  // --- "MỚI" on posts stored since the previous visit -----------------------------------------
  const seen = Number(store.get('feed.seenId') || 0);
  if (seen > 0) {
    document.querySelectorAll('article[data-post]').forEach((card) => {
      if (Number(card.dataset.post) > seen) card.querySelector('.new-badge').classList.remove('d-none');
    });
  }
  store.set('feed.seenId', String(Math.max(seen, config.newestId)));

  // --- Short message at the bottom, optionally with an undo button ------------------------------
  const toast = document.getElementById('toast-line');
  let toastTimer;
  function say(text, undo) {
    toast.textContent = text;
    if (undo) {
      const button = document.createElement('button');
      button.className = 'btn btn-sm btn-light ms-3';
      button.textContent = 'Hoàn tác';
      button.onclick = () => { toast.hidden = true; undo(); };
      toast.append(button);
    }
    toast.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { toast.hidden = true; }, 6000);
  }

  // --- Copy the opening message (an offer when the author wants to buy) on the way to the post ------------------------------------------
  document.querySelectorAll('.js-copy-open').forEach((link) => link.addEventListener('click', () => {
    const wantsToBuy = link.dataset.intent === 'buy';
    navigator.clipboard?.writeText(wantsToBuy ? config.messages.buy : config.messages.other).then(
      () => say(`Đã chép tin nhắn ${wantsToBuy ? 'chào bán' : 'hỏi mua'}. Dán vào Messenger hoặc bình luận.`),
      () => {},
    );
  }));

  // --- Save / hide / bought without reloading -----------------------------------------------------
  async function setStatus(form, status) {
    const response = await fetch(form.action, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
      body: JSON.stringify({ status: status || null }),
    });
    if (!response.ok) throw new Error(String(response.status));
  }
  function showSaved(form, saved) {
    const button = form.querySelector('[data-role="save"]');
    button.value = saved ? '' : 'saved';
    button.textContent = saved ? '★ Đã lưu' : '☆ Lưu';
    button.classList.toggle('btn-warning', saved);
    button.classList.toggle('btn-outline-secondary', !saved);
  }
  document.querySelectorAll('form.js-status').forEach((form) => form.addEventListener('submit', async (event) => {
    const button = event.submitter;
    const role = button?.dataset.role;
    if (role !== 'save' && role !== 'hide') return; // the rest reloads the page
    event.preventDefault();
    const card = form.closest('article');
    const before = card.dataset.status;
    const status = button.value;
    try {
      await setStatus(form, status);
    } catch {
      say('Không lưu được. Tải lại trang rồi thử lại.');
      return;
    }
    card.dataset.status = status;
    if (role === 'save') {
      showSaved(form, status === 'saved');
      return;
    }
    card.classList.add('is-gone');
    say('Đã bỏ qua tin này.', async () => {
      try {
        await setStatus(form, before);
        card.dataset.status = before;
        card.classList.remove('is-gone');
      } catch { say('Không hoàn tác được. Tải lại trang rồi thử lại.'); }
    });
  }));

  document.querySelectorAll('[data-autosubmit]').forEach((input) => input.addEventListener('change', () => input.form.requestSubmit()));

  // --- Alerts: sound and browser notification -----------------------------------------------------
  const toggle = document.getElementById('alert-toggle');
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
    toggle.textContent = alertsOn ? '🔔 Đang báo' : '🔔 Bật báo tin mới';
    toggle.classList.toggle('btn-success', alertsOn);
    toggle.classList.toggle('btn-outline-secondary', !alertsOn);
    toggle.hidden = false;
  }
  toggle.addEventListener('click', async () => {
    alertsOn = !alertsOn;
    store.set('feed.alerts', alertsOn ? '1' : '0');
    drawToggle();
    if (!alertsOn) return;
    beep(); // also unlocks sound: browsers only allow it after a click
    if ('Notification' in window && Notification.permission === 'default') await Notification.requestPermission();
    say('Đã bật: khi có tin khớp Săn đồ, trang này sẽ kêu và hiện thông báo (cần để tab mở).');
  });
  drawToggle();
  function notify(alert) {
    if (!('Notification' in window) || Notification.permission !== 'granted') return;
    try {
      const popup = new Notification(alert.title, { body: alert.text, tag: `post-${alert.id}` });
      popup.onclick = () => { window.open(alert.url, '_blank', 'noopener'); popup.close(); };
    } catch { /* Android Chrome only allows this from a service worker: sound still works */ }
  }

  // --- Polling --------------------------------------------------------------------------------------
  const pill = document.getElementById('new-posts');
  const title = document.title;
  const alerted = new Set();
  let crawling = config.crawling;
  async function pulse() {
    try {
      const url = new URL(config.pulse, location.origin);
      url.protocol = location.protocol; // behind the HTTPS proxy
      url.host = location.host;
      url.searchParams.set('after', String(config.newestId));
      const response = await fetch(url, { headers: { Accept: 'application/json' } });
      if (response.ok) {
        const data = await response.json();
        if (crawling && !data.crawling && data.new === 0) say('Đã tải xong, chưa có tin mới khớp bộ lọc này.');
        crawling = data.crawling;
        pill.hidden = data.new === 0;
        pill.textContent = `↑ ${data.new} tin mới – bấm để xem`;
        document.title = data.new > 0 ? `(${data.new}) ${title}` : title;
        const fresh = data.alerts.filter((alert) => !alerted.has(alert.id));
        fresh.forEach((alert) => alerted.add(alert.id));
        if (fresh.length > 0 && alertsOn) {
          beep();
          fresh.forEach(notify);
          say(`${fresh[0].title}: ${fresh[0].text}`);
        }
      }
    } catch { /* offline for a moment: try again next time */ }
    setTimeout(pulse, crawling ? 5000 : 20000);
  }
  setTimeout(pulse, crawling ? 3000 : 20000);
})();
