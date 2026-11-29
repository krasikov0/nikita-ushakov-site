// Nikita Ushakov — портфолио. Ванильный JS, без зависимостей.
const $ = (s, r = document) => r.querySelector(s);
const $$ = (s, r = document) => [...r.querySelectorAll(s)];
const root = document.documentElement;
const FX = root.classList.contains('fx');
const goal = (name) => { try { window.ym && window.YM_ID && window.ym(window.YM_ID, 'reachGoal', name); } catch (e) {} };

const hero = $('.hero');

const FINE = matchMedia('(hover: hover) and (pointer: fine)').matches;

/* ---------- Плавная инерционная прокрутка (только компьютер с мышью) ---------- */
let lenis = null;
if (FX && FINE) {
  const sc = document.createElement('script');
  sc.src = 'assets/js/lenis.min.js';
  sc.onload = () => {
    if (!window.Lenis) return;
    lenis = new window.Lenis({ lerp: 0.09, wheelMultiplier: 0.9, autoRaf: true });
    // окна (видео, плашка, меню) — прокрутка страницы на паузе
    const sync = () => {
      const locked = root.classList.contains('cinema-open') || burger.getAttribute('aria-expanded') === 'true';
      locked ? lenis.stop() : lenis.start();
    };
    new MutationObserver(sync).observe(root, { attributes: true, attributeFilter: ['class'] });
    new MutationObserver(sync).observe(burger, { attributes: true, attributeFilter: ['aria-expanded'] });
    // якорные ссылки — тоже плавно
    document.addEventListener('click', (e) => {
      const a = e.target.closest('a[href^="#"]');
      if (!a || e.defaultPrevented) return;
      const id = a.getAttribute('href');
      const el = id === '#top' || id === '#' ? 0 : document.querySelector(id);
      if (el === null) return;
      e.preventDefault();
      lenis.start();
      lenis.scrollTo(el, { duration: 1.6, easing: (t) => 1 - Math.pow(1 - t, 4) });
    });
  };
  document.head.append(sc);
}

/* ---------- Меню ---------- */
const burger = $('.burger');
const menu = $('#menu');
function toggleMenu(open) {
  burger.setAttribute('aria-expanded', open);
  if (open) { menu.hidden = false; void menu.offsetHeight; menu.classList.add('is-open'); }
  else { menu.classList.remove('is-open'); setTimeout(() => { if (!menu.classList.contains('is-open')) menu.hidden = true; }, 600); }
}
burger.addEventListener('click', () => toggleMenu(burger.getAttribute('aria-expanded') !== 'true'));
$$('a', menu).forEach((a) => a.addEventListener('click', () => toggleMenu(false)));

/* ---------- Шапка и кнопка снизу на телефоне ---------- */
const contactSec = $('#contact');
const onScroll = () => {
  const past = hero.getBoundingClientRect().bottom < 80;
  root.classList.toggle('is-scrolled', past);
  const atContact = contactSec && contactSec.getBoundingClientRect().top < innerHeight * 0.8;
  root.classList.toggle('show-cta', past && !atContact);
};
addEventListener('scroll', onScroll, { passive: true });
onScroll();

/* ---------- Плавное появление при прокрутке ---------- */
if (FX && 'IntersectionObserver' in window) {
  const rv = $$('.about > *, .reel__frame, .logos, .head, .filters, .work, .rows li, .steps li, .crew li, .crew__note, .faq__list, .channels, .form, .quote');
  rv.forEach((el) => el.classList.add('rv'));
  const io = new IntersectionObserver((en) => en.forEach((e) => {
    if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); }
  }), { rootMargin: '0px 0px -6% 0px' });
  rv.forEach((el) => io.observe(el));
}

