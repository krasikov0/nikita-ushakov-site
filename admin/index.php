<?php
// Мини-админка: вход по паролю, редактирование контента, загрузка файлов, заявки, настройки.
declare(strict_types=1);
require __DIR__ . '/../lib/content.php';
require __DIR__ . '/../lib/config.php';
require __DIR__ . '/../lib/video.php';
require __DIR__ . '/../lib/image.php';

$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_name('nk_admin');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict', 'secure' => $secure]);
session_start();
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['csrf'];
$cfg = config();
$authed = !empty($_SESSION['ok']) && ($_SESSION['ua'] ?? '') === ($_SERVER['HTTP_USER_AGENT'] ?? '');
$action = $_POST['action'] ?? $_GET['action'] ?? '';
$msg = '';

function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function check_csrf(): void
{
    $t = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '';
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)$t)) {
        json_out(['ok' => false, 'error' => 'Сессия устарела — обновите страницу'], 403);
    }
}

// ---------- Первый запуск: задать пароль ----------
if (!$cfg['admin_password_hash'] && $action === 'setup' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        $msg = 'Обновите страницу и попробуйте снова';
    } elseif (mb_strlen((string)($_POST['password'] ?? '')) < 8) {
        $msg = 'Пароль — минимум 8 символов';
    } elseif (($_POST['password'] ?? '') !== ($_POST['password2'] ?? '')) {
        $msg = 'Пароли не совпадают';
    } else {
        $cfg['admin_password_hash'] = password_hash((string)$_POST['password'], PASSWORD_DEFAULT);
        if (config_save($cfg)) {
            session_regenerate_id(true);
            $_SESSION['ok'] = true;
            $_SESSION['ua'] = $_SERVER['HTTP_USER_AGENT'] ?? '';
            header('Location: ./');
            exit;
        }
        $msg = 'Не удалось сохранить config.php — проверьте права на запись';
    }
}

