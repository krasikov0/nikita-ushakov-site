<?php
declare(strict_types=1);
require __DIR__ . '/lib/content.php';
require __DIR__ . '/lib/video.php';

$c = content_load();
// Предпросмотр из админки: несохранённые правки видит только вошедший админ
$isPreview = false;
if (isset($_GET['preview'])) {
    session_name('nk_admin');
    session_start(['read_and_close' => true]);
    if (!empty($_SESSION['ok']) && !empty($_SESSION['preview']) && is_array($_SESSION['preview'])) {
        $c = $_SESSION['preview'];
        $isPreview = true;
        header('X-Robots-Tag: noindex');
        header('Cache-Control: no-store');
    }
}
$site = $c['site'] ?? [];
$hero = $c['hero'] ?? [];
$about = $c['about'] ?? [];
$reel = $c['reel'] ?? [];
$logos = visible($c['logos'] ?? []);
$works = visible($c['works'] ?? []);
$side = visible(get($c, 'side.items', []));
$process = $c['process'] ?? [];
$contact = $c['contact'] ?? [];
$faq = visible($c['faq'] ?? []);
$cta = $site['cta'] ?? 'Обсудить проект';
$name = $site['name'] ?? '';
$nameLatin = $site['name_latin'] ?? $name;
$domain = rtrim((string)($site['domain'] ?? ''), '/');
$v = '?v=' . @filemtime(__DIR__ . '/assets/js/main.js');

// Категории, у которых есть работы
$cats = [];
foreach ($c['categories'] ?? [] as $cat) {
    foreach ($works as $w) {
        if (($w['category'] ?? '') === $cat) { $cats[] = $cat; break; }
    }
}

// Первый экран — один кадр
$slide = [
    'wide' => $hero['photo_wide'] ?? '', 'tall' => $hero['photo_tall'] ?? '',
    'kicker' => $hero['kicker'] ?? '', 'title' => $hero['title'] ?? $nameLatin, 'text' => $hero['text'] ?? '',
    'btn' => $hero['button'] ?? 'Шоурил',
];
$reviews = visible($c['reviews'] ?? []);
$worksById = [];
foreach ($works as $w) { if (!empty($w['id'])) $worksById[$w['id']] = $w; }

