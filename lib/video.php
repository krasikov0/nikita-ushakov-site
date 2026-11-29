<?php
// Любая ссылка на видео → провайдер + адрес встраиваемого плеера.
// Поддержка: Kinescope, VK Видео, Rutube, YouTube, Vimeo, прямой .mp4, а также вставленный целиком код <iframe>.
declare(strict_types=1);

function video_embed(string $input): ?array
{
    $url = trim($input);
    if ($url === '') {
        return null;
    }
    // Вставили код <iframe ... src="..."> — берём src
    if (stripos($url, '<iframe') !== false && preg_match('~src=["\']([^"\']+)~i', $url, $m)) {
        $url = html_entity_decode($m[1]);
    }
    if (strpos($url, '//') === 0) {
        $url = 'https:' . $url;
    }
    if (!preg_match('~^https?://~i', $url)) {
        $url = 'https://' . $url;
    }

    // Kinescope: kinescope.io/abc123, kinescope.io/embed/abc123
    if (preg_match('~kinescope\.io/(?:embed/|watch/)?([A-Za-z0-9_-]{6,})~', $url, $m)) {
        return ['provider' => 'kinescope', 'embed' => 'https://kinescope.io/embed/' . $m[1] . '?autoplay=1'];
    }
    // VK: готовый video_ext.php (с hash) — оставляем как есть
    if (preg_match('~(?:vk\.com|vkvideo\.ru|vk\.ru)/video_ext\.php\?[^"\s]+~', $url, $m)) {
        $u = 'https://' . preg_replace('~^.*?((?:vk\.com|vkvideo\.ru|vk\.ru)/video_ext\.php)~', '$1', $m[0]);
        return ['provider' => 'vk', 'embed' => $u . (strpos($u, 'autoplay=') === false ? '&autoplay=1' : '')];
    }
    // VK: vk.com/video-123_456, vkvideo.ru/video-123_456, ...?z=video-123_456
    if (preg_match('~(?:vk\.com|vkvideo\.ru|vk\.ru).*?video(-?\d+)_(\d+)~', $url, $m)) {
        return ['provider' => 'vk', 'embed' => 'https://vkvideo.ru/video_ext.php?oid=' . $m[1] . '&id=' . $m[2] . '&hd=2&autoplay=1'];
    }
    // Rutube: rutube.ru/video/<hash>/ или /play/embed/<hash>
    if (preg_match('~rutube\.ru/(?:video|play/embed)/(?:private/)?([a-f0-9]{20,})~i', $url, $m)) {
        return ['provider' => 'rutube', 'embed' => 'https://rutube.ru/play/embed/' . $m[1] . '?autoplay=1'];
    }
    // YouTube: watch?v=, youtu.be/, shorts/, embed/
    if (preg_match('~(?:youtube\.com/(?:watch\?(?:.*&)?v=|shorts/|embed/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $url, $m)) {
        return ['provider' => 'youtube', 'embed' => 'https://www.youtube-nocookie.com/embed/' . $m[1] . '?autoplay=1&rel=0&modestbranding=1'];
    }
    // Vimeo: vimeo.com/123, vimeo.com/123/hash, player.vimeo.com/video/123
    if (preg_match('~vimeo\.com/(?:video/)?(\d+)(?:/([a-f0-9]+))?~', $url, $m)) {
        $h = !empty($m[2]) ? '&h=' . $m[2] : '';
        return ['provider' => 'vimeo', 'embed' => 'https://player.vimeo.com/video/' . $m[1] . '?autoplay=1&dnt=1' . $h];
    }
    // Прямой файл
    if (preg_match('~\.(mp4|webm|mov)(\?.*)?$~i', $url)) {
        return ['provider' => 'file', 'embed' => $url];
    }
    return null;
}

function video_provider_label(string $provider): string
{
    $map = ['kinescope' => 'Kinescope', 'vk' => 'VK Видео', 'rutube' => 'Rutube', 'youtube' => 'YouTube', 'vimeo' => 'Vimeo', 'file' => 'Файл'];
    return $map[$provider] ?? $provider;
}
