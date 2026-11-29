// Админка: редактор контента на основе схемы. Без зависимостей.
(() => {
  const A = window.ADMIN;
  const state = A.content;
  const app = document.getElementById('app');
  const saveBtn = document.getElementById('save');
  const saveState = document.querySelector('.save-state');
  let dirty = false;

  /* ---------- утилиты ---------- */
  const h = (tag, attrs = {}, ...kids) => {
    const el = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs)) {
      if (v == null || v === false) continue;
      if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
      else if (k === 'class') el.className = v;
      else if (k === 'html') el.innerHTML = v;
      else el.setAttribute(k, v === true ? '' : v);
    }
    kids.flat().forEach((c) => c != null && el.append(c.nodeType ? c : document.createTextNode(c)));
    return el;
  };
  const get = (obj, path) => path.split('.').reduce((o, k) => (o == null ? undefined : o[k]), obj);
  const set = (obj, path, val) => {
    const ks = path.split('.'); const last = ks.pop();
    const t = ks.reduce((o, k) => (o[k] == null ? (o[k] = {}) : o[k]), obj);
    t[last] = val;
  };
  const uid = (p) => p + Math.random().toString(36).slice(2, 8);
  const markDirty = () => { dirty = true; saveBtn.disabled = false; saveState.textContent = 'Есть несохранённые изменения'; };
  addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
  const post = async (data, file) => {
    const fd = new FormData();
    fd.append('csrf', A.csrf);
    Object.entries(data).forEach(([k, v]) => fd.append(k, v));
    if (file) fd.append('file', file);
    const r = await fetch('./', { method: 'POST', body: fd });
    return r.json().catch(() => ({ ok: false, error: 'Сервер ответил ошибкой' }));
  };
  // Загрузка файла с прогрессом (fetch не умеет показывать процент отправки)
  const upload = (data, file, onProgress) => new Promise((resolve) => {
    const fd = new FormData();
    fd.append('csrf', A.csrf);
    Object.entries(data).forEach(([k, v]) => fd.append(k, v));
    fd.append('file', file);
    const x = new XMLHttpRequest();
    x.open('POST', './');
    x.upload.onprogress = (e) => { if (e.lengthComputable) onProgress(e.loaded / e.total); };
    x.onload = () => { try { resolve(JSON.parse(x.responseText)); } catch (e) { resolve({ ok: false, error: x.status === 413 ? 'Файл слишком большой для хостинга' : 'Сервер ответил ошибкой' }); } };
    x.onerror = () => resolve({ ok: false, error: 'Нет связи с сервером' });
    x.send(fd);
  });
  // Тяжёлые фото с телефона ужимаем прямо в браузере — быстрее грузится по мобильному интернету
  const compress = async (file, kind) => {
    if (kind === 'logo' || !/^image\/(jpeg|png|webp|heic|heif)/.test(file.type) || file.size < 1.5 * 1024 * 1024) return file;
    try {
      const bmp = await createImageBitmap(file, { imageOrientation: 'from-image' });
      const max = kind === 'hero' ? 2800 : 2000;
      const k = Math.min(1, max / Math.max(bmp.width, bmp.height));
      const c = document.createElement('canvas');
      c.width = Math.round(bmp.width * k); c.height = Math.round(bmp.height * k);
      c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
      const blob = await new Promise((r) => c.toBlob(r, 'image/jpeg', 0.9));
      return blob && blob.size < file.size ? new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file;
    } catch (e) { return file; }
  };
  const mb = (n) => (n / 1024 / 1024).toFixed(1).replace('.', ',') + ' МБ';

  /* ---------- поля ---------- */
  function field(obj, f) {
    const val = get(obj, f.k);
    const id = uid('f');
    const label = h('label', { for: id }, f.label, f.hint ? h('small', {}, f.hint) : null);
    let input;
    const onChange = (v) => { set(obj, f.k, v); if (!f.local) markDirty(); f.after && f.after(v); };
    switch (f.type) {
      case 'textarea':
        input = h('textarea', { id, rows: f.rows || 3, oninput: (e) => onChange(e.target.value) });
        input.value = val || '';
        break;
      case 'lines':
        input = h('textarea', { id, rows: f.rows || 4, oninput: (e) => onChange(e.target.value.split('\n').map((s) => s.trim()).filter(Boolean)) });
        input.value = (val || []).join('\n');
        break;
      case 'toggle':
        input = h('input', { id, type: 'checkbox', onchange: (e) => onChange(e.target.checked) });
        input.checked = !!val;
        return h('div', { class: 'field field--toggle' }, input, label);
      case 'select': {
        const opts = typeof f.options === 'function' ? f.options() : f.options;
        const labels = f.labels ? f.labels() : {};
        input = h('select', { id, onchange: (e) => onChange(e.target.value) }, opts.map((o) => h('option', { value: o, selected: o === (val || '') }, labels[o] || o || '— без кнопки —')));
        break;
      }
      case 'image':
      case 'loop':
        return mediaField(obj, f, val, label, id);
      case 'video': {
        const out = h('span', { class: 'probe' });
        const probe = async (url) => {
          if (!url) { out.textContent = 'Нет ссылки — на сайте покажется превью-петля'; out.className = 'probe'; return; }
          const r = await fetch('?action=video&url=' + encodeURIComponent(url)).then((x) => x.json()).catch(() => ({}));
          out.textContent = r.ok ? '✓ ' + r.label : '✕ Не распознано. Подходят ссылки Kinescope, VK Видео, Rutube, YouTube, Vimeo';
          out.className = 'probe ' + (r.ok ? 'ok' : 'bad');
        };
        let t;
        input = h('input', { id, type: 'url', placeholder: 'https://kinescope.io/… или vkvideo.ru/video-…', oninput: (e) => { onChange(e.target.value.trim()); clearTimeout(t); t = setTimeout(() => probe(e.target.value.trim()), 400); } });
        input.value = val || '';
        probe(val);
        return h('div', { class: 'field' }, label, input, out);
      }
      case 'password':
        input = h('input', { id, type: 'password', autocomplete: 'new-password', oninput: (e) => onChange(e.target.value) });
        break;
      default:
        input = h('input', { id, type: 'text', oninput: (e) => onChange(e.target.value) });
        input.value = val || '';
    }
    if (f.placeholder) input.placeholder = f.placeholder;
    return h('div', { class: 'field' + (f.wide ? ' field--wide' : '') }, label, input);
  }

  function mediaField(obj, f, val, label, id) {
    const isLoop = f.type === 'loop';
    const preview = h('div', { class: 'thumb' });
    const draw = (v) => {
      preview.innerHTML = '';
      if (!v) { preview.append(h('span', {}, 'нет файла')); return; }
      if (isLoop) { const vid = h('video', { muted: true, autoplay: true, loop: true, playsinline: true }, h('source', { src: '../' + v + '.webm', type: 'video/webm' }), h('source', { src: '../' + v + '.mp4', type: 'video/mp4' })); vid.muted = true; preview.append(vid); }
      else preview.append(h('img', { src: '../' + v.replace('-1600.', '-800.'), alt: '' }));
    };
    draw(val);
    const status = h('span', { class: 'probe' });
    const bar = h('span', { class: 'progress' }, h('i'));
    const kind = f.kind || (isLoop ? 'loop' : 'cover');
    const accept = isLoop ? 'video/mp4,video/webm' : 'image/jpeg,image/png,image/webp';
    const handle = async (file) => {
      if (!file) return;
      if (isLoop ? !/^video\//.test(file.type) : !/^image\//.test(file.type)) { status.textContent = isLoop ? '✕ Нужно видео MP4' : '✕ Нужно фото JPG, PNG или WebP'; status.className = 'probe bad'; return; }
      const orig = file.size;
      if (!isLoop) { status.textContent = 'Готовлю фото…'; status.className = 'probe'; file = await compress(file, kind); }
      zone.classList.add('is-busy'); bar.firstChild.style.width = '0%';
      status.textContent = 'Загружаю ' + mb(file.size) + (file.size < orig ? ' (ужато с ' + mb(orig) + ')' : '') + '…';
      const r = await upload({ action: 'upload', kind, name: f.nameFrom ? get(obj, f.nameFrom) || '' : '' }, file, (p) => { bar.firstChild.style.width = Math.round(p * 100) + '%'; });
      zone.classList.remove('is-busy');
      if (!r.ok) { status.textContent = '✕ ' + (r.error || 'Ошибка'); status.className = 'probe bad'; return; }
      set(obj, f.k, r.path); draw(r.path); markDirty();
      status.textContent = '✓ Загружено. Не забудьте «Сохранить»'; status.className = 'probe ok';
    };
    const fileInput = h('input', { id, type: 'file', accept, onchange: (e) => { handle(e.target.files[0]); e.target.value = ''; } });
    const clear = h('button', { type: 'button', class: 'ghost', onclick: () => { set(obj, f.k, ''); draw(''); markDirty(); } }, 'Убрать');
    const zone = h('div', { class: 'drop' }, preview, h('div', { class: 'drop__info' },
      h('p', { class: 'drop__title' }, isLoop ? 'Перетащите видео сюда' : 'Перетащите фото сюда'),
      h('p', { class: 'hint' }, 'или ', h('label', { class: 'link', for: id }, 'выберите файл'), f.hint2 ? ' · ' + f.hint2 : ''),
      bar, status, clear), fileInput);
    zone.addEventListener('dragover', (e) => { if ([...e.dataTransfer.types].includes('Files')) { e.preventDefault(); e.stopPropagation(); zone.classList.add('is-over'); } });
    zone.addEventListener('dragleave', () => zone.classList.remove('is-over'));
    zone.addEventListener('drop', (e) => { if (!e.dataTransfer.files.length) return; e.preventDefault(); e.stopPropagation(); zone.classList.remove('is-over'); handle(e.dataTransfer.files[0]); });
    return h('div', { class: 'field field--media' }, label, zone);
  }

  /* ---------- редактор списков ---------- */
  function listEditor(path, cfg) {
    let items = get(state, path);
    if (!Array.isArray(items)) { items = []; set(state, path, items); }
    const wrap = h('div', { class: 'list' });
    let dragFrom = null;
    const render = (openIdx = -1) => {
      wrap.innerHTML = '';
      items.forEach((it, i) => {
        const title = (cfg.title(it) || 'Без названия');
        const move = (d) => { const j = i + d; if (j < 0 || j >= items.length) return; [items[i], items[j]] = [items[j], items[i]]; markDirty(); render(j); };
        const thumbSrc = cfg.thumb && cfg.thumb(it);
        const summary = h('summary', {},
          h('span', { class: 'drag', title: 'Перетащите, чтобы поменять порядок' }, '⋮⋮'),
          thumbSrc ? h('img', { class: 'mini', src: '../' + thumbSrc.replace('-1600.', '-800.'), alt: '' }) : null,
          h('span', { class: 'ttl' }, title, it.hidden ? h('em', {}, ' скрыто') : null),
          h('span', { class: 'acts' },
            h('button', { type: 'button', class: 'ghost', title: 'Выше', onclick: (e) => { e.preventDefault(); move(-1); } }, '↑'),
            h('button', { type: 'button', class: 'ghost', title: 'Ниже', onclick: (e) => { e.preventDefault(); move(1); } }, '↓'),
            cfg.noHide ? null : h('button', { type: 'button', class: 'ghost', onclick: (e) => { e.preventDefault(); it.hidden = !it.hidden; markDirty(); render(i); } }, it.hidden ? 'Показать' : 'Скрыть'),
            h('button', { type: 'button', class: 'ghost danger', onclick: (e) => { e.preventDefault(); if (confirm(`Удалить «${title}»?`)) { items.splice(i, 1); markDirty(); render(); } } }, 'Удалить')));
        const body = h('div', { class: 'grid' }, cfg.fields.map((f) => field(it, f)));
        const d = h('details', { class: 'item' + (it.hidden ? ' is-hidden' : ''), open: i === openIdx, draggable: 'true' }, summary, body);
        d.addEventListener('dragstart', (e) => { if (!e.target.closest('summary') && e.target !== d) return; dragFrom = i; d.classList.add('dragging'); e.dataTransfer.effectAllowed = 'move'; });
        d.addEventListener('dragend', () => d.classList.remove('dragging'));
        d.addEventListener('dragover', (e) => { e.preventDefault(); d.classList.add('over'); });
        d.addEventListener('dragleave', () => d.classList.remove('over'));
        d.addEventListener('drop', (e) => { e.preventDefault(); d.classList.remove('over'); if (dragFrom == null || dragFrom === i) return; const [m] = items.splice(dragFrom, 1); items.splice(i, 0, m); dragFrom = null; markDirty(); render(i); });
        body.addEventListener('dragstart', (e) => e.stopPropagation());
        body.querySelectorAll('input,textarea,select').forEach((el) => { el.addEventListener('focus', () => (d.draggable = false)); el.addEventListener('blur', () => (d.draggable = true)); });
        wrap.append(d);
      });
      wrap.append(h('button', { type: 'button', class: 'btn btn--add', onclick: () => { items[cfg.addTop ? 'unshift' : 'push'](cfg.make()); markDirty(); render(cfg.addTop ? 0 : items.length - 1); } }, '+ ' + cfg.addLabel));
    };
    render();
    return wrap;
  }

  const section = (title, hint, ...kids) => h('section', { class: 'card' }, h('h2', {}, title), hint ? h('p', { class: 'hint' }, hint) : null, ...kids);
  const fields = (obj, list) => h('div', { class: 'grid' }, list.map((f) => field(obj, f)));
  const cats = () => (state.categories && state.categories.length ? state.categories : ['Реклама']);

  /* ---------- вкладки ---------- */
  const TABS = [
    ['works', 'Работы', () => [
      section('Работы', 'Порядок на сайте = порядок здесь. Перетащите карточку за ⋮⋮ или жмите ↑ ↓. Скрытые работы не видны на сайте, но не удаляются.',
        listEditor('works', {
          title: (w) => [w.title, w.year].filter(Boolean).join(' · '), thumb: (w) => w.cover, addLabel: 'Добавить работу', addTop: true,
          make: () => ({ id: uid('w'), title: 'Новая работа', client: '', role: '', year: String(new Date().getFullYear()), category: cats()[0], video_url: '', cover: '', task: '', did: '', result: '', quote: { text: '', author: '' }, hidden: false }),
          fields: [
            { k: 'title', label: 'Название' }, { k: 'client', label: 'Клиент' },
            { k: 'role', label: 'Моя роль', placeholder: 'Оператор-постановщик' }, { k: 'year', label: 'Год' },
            { k: 'category', label: 'Категория', type: 'select', options: cats },
            { k: 'video_url', label: 'Ссылка на видео', type: 'video', wide: true },
            { k: 'cover', label: 'Обложка', type: 'image', kind: 'cover', nameFrom: 'title', hint2: 'Горизонтальный кадр 16:9, JPG/PNG. Сайт сам ужмёт.' },
            { k: 'task', label: 'Задача', type: 'textarea', rows: 2 }, { k: 'did', label: 'Что сделал', type: 'textarea', rows: 2 },
            { k: 'result', label: 'Результат', type: 'textarea', rows: 2 },
            { k: 'quote.text', label: 'Цитата клиента', hint: 'необязательно', type: 'textarea', rows: 2 }, { k: 'quote.author', label: 'Автор цитаты' },
          ],
        })),
      section('Категории', 'По одной в строке. Кнопки-фильтры появятся, если работ в разных категориях больше одной.', fields(state, [{ k: 'categories', label: 'Список категорий', type: 'lines', rows: 4 }])),
    ]],
    ['side', 'Проекты', () => [
      section('Другие проекты', 'Где вы были не оператором: организатор, продюсер, куратор.',
        fields(state, [{ k: 'side.kicker', label: 'Строка над заголовком', placeholder: 'не только камера' }, { k: 'side.intro', label: 'Вступление', type: 'textarea', rows: 2, wide: true }]),
        listEditor('side.items', {
          title: (s) => [s.year, s.title].filter(Boolean).join(' · '), addLabel: 'Добавить проект',
          make: () => ({ id: uid('s'), title: 'Новый проект', role: '', scale: '', year: '', video_url: '', text: '', image: '', hidden: false }),
          fields: [{ k: 'title', label: 'Название' }, { k: 'role', label: 'Роль' }, { k: 'scale', label: 'Масштаб', placeholder: '40 фильмов, 3 дня' }, { k: 'year', label: 'Год' },
            { k: 'video_url', label: 'Ссылка на видео', type: 'video', wide: true },
            { k: 'text', label: 'О проекте / титры', hint: 'показывается под видео', type: 'textarea', rows: 4, wide: true },
            { k: 'image', label: 'Обложка', hint: 'кадр 16:9', type: 'image', kind: 'side', nameFrom: 'title' }],
        })),
    ]],
    ['main', 'Главный экран', () => [
      section('Первый экран', '', fields(state, [
        { k: 'hero.kicker', label: 'Строка над именем', placeholder: 'видеограф · москва' }, { k: 'hero.title', label: 'Крупная надпись', placeholder: 'Nikita Ushakov' },
        { k: 'hero.text', label: 'Две строки под именем', hint: 'перенос строки — Enter', type: 'textarea', rows: 2, wide: true },
        { k: 'hero.button', label: 'Кнопка', placeholder: 'Шоурил' },
      ])),
      section('Кто вы', '', fields(state, [
        { k: 'site.name', label: 'Имя и фамилия', placeholder: 'Никита Ушаков' }, { k: 'site.name_latin', label: 'Латиницей', hint: 'под монограммой и в футере', placeholder: 'Nikita Ushakov' },
        { k: 'site.role', label: 'Профессия', placeholder: 'видеограф' }, { k: 'site.city', label: 'Город' },
        { k: 'site.status_on', label: 'Показывать статус занятости в контактах', type: 'toggle' }, { k: 'site.status', label: 'Статус', placeholder: 'Свободен для съёмок с 15 января' },
        { k: 'site.cta', label: 'Текст кнопки внизу экрана на телефоне', placeholder: 'Обсудить проект' },
      ])),
      section('Фото', 'Чёрно-белые или приглушённые фото смотрятся лучше всего.', fields(state, [
        { k: 'hero.photo_wide', label: 'Горизонтальное (компьютер)', type: 'image', kind: 'hero', hint2: 'От 2400 px по ширине' },
        { k: 'hero.photo_tall', label: 'Вертикальное (телефон)', type: 'image', kind: 'hero', hint2: 'Портрет 3:5 или 9:16' },
        { k: 'hero.cut_wide', label: 'Вы без фона — горизонтальное', hint: 'PNG с прозрачным фоном, тот же кадр', type: 'image', kind: 'hero', hint2: 'Ставится поверх имени, как в референсе' },
        { k: 'hero.cut_tall', label: 'Вы без фона — вертикальное', type: 'image', kind: 'hero', hint2: 'PNG с прозрачным фоном, тот же кадр' },
      ])),
      section('Обо мне и цифры', '', fields(state, [{ k: 'about.kicker', label: 'Строка над текстом', placeholder: 'обо мне' }, { k: 'about.text', label: 'Пара предложений о том, как вы работаете', type: 'textarea', rows: 3, wide: true }]),
        listEditor('about.facts', { title: (f) => `${f.value || ''} — ${f.label || ''}`, addLabel: 'Добавить цифру', noHide: true, make: () => ({ value: '', label: '' }), fields: [{ k: 'value', label: 'Цифра' }, { k: 'label', label: 'Подпись' }] })),
      section('Шоурил', '', fields(state, [
        { k: 'reel.title', label: 'Название' }, { k: 'reel.duration', label: 'Длительность', placeholder: '1:32' },
        { k: 'reel.video_url', label: 'Ссылка на шоурил', type: 'video', wide: true },
        { k: 'reel.poster', label: 'Кадр-обложка', type: 'image', kind: 'cover' },
        { k: 'reel.loop', label: 'Фрагмент без звука в рамке', hint: 'необязательно', type: 'loop', hint2: 'MP4 без звука, 6–10 секунд, до 5 МБ. Крутится в рамке шоурила, пока блок на экране.' },
      ])),
    ]],
    ['logos', 'Клиенты', () => [
      section('Клиенты', 'По клику на клиента открывается плашка с информацией. Логотип лучше белый PNG на прозрачном фоне; без него покажется название.',
        listEditor('logos', {
          title: (l) => l.name, thumb: (l) => l.image, addLabel: 'Добавить клиента',
          make: () => ({ name: 'Клиент', image: '', sphere: '', year: '', about: '', work: '', work_id: '', hidden: false }),
          fields: [
            { k: 'name', label: 'Название' }, { k: 'sphere', label: 'Сфера', placeholder: 'Бренд одежды' },
            { k: 'year', label: 'Год' }, { k: 'image', label: 'Логотип', hint: 'необязательно', type: 'image', kind: 'logo' },
            { k: 'about', label: 'О клиенте', hint: 'в плашке по клику', type: 'textarea', rows: 2, wide: true },
            { k: 'work', label: 'Что делали вместе', type: 'textarea', rows: 3, wide: true },
            { k: 'work_id', label: 'Кнопка «Смотреть» — какая работа', type: 'select', options: () => [''].concat((state.works || []).map((w) => w.id)), labels: () => Object.fromEntries((state.works || []).map((w) => [w.id, w.title])) },
          ],
        })),
    ]],
    ['process', 'Как работаю', () => [
      section('Как работаю', 'Здесь же — команда, отзывы и частые вопросы. Шагов лучше 4, не больше.', listEditor('process', { title: (p) => `${p.title || ''} · ${p.time || ''}`, addLabel: 'Добавить шаг', noHide: true, make: () => ({ title: '', time: '', text: '' }), fields: [{ k: 'title', label: 'Шаг' }, { k: 'time', label: 'Срок' }, { k: 'text', label: 'Описание', type: 'textarea', rows: 2, wide: true }] })),
      section('Команда', 'Блок после «Как работаю». Роли, которые вы подключаете под задачу. Пустой список — блок скрыт.',
        fields(state, [{ k: 'team.kicker', label: 'Строка над заголовком', placeholder: 'под задачу' }, { k: 'team.title', label: 'Заголовок', placeholder: 'Команда' },
          { k: 'team.intro', label: 'Вступление', type: 'textarea', rows: 2, wide: true }, { k: 'team.note', label: 'Строка под списком', placeholder: 'от 1 до 12 человек на площадке', wide: true }]),
        listEditor('team.items', { title: (t) => t.role, addLabel: 'Добавить роль', make: () => ({ role: '', text: '', hidden: false }), fields: [{ k: 'role', label: 'Роль' }, { k: 'text', label: 'Чем помогает', wide: true }] })),
      section('Отзывы', 'Показываются после блока «Как работаю». Лучше 2–4 коротких отзыва.', listEditor('reviews', { title: (r) => r.author + (r.role ? ' · ' + r.role : ''), addLabel: 'Добавить отзыв', make: () => ({ text: '', author: '', role: '', hidden: false }), fields: [{ k: 'text', label: 'Текст отзыва', type: 'textarea', rows: 3, wide: true }, { k: 'author', label: 'Имя' }, { k: 'role', label: 'Должность, компания' }] })),
      section('Частые вопросы', '', listEditor('faq', { title: (f) => f.q, addLabel: 'Добавить вопрос', make: () => ({ q: '', a: '' }), fields: [{ k: 'q', label: 'Вопрос', wide: true }, { k: 'a', label: 'Ответ', type: 'textarea', rows: 3, wide: true }] })),
    ]],
    ['contact', 'Контакты', () => [
      section('Связь', '', fields(state, [
        { k: 'contact.kicker', label: 'Строка над заголовком', hint: 'если статус выключен' }, { k: 'contact.title', label: 'Заголовок', placeholder: 'Обсудим проект' },
        { k: 'contact.sub', label: 'Подзаголовок', type: 'textarea', rows: 2, wide: true },
        { k: 'contact.telegram', label: 'Telegram (без @)' }, { k: 'contact.whatsapp', label: 'WhatsApp (номер цифрами)', placeholder: '79991234567' },
        { k: 'contact.email', label: 'Почта' }, { k: 'contact.phone', label: 'Телефон', hint: 'необязательно' },
        { k: 'contact.project_types', label: 'Варианты «Что снимаем»', type: 'lines', rows: 5 }, { k: 'contact.budgets', label: 'Варианты бюджета', hint: 'пусто — вопрос скрыт', type: 'lines', rows: 4 },
      ])),
      section('Соцсети', 'Если добавляете Instagram — по закону РФ рядом нужна пометка, что Meta признана экстремистской.', listEditor('contact.socials', { title: (s) => s.label, addLabel: 'Добавить соцсеть', noHide: true, make: () => ({ label: '', url: '' }), fields: [{ k: 'label', label: 'Название' }, { k: 'url', label: 'Ссылка' }] })),
      section('Поиск и аналитика', '', fields(state, [
        { k: 'site.meta_title', label: 'Заголовок для поисковиков', wide: true }, { k: 'site.meta_description', label: 'Описание для поисковиков', type: 'textarea', rows: 2, wide: true },
        { k: 'site.domain', label: 'Адрес сайта', placeholder: 'https://nikita.ru' }, { k: 'site.metrika_id', label: 'Номер счётчика Яндекс Метрики', hint: 'необязательно' },
      ])),
    ]],
    ['leads', 'Заявки', () => {
      const STATUS = { new: 'Новая', work: 'В работе', done: 'Закрыта' };
      let filter = 'all';
      const list = h('div', { class: 'leads' });
      const chips = h('div', { class: 'chips' });
      const contactLinks = (l) => {
        const c = (l.contact || '').trim();
        const out = [];
        const tgm = c.match(/(?:t\.me\/|@)([A-Za-z0-9_]{4,})/);
        if (tgm) out.push(h('a', { class: 'btn btn--sm', href: 'https://t.me/' + tgm[1] + '?text=' + encodeURIComponent('Здравствуйте, ' + (l.name || '') + '! Это Никита, по вашей заявке с сайта.'), target: '_blank' }, 'Написать в Telegram'));
        const digits = c.replace(/\D/g, '');
        if (!tgm && digits.length >= 10) {
          const num = digits.length === 11 && digits[0] === '8' ? '7' + digits.slice(1) : digits;
          out.push(h('a', { class: 'btn btn--sm', href: 'https://wa.me/' + num + '?text=' + encodeURIComponent('Здравствуйте, ' + (l.name || '') + '! Это Никита, по вашей заявке с сайта.'), target: '_blank' }, 'WhatsApp'));
          out.push(h('a', { class: 'ghost', href: 'tel:+' + num }, 'Позвонить'));
        }
        const where = { telegram: 'в Telegram', whatsapp: 'в WhatsApp', email: 'на почте' }[l.via];
        if (where && !tgm && digits.length < 10) out.push(h('span', { class: 'hint' }, 'Клиент открыл чат с вами ' + where + ' с готовым текстом — проверьте сообщения. Если сообщения нет, значит, не нажал «Отправить».'));
        return out;
      };
      const render = () => {
        const counts = { all: A.leads.length, new: 0, work: 0, done: 0 };
        A.leads.forEach((l) => { counts[l.status || 'new']++; });
        chips.innerHTML = '';
        [['all', 'Все'], ['new', 'Новые'], ['work', 'В работе'], ['done', 'Закрытые']].forEach(([k, t]) =>
          chips.append(h('button', { type: 'button', class: 'chip' + (filter === k ? ' is-on' : ''), onclick: () => { filter = k; render(); } }, `${t} · ${counts[k]}`)));
        list.innerHTML = '';
        const rows = A.leads.filter((l) => filter === 'all' || (l.status || 'new') === filter);
        if (!rows.length) list.append(h('p', { class: 'hint' }, A.leads.length ? 'Здесь пусто.' : 'Пока заявок нет. Как только кто-то заполнит форму на сайте, она появится здесь.'));
        rows.forEach((l) => {
          const sel = h('select', { class: 'status status--' + (l.status || 'new'), onchange: async (e) => {
            const st = e.target.value; const r = await post({ action: 'lead_status', id: l.id, status: st });
            if (r.ok) { l.status = st; render(); updateLeadCount(); }
          } }, Object.entries(STATUS).map(([k, t]) => h('option', { value: k, selected: (l.status || 'new') === k }, t)));
          list.append(h('article', { class: 'lead' + ((l.status || 'new') === 'new' ? ' is-new' : '') },
            h('header', {}, h('div', {}, h('h3', {}, l.name || 'Без имени'), h('p', { class: 'hint' }, [l.date, ({ telegram: 'через Telegram', whatsapp: 'через WhatsApp', email: 'через почту' }[l.via] || 'через форму')].filter(Boolean).join(' · '))), sel),
            h('dl', {}, [['Контакт', l.contact], ['Что снимаем', l.type], ['Бюджет', l.budget]].filter(([, v]) => v).map(([k, v]) => h('div', {}, h('dt', {}, k), h('dd', {}, v)))),
            l.message ? h('p', { class: 'lead__msg' }, l.message) : null,
            h('div', { class: 'row' }, contactLinks(l))));
        });
      };
      render();
      return [section('Заявки с сайта', 'Копии заявок, которые клиенты отправили вам в личку. Отмечайте статус, чтобы ничего не потерять.',
        h('div', { class: 'row row--between' }, chips, A.leads.length ? h('a', { class: 'ghost', href: '?action=leads_csv' }, 'Скачать для Excel') : null), list)];
    }],
    ['history', 'История', () => {
      const box = h('div', { class: 'history' }, h('p', { class: 'hint' }, 'Загружаю…'));
      fetch('?action=history').then((r) => r.json()).then((r) => {
        box.innerHTML = '';
        if (!r.items || !r.items.length) { box.append(h('p', { class: 'hint' }, 'Пока нет сохранённых версий. Они появятся после первого «Сохранить».')); return; }
        r.items.forEach((it, i) => box.append(h('div', { class: 'version' },
          h('div', {}, h('b', {}, it.date), h('p', { class: 'hint' }, `${it.works} работ · ${it.clients} клиентов` + (it.first ? ` · первая работа: «${it.first}»` : ''))),
          h('button', { type: 'button', class: i === 0 ? 'btn btn--sm' : 'ghost', onclick: async () => {
            if (!confirm(`Вернуть сайт к версии от ${it.date}? Текущая версия тоже сохранится в истории.`)) return;
            const res = await post({ action: 'restore', file: it.file });
            if (!res.ok) { alert(res.error || 'Не получилось'); return; }
            Object.keys(state).forEach((k) => delete state[k]); Object.assign(state, res.content);
            dirty = false; saveBtn.disabled = true; saveState.textContent = '✓ Версия от ' + it.date + ' возвращена';
            show('history');
          } }, 'Вернуть эту версию'))));
      }).catch(() => { box.innerHTML = ''; box.append(h('p', { class: 'hint' }, 'Не получилось загрузить историю.')); });
      return [section('История версий', 'Сайт хранит 20 последних сохранений. Если что-то пошло не так — верните нужную версию. Версия сохраняется до каждого изменения, поэтому вернуть можно и «как было минуту назад».', box)];
    }],
    ['settings', 'Настройки', () => {
      const s = { new_password: '', repeat: '' };
      const out = h('p', { class: 'probe' });
      const form = fields(s, [
        { k: 'new_password', label: 'Новый пароль', hint: 'минимум 8 символов', type: 'password', local: true },
        { k: 'repeat', label: 'Ещё раз', type: 'password', local: true },
      ]);
      const fail = (t) => { out.textContent = '✕ ' + t; out.className = 'probe bad'; };
      return [
        section('Пароль админки', 'Пароль меняется сразу, отдельно от кнопки «Сохранить».', form,
          h('div', { class: 'row' }, h('button', { type: 'button', class: 'btn', onclick: async () => {
            if (s.new_password.length < 8) return fail('Пароль — минимум 8 символов');
            if (s.new_password !== s.repeat) return fail('Пароли не совпадают');
            const r = await post({ action: 'settings', new_password: s.new_password });
            if (!r.ok) return fail(r.error || 'Не получилось');
            s.new_password = s.repeat = ''; form.querySelectorAll('input').forEach((el) => { el.value = ''; });
            out.textContent = '✓ Пароль изменён'; out.className = 'probe ok';
          } }, 'Сменить пароль')), out),
        section('Куда приходят заявки', 'Клиенты отправляют заявку вам в личку — в Telegram, WhatsApp или на почту, которые указаны во вкладке «Контакты». Копия каждой заявки сохраняется во вкладке «Заявки».'),
      ];
    }],
  ];

  const nav = document.querySelector('.tabs');
  let current = (location.hash || '#works').slice(1);
  const show = (id) => {
    current = TABS.some((t) => t[0] === id) ? id : 'works';
    history.replaceState(null, '', '#' + current);
    nav.querySelectorAll('button').forEach((b) => b.setAttribute('aria-selected', b.dataset.id === current));
    app.innerHTML = '';
    TABS.find((t) => t[0] === current)[2]().forEach((el) => app.append(el));
    window.scrollTo(0, 0);
  };
  TABS.forEach(([id, title]) => nav.append(h('button', { type: 'button', role: 'tab', 'data-id': id, onclick: () => show(id) }, title)));
  // счётчик новых заявок на вкладке
  const updateLeadCount = () => {
    const n = A.leads.filter((l) => (l.status || 'new') === 'new').length;
    const b = nav.querySelector('[data-id="leads"]');
    b.textContent = 'Заявки';
    if (n) b.append(h('span', { class: 'badge' }, String(n)));
  };
  updateLeadCount();
  show(current);
  addEventListener('hashchange', () => { const id = location.hash.slice(1); if (id && id !== current) show(id); });

  saveBtn.addEventListener('click', async () => {
    saveBtn.disabled = true; saveState.textContent = 'Сохраняю…';
    const r = await post({ action: 'save', content: JSON.stringify(state) });
    if (r.ok) { dirty = false; saveState.textContent = '✓ Сохранено — сайт уже обновился'; }
    else { saveBtn.disabled = false; saveState.textContent = '✕ ' + (r.error || 'Не сохранилось'); }
    syncDock();
  });

  // Предпросмотр: сайт с несохранёнными правками, видите только вы
  const previewBtn = document.getElementById('preview');
  previewBtn.addEventListener('click', async () => {
    const win = window.open('about:blank', '_blank');
    const r = await post({ action: 'preview', content: JSON.stringify(state) });
    if (!r.ok) { if (win) win.close(); alert(r.error || 'Не получилось'); return; }
    const url = '../?preview=' + Date.now();
    if (win) win.location.href = url; else location.href = url;
  });

  // Нижняя панель на телефоне дублирует кнопки шапки
  const dock = document.querySelector('.dock');
  const syncDock = () => { dock.querySelector('[data-proxy="save"]').disabled = saveBtn.disabled; dock.querySelector('.dock__state').textContent = saveState.textContent; };
  new MutationObserver(syncDock).observe(saveState, { childList: true, characterData: true, subtree: true });
  dock.addEventListener('click', (e) => { const b = e.target.closest('[data-proxy]'); if (b) document.getElementById(b.dataset.proxy).click(); });
  new MutationObserver(syncDock).observe(saveBtn, { attributes: true, attributeFilter: ['disabled'] });
  syncDock();
  addEventListener('keydown', (e) => { if ((e.metaKey || e.ctrlKey) && e.key === 's') { e.preventDefault(); if (!saveBtn.disabled) saveBtn.click(); } });
})();