function embed_for(array $item): string {
    $e = video_embed((string)($item['video_url'] ?? ''));
    if ($e) return json_encode($e, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (!empty($item['loop'])) return json_encode(['provider' => 'file', 'embed' => $item['loop'] . '.mp4', 'draft' => true], JSON_UNESCAPED_SLASHES);
    return '';
}
/** srcset: name.webp + name-sm.webp (если есть), для обложек -1600/-800 */
function hero_srcset(string $src, int $w): string {
    if (!$src) return '';
    if (preg_match('/-1600\.webp$/', $src)) return img_variant($src, 800) . ' 800w, ' . $src . ' 1600w';
    $sm = preg_replace('/\.(webp|jpg)$/', '-sm.$1', $src);
    $out = $src . ' ' . $w . 'w';
    if ($sm && $sm !== $src && is_file(ROOT . '/' . $sm)) $out = $sm . ' ' . (int)($w / 2) . 'w, ' . $out;
    return $out;
}
function icon(string $n): string {
    $p = [
        'tg' => '<path d="M21 4 3 11l6 2 2 6 3-4 5 4z" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linejoin="round"/>',
        'wa' => '<path d="M4 20l1.3-4A8 8 0 1 1 8 18.7z" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linejoin="round"/>',
        'vk' => '<path d="M3 7c.2 5.5 3.2 10 8.5 10h.5v-3.2c1.9.2 3.3 1.6 3.9 3.2H19c-.8-2.6-2.7-4-3.9-4.6 1.2-.7 2.8-2.4 3.2-5.4h-2.6c-.6 2.2-2.2 4-3.7 4.2V7H9.5v7.2C7.9 13.8 6 12 5.9 7z" fill="currentColor"/>',
        'mail' => '<path d="M3.5 6h17v12h-17zM4 6.5l8 6.5 8-6.5" fill="none" stroke="currentColor" stroke-width="1.3"/>',
        'play' => '<path d="M9.7 7.5v9l7-4.5z" fill="currentColor"/>',
    ];
    return '<svg viewBox="0 0 24 24" aria-hidden="true">' . ($p[$n] ?? '') . '</svg>';
}
function social_icon(string $label): string {
    $l = mb_strtolower($label);
    if (strpos($l, 'telegram') !== false || strpos($l, 'телеграм') !== false) return icon('tg');
    if (strpos($l, 'vk') !== false || strpos($l, 'вк') !== false) return icon('vk');
    if (strpos($l, 'whatsapp') !== false) return icon('wa');
    if (strpos($l, 'instagram') !== false) return '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="4" width="16" height="16" rx="4.5" fill="none" stroke="currentColor" stroke-width="1.3"/><circle cx="12" cy="12" r="3.6" fill="none" stroke="currentColor" stroke-width="1.3"/><circle cx="16.6" cy="7.4" r=".9" fill="currentColor"/></svg><sup>*</sup>';
    return '<span class="soc-txt">' . e($label) . '</span>';
}

$tg = trim((string)($contact['telegram'] ?? ''), "@ \t");
$wa = preg_replace('/\D+/', '', (string)($contact['whatsapp'] ?? ''));
$email = trim((string)($contact['email'] ?? ''));
// Готовый текст для Telegram/WhatsApp: человек открывает чат, а сообщение уже в поле ввода
$helloName = 'Здравствуйте, ' . (preg_split('/\s+/u', trim($name))[0] ?: 'Никита') . '!';
$hello = $helloName . ' Хочу обсудить съёмку.';
function tg_link(string $user, string $text = ''): string {
    return 'https://t.me/' . rawurlencode($user) . ($text !== '' ? '?text=' . rawurlencode($text) : '');
}
$socials = array_values(array_filter($contact['socials'] ?? [], fn($s) => !empty($s['url'])));
$monogram = '<svg class="mono__mark" viewBox="0 0 44 30" aria-hidden="true"><path pathLength="1" d="M3 27V3l15 24V3M26 3v15a8 8 0 0 0 16 0V3" fill="none" stroke="currentColor" stroke-width="1.1"/></svg>';
$plural = function (int $n, array $f): string { $m = $n % 100; $k = $n % 10; return $f[($m >= 11 && $m <= 14) ? 2 : ($k === 1 ? 0 : ($k >= 2 && $k <= 4 ? 1 : 2))]; };
?><!doctype html>
<html lang="ru" class="no-js">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e($site['meta_title'] ?? $name) ?></title>
<meta name="description" content="<?= e($site['meta_description'] ?? '') ?>">
<meta name="theme-color" content="#0b0b0b">
<meta property="og:type" content="website">
<meta property="og:title" content="<?= e($site['meta_title'] ?? $name) ?>">
<meta property="og:description" content="<?= e($site['meta_description'] ?? '') ?>">
<meta property="og:image" content="<?= e(($domain ? $domain . '/' : '') . 'assets/img/og.jpg') ?>">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:site_name" content="<?= e($nameLatin) ?>">
<?php if ($domain): ?><meta property="og:url" content="<?= e($domain) ?>/"><?php endif; ?>
<meta name="twitter:card" content="summary_large_image">
<?php if ($domain): ?><link rel="canonical" href="<?= e($domain) ?>/"><?php endif; ?>
<link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
<link rel="preload" href="assets/fonts/onest-latin.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="assets/fonts/onest-cyrillic.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" as="image" imagesrcset="<?= e(hero_srcset($slide['wide'], 2400)) ?>" imagesizes="100vw" media="(min-width: 768px), (orientation: landscape)" fetchpriority="high">
<link rel="preload" as="image" imagesrcset="<?= e(hero_srcset($slide['tall'] ?: $slide['wide'], 1200)) ?>" imagesizes="100vw" media="(max-width: 767px) and (orientation: portrait)" fetchpriority="high">
<style><?= trim(preg_replace(['~/\*.*?\*/~s', '~\s+~', '~\s*([{};:,>])\s*~'], ['', ' ', '$1'], str_replace('url(../', 'url(assets/', (string)file_get_contents(__DIR__ . '/assets/css/main.css')))) ?></style>
<script>document.documentElement.className='js'+(matchMedia('(prefers-reduced-motion: reduce)').matches?'':' fx')</script>
<script type="application/ld+json"><?= json_encode(array_filter([
    '@context' => 'https://schema.org', '@type' => 'Person', 'name' => $name, 'alternateName' => $nameLatin,
    'jobTitle' => $site['role'] ?? '', 'address' => ['@type' => 'PostalAddress', 'addressLocality' => $site['city'] ?? ''],
    'email' => $email ?: null, 'url' => $domain ?: null,
]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
</head>
<body>
<?php if ($isPreview): ?><div class="preview-bar">Предпросмотр — правки ещё не сохранены. Посетители их не видят.</div><?php endif; ?>
<a class="skip" href="#works">К работам</a>

<header class="bar">
  <button class="burger" type="button" aria-label="Меню" aria-expanded="false" aria-controls="menu"><i></i><i></i></button>
  <a class="mono" href="#top"><?= $monogram ?><span><?= e($nameLatin) ?></span></a>
  <div class="bar__right">
    <a class="bar__cta" href="#contact" data-goal="cta_header"><?= e($cta) ?></a>
    <?php if ($tg): ?><a class="ico" href="<?= e(tg_link($tg, $hello)) ?>" target="_blank" rel="noopener" aria-label="Написать в Telegram" data-goal="tg_header"><?= icon('tg') ?></a><?php endif; ?>
    <button class="ico ico--ring" type="button" data-open="reel" aria-label="Смотреть шоурил" data-goal="reel_header"><?= icon('play') ?></button>
  </div>
</header>

<nav class="menu" id="menu" aria-label="Разделы" data-lenis-prevent hidden>
  <ul>
    <li><a href="#works">Работы</a></li>
    <li><a href="#reel" data-open="reel">Шоурил</a></li>
    <?php if ($side): ?><li><a href="#projects">Проекты</a></li><?php endif; ?>
    <li><a href="#process">Как работаю</a></li>
        <?php if ($reviews): ?><li><a href="#reviews">Отзывы</a></li><?php endif; ?>
    <?php if ($faq): ?><li><a href="#faq">Вопросы</a></li><?php endif; ?>
    <li><a href="#contact">Контакты</a></li>
  </ul>
  <p class="menu__foot"><?php if ($tg): ?><a href="<?= e(tg_link($tg, $hello)) ?>" target="_blank" rel="noopener">Telegram</a><?php endif; ?><?php if ($email): ?><a href="mailto:<?= e($email) ?>"><?= e($email) ?></a><?php endif; ?></p>
</nav>

<main>
<section class="hero" id="top">
  <?php if ($slide['wide'] && strpos($slide['wide'], 'uploads/hero-') !== 0): ?>
  <div class="slide">
    <picture>
      <?php if ($slide['tall']): ?><source media="(max-width: 767px) and (orientation: portrait)" srcset="<?= e(hero_srcset($slide['tall'], 1200)) ?>" sizes="100vw"><?php endif; ?>
      <img src="<?= e($slide['wide']) ?>" srcset="<?= e(hero_srcset($slide['wide'], 2400)) ?>" sizes="100vw" alt="<?= e($name . ', ' . ($site['role'] ?? '')) ?>" fetchpriority="high" decoding="async">
    </picture>
  </div>
  <?php if (!empty($hero['cut_wide'])): ?>
  <div class="hero__cut" aria-hidden="true">
    <picture>
      <?php if (!empty($hero['cut_tall'])): ?><source media="(max-width: 767px) and (orientation: portrait)" srcset="<?= e(hero_srcset($hero['cut_tall'], 1200)) ?>" sizes="100vw"><?php endif; ?>
      <img src="<?= e($hero['cut_wide']) ?>" srcset="<?= e(hero_srcset($hero['cut_wide'], 2400)) ?>" sizes="100vw" alt="" decoding="async">
    </picture>
  </div>
  <?php endif; ?>
  <?php endif; ?>

  <div class="hero__copy">
    <p class="kicker hero__kicker"><?= e($slide['kicker']) ?></p>
    <p class="kicker hero__side">Портфолио<br><?= date('Y') ?></p>
    <h1 class="hero__title tex"><?php foreach (preg_split('/\s+/u', trim((string)$slide['title'])) as $wd): ?><span class="w"><?= e($wd) ?></span> <?php endforeach; ?></h1>
    <p class="hero__text"><?= nl($slide['text']) ?></p>
    <div class="hero__actions"><button class="btn hero__btn" type="button" data-open="reel" data-goal="hero_btn"><?= e($slide['btn']) ?></button><a class="hero__link" href="#works">Смотреть работы</a></div>
  </div>

  <div class="hero__foot">
    <span class="hero__city"><?= e($site['city'] ?? '') ?></span>
    <a class="hero__down" href="#about">Листайте вниз</a>
    <?php if ($socials): ?>
    <p class="hero__social"><span>Соцсети:</span><?php foreach ($socials as $s): ?><a href="<?= e($s['url']) ?>" target="_blank" rel="noopener" aria-label="<?= e($s['label'] ?? '') ?>"><?= social_icon((string)($s['label'] ?? '')) ?></a><?php endforeach; ?></p>
    <?php endif; ?>
  </div>
</section>

<section class="sec about" id="about">
  <p class="kicker"><?= e($about['kicker'] ?? '') ?></p>
  <p class="about__text"><?= e($about['text'] ?? '') ?></p>
  <?php if (!empty($about['facts'])): ?>
  <ul class="facts">
    <?php foreach ($about['facts'] as $f): ?><li><b><?= e($f['value'] ?? '') ?></b><span><?= e($f['label'] ?? '') ?></span></li><?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>

<section class="reel" id="reel">
  <button class="reel__frame" type="button" id="reel-btn" data-video='<?= e(embed_for($reel)) ?>' data-title="<?= e($reel['title'] ?? 'Шоурил') ?>" data-goal="reel_play">
    <img src="<?= e(img_variant($reel['poster'] ?? '', 1600)) ?>" srcset="<?= e(hero_srcset($reel['poster'] ?? '', 1600)) ?>" sizes="(max-width: 1240px) 100vw, 1200px" alt="" loading="lazy" decoding="async">
    <?php if (!empty($reel['loop'])): ?><video class="reel__loop" muted playsinline loop preload="none" aria-hidden="true"><?php foreach (['webm' => 'video/webm', 'mp4' => 'video/mp4'] as $ext => $type): if (is_file(ROOT . '/' . $reel['loop'] . '.' . $ext)): ?><source data-src="<?= e($reel['loop'] . '.' . $ext) ?>" type="<?= $type ?>"><?php endif; endforeach; ?></video><?php endif; ?>
    <span class="reel__copy">
      <span class="kicker"><?= e(mb_strtolower($reel['title'] ?? 'шоурил')) ?></span>
      <span class="reel__title tex">Showreel</span>
      <span class="btn"><?= icon('play') ?>Смотреть<?= !empty($reel['duration']) ? ' · ' . e($reel['duration']) : '' ?></span>
    </span>
  </button>
  <?php if ($logos): ?>
  <ul class="logos" aria-label="Клиенты">
    <?php foreach ($logos as $i => $l): $pid = 'client-' . $i; $lw = $worksById[$l['work_id'] ?? ''] ?? null; ?>
    <?php if (empty($l['about']) && empty($l['work']) && !$lw): ?><li><?php if (!empty($l['image'])): ?><img src="<?= e($l['image']) ?>" alt="<?= e($l['name'] ?? '') ?>" loading="lazy" decoding="async"><?php else: ?><span class="logos__name"><?= e($l['name'] ?? '') ?></span><?php endif; ?></li><?php continue; endif; ?>
    <li>
      <button type="button" data-panel="<?= $pid ?>" data-goal="client_open" aria-label="<?= e(($l['name'] ?? '') . ' — подробнее') ?>"><?php if (!empty($l['image'])): ?><img src="<?= e($l['image']) ?>" alt="<?= e($l['name'] ?? '') ?>" loading="lazy" decoding="async"><?php else: ?><?= e($l['name'] ?? '') ?><?php endif; ?></button>
      <template id="<?= $pid ?>">
        <p class="kicker"><?= e(implode(' · ', array_filter([mb_strtolower($l['sphere'] ?? ''), $l['year'] ?? '']))) ?></p>
        <h3 class="panel__title"><?= e($l['name'] ?? '') ?></h3>
        <?php if (!empty($l['about'])): ?><div class="panel__block"><h4>О клиенте</h4><p><?= nl((string)$l['about']) ?></p></div><?php endif; ?>
        <?php if (!empty($l['work'])): ?><div class="panel__block"><h4>Что делали вместе</h4><p><?= nl((string)$l['work']) ?></p></div><?php endif; ?>
        <?php if ($lw): ?><button class="btn panel__btn" type="button" data-work="case-<?= e($lw['id']) ?>">Смотреть: <?= e($lw['title'] ?? '') ?></button><?php endif; ?>
      </template>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>

<?php if ($works): ?>
<section class="sec works" id="works">
  <header class="head">
    <p class="kicker">избранное · <?= count($works) ?> <?= $plural(count($works), ['проект', 'проекта', 'проектов']) ?></p>
    <h2 class="title tex">Работы</h2>
  </header>
  <?php if (count($cats) > 1): ?>
  <div class="filters" role="group" aria-label="Фильтр по категориям">
    <button type="button" class="is-on" data-filter="*" aria-pressed="true">все</button>
    <?php foreach ($cats as $cat): ?><button type="button" data-filter="<?= e($cat) ?>" aria-pressed="false"><?= e(mb_strtolower($cat)) ?></button><?php endforeach; ?>
  </div>
  <?php endif; ?>
  <ol class="grid">
    <?php foreach ($works as $i => $w): $cid = 'case-' . ($w['id'] ?? $i); ?>
    <li class="work" data-cat="<?= e($w['category'] ?? '') ?>">
      <button class="work__btn" type="button" data-video='<?= e(embed_for($w)) ?>' data-title="<?= e($w['title'] ?? '') ?>" data-case="<?= e($cid) ?>" data-goal="case_open">
        <span class="work__img"><?php if (!empty($w['cover'])): ?><img src="<?= e(img_variant($w['cover'], 800)) ?>" srcset="<?= e(hero_srcset($w['cover'], 1600)) ?>" sizes="(max-width: 767px) 100vw, 50vw" alt="" loading="lazy" decoding="async"><?php endif; ?></span>
        <span class="work__line"><span class="work__n"><?= str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT) ?></span><span class="work__title"><?= e($w['title'] ?? '') ?></span><span class="work__year"><?= e($w['year'] ?? '') ?></span></span>
        <span class="work__meta"><?= e(implode(' · ', array_filter([$w['client'] ?? '', $w['role'] ?? '']))) ?></span>
      </button>
      <div class="case" id="<?= e($cid) ?>" hidden>
        <dl class="case__meta">
          <?php foreach (['client' => 'Клиент', 'role' => 'Роль', 'year' => 'Год', 'category' => 'Формат'] as $k => $label): if (!empty($w[$k])): ?>
          <div><dt><?= $label ?></dt><dd><?= e($w[$k]) ?></dd></div>
          <?php endif; endforeach; ?>
        </dl>
        <div class="case__story">
          <?php foreach (['task' => 'Задача', 'did' => 'Что сделал', 'result' => 'Результат'] as $k => $label): if (!empty($w[$k])): ?>
          <div><h3><?= $label ?></h3><p><?= nl((string)$w[$k]) ?></p></div>
          <?php endif; endforeach; ?>
          <?php if (!empty($w['quote']['text'])): ?><blockquote><p>«<?= e($w['quote']['text']) ?>»</p><?php if (!empty($w['quote']['author'])): ?><cite><?= e($w['quote']['author']) ?></cite><?php endif; ?></blockquote><?php endif; ?>
        </div>
      </div>
    </li>
    <?php endforeach; ?>
  </ol>
</section>
<?php endif; ?>

<?php if ($side): ?>
<section class="sec projects" id="projects">
  <header class="head">
    <p class="kicker"><?= e(get($c, 'side.kicker', '')) ?></p>
    <h2 class="title tex">Проекты</h2>
    <?php if (get($c, 'side.intro')): ?><p class="lead"><?= e(get($c, 'side.intro')) ?></p><?php endif; ?>
  </header>
  <ol class="grid grid--side">
    <?php foreach ($side as $i => $s): $cid = 'project-' . ($s['id'] ?? $i); ?>
    <li class="work">
      <button class="work__btn" type="button" data-video='<?= e(embed_for($s)) ?>' data-title="<?= e($s['title'] ?? '') ?>" data-case="<?= e($cid) ?>" data-goal="project_open">
        <span class="work__img"><?php if (!empty($s['image'])): ?><img src="<?= e(img_variant($s['image'], 800)) ?>" srcset="<?= e(hero_srcset($s['image'], 1600)) ?>" sizes="(max-width: 767px) 100vw, 50vw" alt="" loading="lazy" decoding="async"><?php endif; ?></span>
        <span class="work__line"><span class="work__title"><?= e($s['title'] ?? '') ?></span><span class="work__year"><?= e($s['year'] ?? '') ?></span></span>
        <span class="work__meta"><?= e(implode(' · ', array_filter([$s['role'] ?? '', $s['scale'] ?? '']))) ?></span>
      </button>
      <div class="case" id="<?= e($cid) ?>" hidden>
        <dl class="case__meta">
          <?php foreach (['role' => 'Роль', 'year' => 'Год', 'scale' => 'Масштаб'] as $k => $label): if (!empty($s[$k])): ?><div><dt><?= $label ?></dt><dd><?= e($s[$k]) ?></dd></div><?php endif; endforeach; ?>
        </dl>
        <div class="case__story"><?php if (!empty($s['text'])): ?><div><h3>О проекте</h3><p><?= nl((string)$s['text']) ?></p></div><?php endif; ?></div>
      </div>
    </li>
    <?php endforeach; ?>
  </ol>
</section>
<?php endif; ?>

<?php if ($process): ?>
<section class="sec process" id="process">
  <header class="head">
    <p class="kicker">от первого сообщения до готового ролика</p>
    <h2 class="title tex">Как работаю</h2>
  </header>
  <ol class="steps">
    <?php foreach ($process as $i => $p): ?>
    <li><span class="steps__n">0<?= $i + 1 ?></span><h3><?= e($p['title'] ?? '') ?></h3><p class="steps__time"><?= e($p['time'] ?? '') ?></p><p><?= e($p['text'] ?? '') ?></p></li>
    <?php endforeach; ?>
  </ol>
  <?php if (!empty($c['team']['intro'])): ?><figure class="team-line"><span class="team-line__tag">Команда</span><blockquote><?= e($c['team']['intro']) ?></blockquote></figure><?php endif; ?>
</section>
<?php endif; ?>


<?php if ($reviews): ?>
<section class="sec reviews" id="reviews">
  <header class="head">
    <p class="kicker">что говорят клиенты</p>
    <h2 class="title tex">Отзывы</h2>
  </header>
  <ul class="quotes">
    <?php foreach ($reviews as $r): ?>
    <li><blockquote><p>«<?= e($r['text'] ?? '') ?>»</p><footer><b><?= e($r['author'] ?? '') ?></b><span><?= e($r['role'] ?? '') ?></span></footer>
<?php foreach ($socials as $s) { if (stripos((string)($s['label'] ?? '') . ($s['url'] ?? ''), 'instagram') !== false) { echo '<p class="foot__note">* Instagram принадлежит компании Meta, признанной экстремистской организацией и запрещённой в РФ.</p>'; break; } } ?></blockquote></li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<?php if ($faq): ?>
<section class="sec faq" id="faq">
  <header class="head">
    <p class="kicker">коротко о главном</p>
    <h2 class="title tex">Вопросы</h2>
  </header>
  <div class="faq__list">
    <?php foreach ($faq as $f): ?>
    <details><summary><?= e($f['q'] ?? '') ?></summary><p><?= nl((string)($f['a'] ?? '')) ?></p></details>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<section class="sec contact" id="contact">
  <header class="head">
    <p class="kicker"><?= !empty($site['status_on']) && !empty($site['status']) ? e(mb_strtolower($site['status'])) : e($contact['kicker'] ?? '') ?></p>
    <h2 class="title tex"><?= e($contact['title'] ?? '') ?></h2>
    <p class="lead"><?= e($contact['sub'] ?? '') ?></p>
  </header>
  <ul class="channels">
    <?php if ($tg): ?><li><a href="<?= e(tg_link($tg, $hello)) ?>" target="_blank" rel="noopener" data-goal="tg_click">Telegram</a></li><?php endif; ?>
    <?php if ($wa): ?><li><a href="https://wa.me/<?= e($wa) ?>?text=<?= e(rawurlencode($hello)) ?>" target="_blank" rel="noopener" data-goal="wa_click">WhatsApp</a></li><?php endif; ?>
    <?php if ($email): ?><li><a href="mailto:<?= e($email) ?>?subject=<?= e(rawurlencode('Съёмка — заявка с сайта')) ?>&amp;body=<?= e(rawurlencode($hello)) ?>" data-goal="email_click"><?= e($email) ?></a></li><?php endif; ?>
    <?php if (!empty($contact['phone'])): ?><li><a href="tel:<?= e(preg_replace('/[^\d+]/', '', $contact['phone'])) ?>" data-goal="phone_click"><?= e($contact['phone']) ?></a></li><?php endif; ?>
  </ul>

  <form class="form" action="api/lead.php" method="post" novalidate data-tg="<?= e($tg) ?>" data-wa="<?= e($wa) ?>" data-email="<?= e($email) ?>" data-hello="<?= e($helloName) ?>">
    <p class="form__or">или заполните коротко — заявка сразу встанет в сообщение</p>
    <input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">
    <input type="hidden" name="t" value="<?= time() ?>">
    <label class="field"><span>Имя</span><input name="name" type="text" autocomplete="name" required maxlength="80"></label>
    <fieldset class="opts">
      <legend>Что снимаем</legend>
      <?php foreach ($contact['project_types'] ?? [] as $t): ?><label><input type="radio" name="type" value="<?= e($t) ?>"><span><?= e($t) ?></span></label><?php endforeach; ?>
    </fieldset>
    <?php if (!empty($contact['budgets'])): ?>
    <fieldset class="opts">
      <legend>Бюджет</legend>
      <?php foreach ($contact['budgets'] as $b): ?><label><input type="radio" name="budget" value="<?= e($b) ?>"><span><?= e($b) ?></span></label><?php endforeach; ?>
    </fieldset>
    <?php endif; ?>
    <label class="field"><span>О задаче — пара слов</span><textarea name="message" rows="1" maxlength="2000"></textarea></label>
    <label class="consent"><input type="checkbox" name="consent" value="1" required><span>Согласен на <a href="privacy.php#consent" target="_blank">обработку персональных данных</a></span></label>
    <div class="send">
      <p class="send__label">Отправить через</p>
      <div class="send__btns">
        <?php if ($tg): ?><button class="btn btn--send" type="submit" name="via" value="telegram"><?= icon('tg') ?>Telegram</button><?php endif; ?>
        <?php if ($wa): ?><button class="btn btn--send" type="submit" name="via" value="whatsapp"><?= icon('wa') ?>WhatsApp</button><?php endif; ?>
        <?php if ($email): ?><button class="btn btn--send" type="submit" name="via" value="email"><?= icon('mail') ?>Почта</button><?php endif; ?>
      </div>
    </div>
    <p class="form__note" role="status" aria-live="polite"></p>
  </form>

</section>
</main>

<footer class="foot">
  <span>© <?= date('Y') ?> <?= e($nameLatin) ?></span>
  <a href="#top">Наверх</a>
  <span class="foot__right"><a href="privacy.php">Конфиденциальность</a><?php foreach ($socials as $s): ?><a href="<?= e($s['url']) ?>" target="_blank" rel="noopener" aria-label="<?= e($s['label'] ?? '') ?>"><?= social_icon((string)($s['label'] ?? '')) ?></a><?php endforeach; ?></span>
</footer>
<?php foreach ($socials as $s) { if (stripos((string)($s['label'] ?? '') . ($s['url'] ?? ''), 'instagram') !== false) { echo '<p class="foot__note">* Instagram принадлежит компании Meta, признанной экстремистской организацией и запрещённой в РФ.</p>'; break; } } ?>

<a class="sticky-cta" href="#contact" data-goal="cta_float"><?= e($cta) ?></a>

<div class="panel" role="dialog" aria-modal="true" aria-label="Подробнее" data-lenis-prevent hidden>
  <div class="panel__card">
    <button class="panel__close" type="button" aria-label="Закрыть"><i></i><i></i></button>
    <div class="panel__body"></div>
  </div>
</div>

<div class="cinema" role="dialog" aria-modal="true" aria-label="Просмотр видео" data-lenis-prevent hidden>
  <div class="cinema__inner">
    <div class="cinema__head"><p class="cinema__title"></p><button class="cinema__close" type="button">Закрыть</button></div>
    <div class="cinema__player"></div>
    <div class="cinema__case"></div>
    <a class="btn cinema__cta" href="#contact" data-goal="cta_case"<?= $tg ? ' target="_blank" rel="noopener"' : '' ?>><?= $tg ? icon('tg') . 'Хочу похожий ролик' : e($cta) ?></a>
  </div>
</div>

<script src="assets/js/main.js<?= $v ?>" type="module"></script>
<?php if (!empty($site['metrika_id'])): $mid = (int)$site['metrika_id']; ?>
<script>(function(m,e,t,r,i,k,a){m[i]=m[i]||function(){(m[i].a=m[i].a||[]).push(arguments)};m[i].l=1*new Date();k=e.createElement(t),a=e.getElementsByTagName(t)[0],k.async=1,k.src=r,a.parentNode.insertBefore(k,a)})(window,document,"script","https://mc.yandex.ru/metrika/tag.js","ym");ym(<?= $mid ?>,"init",{clickmap:true,trackLinks:true,accurateTrackBounce:true});window.YM_ID=<?= $mid ?>;</script>
<?php endif; ?>
</body>
</html>