/* ---------- Шоурил: в рамке без звука крутится короткий фрагмент, только пока блок на экране ---------- */
const reelLoop = $('.reel__loop');
const saveData = !!(navigator.connection && navigator.connection.saveData);
if (reelLoop && FX && !saveData && 'IntersectionObserver' in window) {
  new IntersectionObserver((en) => en.forEach((e) => {
    if (e.isIntersecting) {
      if (!reelLoop.dataset.loaded) {
        reelLoop.dataset.loaded = '1';
        $$('source[data-src]', reelLoop).forEach((src) => { src.src = src.dataset.src; });
        reelLoop.load();
        reelLoop.addEventListener('playing', () => reelLoop.classList.add('is-playing'), { once: true });
      }
      const pr = reelLoop.play();
      if (pr && pr.catch) pr.catch(() => {});
    } else if (!reelLoop.paused) reelLoop.pause();
  }), { threshold: 0.35 }).observe(reelLoop);
}

/* ---------- Работы на тач-экранах: обложка проявляется в цвет, когда карточка в центре экрана ---------- */
if (FX && !matchMedia('(hover: hover)').matches && 'IntersectionObserver' in window) {
  const colorIO = new IntersectionObserver((en) => en.forEach((e) => e.target.classList.toggle('is-color', e.isIntersecting)), { rootMargin: '-35% 0px -35% 0px' });
  $$('.work').forEach((w) => colorIO.observe(w));
}

/* ---------- Работы: фильтр и шахматный сдвиг ---------- */
const stagger = () => $$('.work:not(.is-out)').forEach((w, i) => w.classList.toggle('is-even', i % 2 === 1));
stagger();
$$('.filters button').forEach((b) => b.addEventListener('click', () => {
  const f = b.dataset.filter;
  $$('.filters button').forEach((x) => { const on = x === b; x.classList.toggle('is-on', on); x.setAttribute('aria-pressed', on); });
  $$('.work').forEach((w) => w.classList.toggle('is-out', f !== '*' && w.dataset.cat !== f));
  stagger();
  goal('filter');
}));

/* ---------- Окно с видео ---------- */
const cinema = $('.cinema');
let lastFocus = null, closeTimer = 0;
function openCinema(btn) {
  if (!cinema || !btn) return;
  let data = null;
  try { data = JSON.parse(btn.dataset.video || 'null'); } catch (e) {}
  clearTimeout(closeTimer);
  lastFocus = document.activeElement;
  $('.cinema__title', cinema).textContent = btn.dataset.title || '';
  const caseEl = btn.dataset.case && document.getElementById(btn.dataset.case);
  $('.cinema__case', cinema).innerHTML = caseEl ? caseEl.innerHTML : '';
  const ctaEl = $('.cinema__cta', cinema);
  ctaEl.hidden = !caseEl;
  if (tgUser && caseEl) ctaEl.href = tgLink((form.dataset.hello || 'Здравствуйте!') + ' Посмотрел на сайте «' + (btn.dataset.title || '') + '» — хочу похожий ролик. Можем обсудить?');
  const player = $('.cinema__player', cinema);
  player.innerHTML = '';
  cinema.hidden = false;
  root.classList.add('cinema-open');
  void cinema.offsetHeight;
  cinema.classList.add('is-open');
  setTimeout(() => {
    if (!data) { player.innerHTML = '<p class="cinema__draft">Видео появится, когда будет добавлена ссылка</p>'; return; }
    if (data.provider === 'file') {
      const v = document.createElement('video');
      Object.assign(v, { src: data.embed, controls: true, autoplay: true, playsInline: true, loop: !!data.draft });
      player.append(v);
    } else {
      const f = document.createElement('iframe');
      f.src = data.embed;
      f.allow = 'autoplay; fullscreen; picture-in-picture; encrypted-media; clipboard-write';
      f.allowFullscreen = true;
      f.title = btn.dataset.title || 'Видео';
      player.append(f);
    }
    if (data.draft) player.insertAdjacentHTML('beforeend', '<p class="cinema__draft">Черновик: здесь будет полное видео по ссылке из админки</p>');
  }, 350);
  $('.cinema__close', cinema).focus({ preventScroll: true });
  goal(btn.dataset.goal || 'video_open');
}
function closeCinema() {
  if (!cinema || cinema.hidden) return;
  cinema.classList.remove('is-open');
  $('.cinema__player', cinema).innerHTML = '';
  closeTimer = setTimeout(() => { cinema.hidden = true; root.classList.remove('cinema-open'); }, 600);
  if (lastFocus && lastFocus.focus) lastFocus.focus({ preventScroll: true });
}
const reelBtn = $('#reel-btn');
$$('[data-video]').forEach((b) => b.addEventListener('click', () => openCinema(b)));
// кнопки, которые открывают шоурил или работу со слайда
document.addEventListener('click', (e) => {
  const el = e.target.closest('[data-open]');
  if (!el) return;
  if (el.dataset.open === 'reel') { e.preventDefault(); openCinema(reelBtn); }
  else if (el.dataset.case) {
    const w = $(`.work__btn[data-case="${el.dataset.case}"]`);
    if (w) { e.preventDefault(); openCinema(w); }
  }
});
if (cinema) {
  $('.cinema__close', cinema).addEventListener('click', closeCinema);
  $('.cinema__cta', cinema).addEventListener('click', () => { if (!tgUser) closeCinema(); });
  cinema.addEventListener('click', (e) => { if (e.target === cinema || e.target.classList.contains('cinema__inner')) closeCinema(); });
  addEventListener('keydown', (e) => {
    if (e.key === 'Escape') { if (!cinema.hidden) closeCinema(); else if (!menu.hidden) toggleMenu(false); }
    if (e.key === 'Tab' && !cinema.hidden) {
      const f = $$('button, a[href], iframe, video', cinema).filter((el) => !el.hidden && el.offsetParent !== null);
      if (!f.length) return;
      const first = f[0], last = f[f.length - 1];
      if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    }
  });
}

