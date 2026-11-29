<?php
// Роутер для локального сервера (php -S): повторяет защиту из .htaccess.
// На обычном хостинге (Apache) не используется.
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/');
if (preg_match('~^/(data|lib|tools|\.git|\.claude)(/|$)|^/(config\.php|config\.sample\.php|router\.php)$|\.(md|txt|sh|json)$~iu', $path) && $path !== '/robots.txt') {
    http_response_code(404);
    exit('Not found');
}
if (preg_match('~^/uploads/.*\.php~i', $path)) {
    http_response_code(404);
    exit('Not found');
}
return false;
