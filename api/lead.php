<?php
// Копия заявки для админки. Саму заявку клиент отправляет Никите в личку (Telegram, WhatsApp или почта).
declare(strict_types=1);
require __DIR__ . '/../lib/content.php';
require __DIR__ . '/../lib/config.php'; // rate_limited()

$wantsJson = stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;
function reply(bool $ok, string $error = ''): void
{
    global $wantsJson;
    if ($wantsJson) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($ok ? 200 : 400);
        echo json_encode(['ok' => $ok, 'error' => $error], JSON_UNESCAPED_UNICODE);
    } else {
        header('Location: ../' . ($ok ? '?sent=1#contact' : '?sent=0#contact'), true, 303);
    }
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    reply(false, 'Неверный запрос');
}
$f = fn($k, $max) => mb_substr(trim(strip_tags((string)($_POST[$k] ?? ''))), 0, $max);

// Антиспам: скрытое поле должно быть пустым, форма заполнялась дольше 3 секунд, не чаще 5 заявок за 10 минут
if ($f('website', 100) !== '') {
    reply(true); // боту делаем вид, что всё ок
}
$t = (int)($_POST['t'] ?? 0);
if ($t > 0 && time() - $t < 3) {
    reply(false, 'Слишком быстро — попробуйте ещё раз');
}
if (rate_limited('lead', 5, 600)) {
    reply(false, 'Слишком много заявок подряд');
}

$lead = [
    'id' => bin2hex(random_bytes(5)),
    'status' => 'new',
    'date' => date('Y-m-d H:i'),
    'name' => $f('name', 80),
    'contact' => $f('contact', 120),
    'type' => $f('type', 60),
    'budget' => $f('budget', 60),
    'message' => $f('message', 2000),
    'via' => in_array($f('via', 20), ['telegram', 'whatsapp', 'email'], true) ? $f('via', 20) : 'telegram',
];
if (mb_strlen($lead['name']) < 2) {
    reply(false, 'Укажите имя');
}
if (empty($_POST['consent'])) {
    reply(false, 'Нужно согласие на обработку данных');
}

// Сохраняем копию, чтобы заявка не потерялась
$logFile = ROOT . '/data/leads.json';
$fp = fopen($logFile, 'c+');
if ($fp && flock($fp, LOCK_EX)) {
    $all = json_decode(stream_get_contents($fp) ?: '[]', true) ?: [];
    array_unshift($all, $lead);
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode(array_slice($all, 0, 500), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    flock($fp, LOCK_UN);
    fclose($fp);
}

reply(true);