/* ---------- Плашка: клиенты и проекты ---------- */
const panel = $('.panel');
let panelFocus = null, panelTimer = 0;
function openPanel(btn) {
  const tpl = document.getElementById(btn.dataset.panel);
  if (!panel || !tpl) return;
  clearTimeout(panelTimer);
  panelFocus = btn;
  const body = $('.panel__body', panel);
  body.innerHTML = '';
  body.append(tpl.content.cloneNode(true));
  panel.hidden = false;
  root.classList.add('cinema-open');
  void panel.offsetHeight;
  panel.classList.add('is-open');
  $('.panel__close', panel).focus({ preventScroll: true });
  goal(btn.dataset.goal || 'panel_open');
}
function closePanel(keepLock) {
  if (!panel || panel.hidden) return;
  panel.classList.remove('is-open');
  panelTimer = setTimeout(() => { panel.hidden = true; if (!keepLock) root.classList.remove('cinema-open'); }, 500);
  if (panelFocus && !keepLock) panelFocus.focus({ preventScroll: true });
}
$$('[data-panel]').forEach((b) => b.addEventListener('click', () => openPanel(b)));
if (panel) {
  $('.panel__close', panel).addEventListener('click', () => closePanel());
  panel.addEventListener('click', (e) => {
    if (e.target === panel) return closePanel();
    const w = e.target.closest('[data-work]');
    if (w) {
      const btn = document.querySelector('.work__btn[data-case="' + w.dataset.work + '"]');
      closePanel(true);
      if (btn) setTimeout(() => openCinema(btn), 250);
    }
  });
  addEventListener('keydown', (e) => {
    if (panel.hidden) return;
    if (e.key === 'Escape') closePanel();
    if (e.key === 'Tab') {
      const f = $$('button, a[href]', panel);
      const first = f[0], last = f[f.length - 1];
      if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    }
  });
}

