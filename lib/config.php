<?php
declare(strict_types=1);

function config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $file = __DIR__ . '/../config.php';
        $cfg = is_file($file) ? (array)(include $file) : [];
        $cfg += ['admin_password_hash' => '', 'telegram_bot_token' => '', 'telegram_chat_id' => '', 'lead_email' => ''];
    }
    return $cfg;
}

function config_save(array $cfg): bool
{
    $php = "<?php\n// Настройки сайта. Не публикуйте этот файл.\nreturn " . var_export($cfg, true) . ";\n";
    return file_put_contents(__DIR__ . '/../config.php', $php, LOCK_EX) !== false;
}

/** Простой лимит попыток по IP: не больше $max за $window секунд */
function rate_limited(string $bucket, int $max, int $window): bool
{
    $dir = __DIR__ . '/../data/rate';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'x';
    $file = $dir . '/' . $bucket . '-' . hash('sha256', $ip) . '.json';
    $now = time();
    $hits = is_file($file) ? (json_decode((string)file_get_contents($file), true) ?: []) : [];
    $hits = array_values(array_filter($hits, fn($t) => $t > $now - $window));
    if (count($hits) >= $max) {
        return true;
    }
    $hits[] = $now;
    file_put_contents($file, json_encode($hits), LOCK_EX);
    return false;
}
