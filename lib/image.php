<?php
// Загрузка картинок и видео-петель. Картинки ужимаются в WebP (GD), имя файла случайное.
declare(strict_types=1);

const UPLOAD_DIR = ROOT . '/uploads';

/** Размеры под тип: [большая, малая] ширины */
function image_sizes(string $kind): array
{
    switch ($kind) {
        case 'hero': return [2400, 1200];
        case 'logo': return [480, 0];
        default: return [1600, 800];
    }
}

function slugify(string $s): string
{
    $map = ['а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'e','ж'=>'zh','з'=>'z','и'=>'i','й'=>'y','к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u','ф'=>'f','х'=>'h','ц'=>'c','ч'=>'ch','ш'=>'sh','щ'=>'sch','ы'=>'y','э'=>'e','ю'=>'yu','я'=>'ya','ь'=>'','ъ'=>''];
    $s = strtr(mb_strtolower($s), $map);
    $s = trim(preg_replace('/[^a-z0-9]+/', '-', $s) ?? '', '-');
    return substr($s ?: 'file', 0, 40);
}

/**
 * @return array{ok:bool, path?:string, error?:string}
 * path — для обложек «uploads/name-1600.webp» (рядом лежит -800), для hero — большой файл, для logo — один файл.
 */
function upload_image(array $file, string $kind, string $name = ''): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Файл не загрузился (возможно, слишком большой)'];
    }
    if ($file['size'] > 25 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Картинка больше 25 МБ'];
    }
    $info = @getimagesize($file['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'jpeg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($types[$info[2]])) {
        return ['ok' => false, 'error' => 'Нужен JPG, PNG или WebP'];
    }
    if ($info[0] * $info[1] > 60_000_000) {
        return ['ok' => false, 'error' => 'Слишком большое разрешение'];
    }
    @ini_set('memory_limit', '512M');
    $fn = 'imagecreatefrom' . $types[$info[2]];
    $src = @$fn($file['tmp_name']);
    if (!$src) {
        return ['ok' => false, 'error' => 'Не удалось прочитать картинку'];
    }
    imagealphablending($src, false);
    imagesavealpha($src, true);
    // Поворот по EXIF (фото с телефона)
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $o = (int)(@exif_read_data($file['tmp_name'])['Orientation'] ?? 1);
        $deg = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($deg) {
            $src = imagerotate($src, $deg, 0);
        }
    }
    [$big, $small] = image_sizes($kind);
    $base = slugify($name ?: pathinfo($file['name'] ?? 'img', PATHINFO_FILENAME)) . '-' . bin2hex(random_bytes(3));
    $webp = function_exists('imagewebp');
    $ext = $webp ? 'webp' : 'jpg';
    if (!is_dir(UPLOAD_DIR)) {
        @mkdir(UPLOAD_DIR, 0755, true);
    }

    $save = function ($img, int $w, string $suffix) use ($base, $ext, $webp, $kind): string {
        $sw = imagesx($img);
        $sh = imagesy($img);
        if ($sw > $w) {
            $h = (int)round($sh * $w / $sw);
            $dst = imagecreatetruecolor($w, $h);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagecopyresampled($dst, $img, 0, 0, 0, 0, $w, $h, $sw, $sh);
        } else {
            $dst = $img;
        }
        $rel = 'uploads/' . $base . $suffix . '.' . $ext;
        $q = $kind === 'logo' ? 90 : 80;
        $webp ? imagewebp($dst, ROOT . '/' . $rel, $q) : imagejpeg($dst, ROOT . '/' . $rel, $q);
        return $rel;
    };

    if ($kind === 'logo') {
        $path = $save($src, $big, '');
    } elseif ($kind === 'hero') {
        $path = $save($src, $big, '');
        $save($src, $small, '-sm'); // лёгкая версия для телефонов
    } else {
        $path = $save($src, $big, '-1600');
        $save($src, $small, '-800');
    }
    return ['ok' => true, 'path' => $path];
}

/** Видео-петля для превью: только mp4/webm до 20 МБ. Возвращает базу пути без расширения. */
function upload_loop(array $file, string $name = ''): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Файл не загрузился (возможно, слишком большой)'];
    }
    if ($file['size'] > 20 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Превью-видео должно быть до 20 МБ (лучше 1–3 МБ, 5–8 секунд)'];
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $ext = ['video/mp4' => 'mp4', 'video/webm' => 'webm'][$mime] ?? null;
    if (!$ext) {
        return ['ok' => false, 'error' => 'Нужен файл MP4 или WebM'];
    }
    $base = 'uploads/' . slugify($name ?: 'loop') . '-' . bin2hex(random_bytes(3));
    if (!move_uploaded_file($file['tmp_name'], ROOT . '/' . $base . '.' . $ext)) {
        return ['ok' => false, 'error' => 'Не удалось сохранить файл'];
    }
    return ['ok' => true, 'path' => $base];
}