/* ---------- Форма заявки ---------- */
// Заявка уходит Никите в личку: клиент выбирает Telegram, WhatsApp или почту,
// и у него открывается чат/письмо, где текст заявки уже вставлен — остаётся нажать «Отправить».
// Копия тихо сохраняется в админке (вкладка «Заявки»), чтобы не потерялась.
const form = $('.form');
const tgUser = form ? form.dataset.tg : '';
const tgLink = (text) => 'https://t.me/' + encodeURIComponent(tgUser) + '?text=' + encodeURIComponent(text);
function leadText(fd) {
  const lines = [(form.dataset.hello || 'Здравствуйте!') + ' Пишу с сайта, хочу обсудить съёмку.', ''];
  const add = (label, v) => { v = (v || '').trim(); if (v) lines.push(label + ': ' + v); };
  add('Имя', fd.get('name'));
  add('Что снимаем', fd.get('type'));
  add('Бюджет', fd.get('budget'));
  add('О задаче', fd.get('message'));
  return lines.join('\n');
}
const CHANNEL = {
  telegram: { name: 'Telegram', field: 'в поле сообщения', url: (t) => tgLink(t) },
  whatsapp: { name: 'WhatsApp', field: 'в поле сообщения', url: (t) => 'https://wa.me/' + form.dataset.wa + '?text=' + encodeURIComponent(t) },
  instagram: { name: 'Instagram', field: '', url: () => 'https://ig.me/m/' + form.dataset.ig },
  email: { name: 'почта', field: 'в тексте письма', url: (t) => 'mailto:' + form.dataset.email + '?subject=' + encodeURIComponent('Съёмка — заявка с сайта') + '&body=' + encodeURIComponent(t) },
};
if (form) {
  const note = $('.form__note', form);
  form.addEventListener('submit', (e) => {
    e.preventDefault();
    const firstBtn = $('.btn--send', form);
    const via = (e.submitter && e.submitter.value) || (firstBtn && firstBtn.value) || 'telegram';
    const ch = CHANNEL[via];
    if (!ch) return;
    let bad = null;
    $$('.field, .consent', form).forEach((f) => f.classList.remove('is-bad'));
    if (form.elements.name.value.trim().length < 2) { form.elements.name.closest('.field').classList.add('is-bad'); bad = form.elements.name; }
    if (!form.elements.consent.checked) { $('.consent', form).classList.add('is-bad'); bad = bad || form.elements.consent; }
    if (bad) { note.textContent = 'Укажите имя и отметьте согласие.'; bad.focus(); return; }

    const fd = new FormData(form);
    fd.set('via', via);
    fd.set('contact', ch.name);
    const url = ch.url(leadText(fd));
    // открываем сразу в обработчике клика — иначе браузер заблокирует окно
    if (via === 'instagram' && navigator.clipboard) navigator.clipboard.writeText(leadText(fd)).catch(() => {});
    if (via === 'email') location.href = url;
    else { const win = window.open(url, '_blank', 'noopener'); if (!win) location.href = url; }
    if (!form.dataset.saved) { form.dataset.saved = '1'; fetch(form.action, { method: 'POST', body: fd, headers: { Accept: 'application/json' }, keepalive: true }).catch(() => {}); }

    form.classList.add('is-done');
    note.innerHTML = '';
    note.append(via === 'instagram' ? 'Открылся Instagram, текст заявки скопирован: вставьте его в сообщение и нажмите «Отправить».' : via === 'email' ? 'Открылось письмо — заявка уже в тексте. Осталось нажать «Отправить».' : `Открылся ${ch.name} — заявка уже ${ch.field}. Осталось нажать «Отправить».`);
    note.append(document.createElement('br'), 'Можно отправить и другим способом: выберите ещё один канал выше.');
    const again = document.createElement('a');
    again.href = url; again.className = 'form__again';
    if (via !== 'email') { again.target = '_blank'; again.rel = 'noopener'; }
    again.textContent = via === 'email' ? 'Открыть письмо ещё раз' : `Открыть ${ch.name} ещё раз`;
    note.append(again);
    goal('lead_' + via);
  });
  const ta = $('textarea', form);
  if (ta && !CSS.supports('field-sizing', 'content')) ta.addEventListener('input', () => { ta.style.height = 'auto'; ta.style.height = ta.scrollHeight + 'px'; });
}

$$('[data-goal]').forEach((el) => { if (!el.dataset.video && !el.dataset.open && !el.dataset.panel) el.addEventListener('click', () => goal(el.dataset.goal)); });