// ---------- Вход / выход ----------
if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (rate_limited('login', 8, 900)) {
        $msg = 'Слишком много попыток. Подождите 15 минут.';
    } elseif (hash_equals($csrf, (string)($_POST['csrf'] ?? '')) && $cfg['admin_password_hash'] && password_verify((string)($_POST['password'] ?? ''), $cfg['admin_password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['ok'] = true;
        $_SESSION['ua'] = $_SERVER['HTTP_USER_AGENT'] ?? '';
        header('Location: ./');
        exit;
    } else {
        $msg = 'Неверный пароль';
    }
}
if ($action === 'logout') {
    $_SESSION = [];
    session_destroy();
    header('Location: ./');
    exit;
}

// ---------- Заявки и версии ----------
const LEADS_FILE = ROOT . '/data/leads.json';
/** Заявки; старым без id и статуса — присваиваем */
function leads_load(): array
{
    $all = json_decode((string)@file_get_contents(LEADS_FILE), true) ?: [];
    $changed = false;
    foreach ($all as $i => &$l) {
        if (empty($l['id'])) { $l['id'] = substr(md5(($l['date'] ?? '') . ($l['name'] ?? '') . $i), 0, 10); $changed = true; }
        if (empty($l['status'])) { $l['status'] = 'new'; $changed = true; }
    }
    unset($l);
    if ($changed) leads_update(fn() => $all);
    return $all;
}
function leads_update(callable $fn): bool
{
    $fp = @fopen(LEADS_FILE, 'c+');
    if (!$fp || !flock($fp, LOCK_EX)) return false;
    $all = json_decode(stream_get_contents($fp) ?: '[]', true) ?: [];
    $all = $fn($all);
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode(array_values($all), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    flock($fp, LOCK_UN);
    fclose($fp);
    return true;
}
function backups_list(): array
{
    $files = glob(BACKUP_DIR . '/content-*.json') ?: [];
    rsort($files);
    $out = [];
    foreach ($files as $f) {
        $d = json_decode((string)file_get_contents($f), true) ?: [];
        $ts = filemtime($f);
        $out[] = [
            'file' => basename($f),
            'date' => date('d.m.Y, H:i', $ts),
            'works' => count($d['works'] ?? []),
            'clients' => count($d['logos'] ?? []),
            'first' => $d['works'][0]['title'] ?? '',
        ];
    }
    return $out;
}
function backup_path(string $name): ?string
{
    if (!preg_match('/^content-[\w-]+\.json$/', $name)) return null;
    $f = BACKUP_DIR . '/' . $name;
    return is_file($f) ? $f : null;
}

// ---------- API для авторизованных ----------
if ($authed && $action) {
    switch ($action) {
        case 'save':
            check_csrf();
            $data = json_decode((string)($_POST['content'] ?? ''), true);
            if (!is_array($data) || !isset($data['site'], $data['works'])) {
                json_out(['ok' => false, 'error' => 'Повреждённые данные — не сохранено'], 400);
            }
            json_out(content_save($data) ? ['ok' => true] : ['ok' => false, 'error' => 'Не удалось записать data/content.json'], 200);
        case 'upload':
            check_csrf();
            $kind = (string)($_POST['kind'] ?? 'cover');
            $name = (string)($_POST['name'] ?? '');
            $res = $kind === 'loop' ? upload_loop($_FILES['file'] ?? [], $name) : upload_image($_FILES['file'] ?? [], $kind, $name);
            json_out($res, $res['ok'] ? 200 : 400);
        case 'video':
            $e = video_embed((string)($_GET['url'] ?? ''));
            json_out($e ? ['ok' => true, 'label' => video_provider_label($e['provider'])] : ['ok' => false]);
        case 'settings':
            check_csrf();
            if (!empty($_POST['new_password'])) {
                if (mb_strlen((string)$_POST['new_password']) < 8) {
                    json_out(['ok' => false, 'error' => 'Пароль — минимум 8 символов'], 400);
                }
                $cfg['admin_password_hash'] = password_hash((string)$_POST['new_password'], PASSWORD_DEFAULT);
            }
            json_out(config_save($cfg) ? ['ok' => true] : ['ok' => false, 'error' => 'Не удалось записать config.php'], 200);
        case 'history':
            json_out(['ok' => true, 'items' => backups_list()]);
        case 'restore':
            check_csrf();
            $file = backup_path((string)($_POST['file'] ?? ''));
            $data = $file ? json_decode((string)file_get_contents($file), true) : null;
            if (!is_array($data) || !isset($data['site'])) {
                json_out(['ok' => false, 'error' => 'Версия не найдена или повреждена'], 400);
            }
            json_out(content_save($data) ? ['ok' => true, 'content' => $data] : ['ok' => false, 'error' => 'Не удалось записать'], 200);
        case 'preview':
            check_csrf();
            $data = json_decode((string)($_POST['content'] ?? ''), true);
            if (!is_array($data) || !isset($data['site'])) {
                json_out(['ok' => false, 'error' => 'Повреждённые данные'], 400);
            }
            $_SESSION['preview'] = $data;
            json_out(['ok' => true]);
        case 'lead_status':
            check_csrf();
            $id = (string)($_POST['id'] ?? '');
            $status = in_array($_POST['status'] ?? '', ['new', 'work', 'done'], true) ? $_POST['status'] : 'new';
            $ok = leads_update(function (array $all) use ($id, $status) {
                foreach ($all as &$l) { if (($l['id'] ?? '') === $id) $l['status'] = $status; }
                return $all;
            });
            json_out(['ok' => $ok]);
        case 'leads_csv':
            $all = leads_load();
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="zayavki-' . date('Y-m-d') . '.csv"');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // чтобы Excel понял кириллицу
            $labels = ['new' => 'новая', 'work' => 'в работе', 'done' => 'закрыта'];
            fputcsv($out, ['Дата', 'Имя', 'Контакт', 'Что снимаем', 'Бюджет', 'Сообщение', 'Откуда', 'Статус'], ';', '"', '');
            foreach ($all as $l) {
                fputcsv($out, [$l['date'] ?? '', $l['name'] ?? '', $l['contact'] ?? '', $l['type'] ?? '', $l['budget'] ?? '', $l['message'] ?? '', ['telegram' => 'Telegram', 'whatsapp' => 'WhatsApp', 'email' => 'Почта'][$l['via'] ?? ''] ?? 'Форма', $labels[$l['status'] ?? 'new'] ?? 'новая'], ';', '"', '');
            }
            exit;
    }
}

$leads = $authed ? leads_load() : [];
$v = '?v=' . @filemtime(__DIR__ . '/admin.js') . @filemtime(__DIR__ . '/admin.css');
?><!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Админка сайта</title>
<link rel="icon" href="../assets/img/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="admin.css<?= $v ?>">
</head>
<body>
<?php if (!$authed): ?>
  <main class="login">
    <svg viewBox="0 0 44 30" aria-hidden="true"><path d="M3 27V3l15 24V3M26 3v15a8 8 0 0 0 16 0V3" fill="none" stroke="currentColor" stroke-width="1.2"/></svg>
    <?php if (!$cfg['admin_password_hash']): ?>
      <h1>Первый вход</h1>
      <p class="muted">Придумайте пароль для админки. Его нужно будет вводить при каждом входе.</p>
      <form method="post">
        <input type="hidden" name="action" value="setup"><input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <label>Пароль <input type="password" name="password" minlength="8" required autocomplete="new-password"></label>
        <label>Ещё раз <input type="password" name="password2" minlength="8" required autocomplete="new-password"></label>
        <button class="btn">Сохранить и войти</button>
      </form>
    <?php else: ?>
      <h1>Вход</h1>
      <form method="post">
        <input type="hidden" name="action" value="login"><input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <label>Пароль <input type="password" name="password" required autocomplete="current-password" autofocus></label>
        <button class="btn">Войти</button>
      </form>
    <?php endif; ?>
    <?php if ($msg): ?><p class="err"><?= e($msg) ?></p><?php endif; ?>
    <a class="muted" href="../">← На сайт</a>
  </main>
<?php else: ?>
  <header class="bar">
    <a class="brand" href="../" target="_blank" title="Открыть сайт"><svg viewBox="0 0 44 30" aria-hidden="true"><path d="M3 27V3l15 24V3M26 3v15a8 8 0 0 0 16 0V3" fill="none" stroke="currentColor" stroke-width="1.4"/></svg><span>Админка</span></a>
    <nav class="tabs" role="tablist"></nav>
    <div class="bar__actions">
      <span class="save-state" aria-live="polite"></span>
      <button class="ghost" id="preview" type="button" title="Открыть сайт с несохранёнными правками">Предпросмотр</button>
      <button class="btn" id="save" type="button" disabled>Сохранить</button>
      <a class="ghost" href="../" target="_blank">Сайт ↗</a>
      <a class="ghost" href="?action=logout">Выйти</a>
    </div>
  </header>
  <main id="app"></main>
  <div class="dock">
    <span class="dock__state" aria-live="polite"></span>
    <button class="ghost" type="button" data-proxy="preview">Предпросмотр</button>
    <button class="btn" type="button" data-proxy="save">Сохранить</button>
  </div>
  <script>
    window.ADMIN = <?= json_encode([
        'csrf' => $csrf,
        'content' => content_load(),
        'leads' => array_slice($leads, 0, 200),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  </script>
  <script src="admin.js<?= $v ?>"></script>
<?php endif; ?>
</body>
</html>
