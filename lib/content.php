<?php
// Чтение/запись контента сайта. Совместимо с PHP 8.0+.
declare(strict_types=1);

const ROOT = __DIR__ . '/..';
const CONTENT_FILE = ROOT . '/data/content.json';
const BACKUP_DIR = ROOT . '/data/backups';
const BACKUP_KEEP = 20;

date_default_timezone_set('Europe/Moscow');

function content_load(): array
{
    $raw = @file_get_contents(CONTENT_FILE);
    $data = $raw ? json_decode($raw, true) : null;
    return is_array($data) ? $data : [];
}

function content_save(array $data): bool
{
    if (!is_dir(BACKUP_DIR)) {
        @mkdir(BACKUP_DIR, 0755, true);
    }
    if (is_file(CONTENT_FILE)) {
        @copy(CONTENT_FILE, BACKUP_DIR . '/content-' . date('Ymd-His') . '-' . substr(bin2hex(random_bytes(2)), 0, 4) . '.json');
        $old = glob(BACKUP_DIR . '/content-*.json') ?: [];
        sort($old);
        while (count($old) > BACKUP_KEEP) {
            @unlink(array_shift($old));
        }
    }
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if ($json === false) {
        return false;
    }
    $tmp = CONTENT_FILE . '.tmp';
    if (file_put_contents($tmp, $json, LOCK_EX) === false) {
        return false;
    }
    return rename($tmp, CONTENT_FILE);
}

/** Безопасный вывод в HTML */
function e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Достаёт вложенное значение: get($c, 'site.name', '') */
function get(array $a, string $path, $default = null)
{
    foreach (explode('.', $path) as $k) {
        if (!is_array($a) || !array_key_exists($k, $a)) {
            return $default;
        }
        $a = $a[$k];
    }
    return $a ?? $default;
}

/** Только видимые и заполненные элементы списка */
function visible(array $items): array
{
    return array_values(array_filter($items, function ($i) {
        return is_array($i) && empty($i['hidden']);
    }));
}

/** Путь к картинке нужной ширины: uploads/x-1600.webp → uploads/x-800.webp */
function img_variant(string $src, int $w): string
{
    $v = preg_replace('/-(1600|800)\.webp$/', '-' . $w . '.webp', $src);
    return ($v && is_file(ROOT . '/' . $v)) ? $v : $src;
}

/** Текст с переносами строк → безопасный HTML с <br> */
function nl(string $s): string
{
    return nl2br(e($s), false);
}
