#!/usr/bin/env bash
# Медиа-утилиты сайта (нужны ffmpeg и cwebp: brew install ffmpeg webp)
#
#   tools/media.sh loop  <видео> <имя> [старт_сек]   превью-петля 6 с: uploads/<имя>.mp4 + .webm + постер .webp
#   tools/media.sh image <картинка> <имя>             обложка: uploads/<имя>-1600.webp и -800.webp
#   tools/media.sh placeholders                       демо-медиа для черновика
set -euo pipefail
cd "$(dirname "$0")/.."
OUT=uploads
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
mkdir -p "$OUT" assets/img

webp() { # $1 input-image  $2 output.webp  $3 width  $4 quality
  ffmpeg -y -loglevel error -i "$1" -vf "scale='min($3,iw)':-2:flags=lanczos" "$TMP/w.png"
  cwebp -quiet -q "${4:-78}" "$TMP/w.png" -o "$2"
}

loop() { # $1 input  $2 name  $3 start
  local ss=${3:-0}
  ffmpeg -y -loglevel error -ss "$ss" -t 6 -i "$1" -an \
    -vf "scale=-2:720:flags=lanczos,fps=24,format=yuv420p" \
    -c:v libx264 -preset slow -crf 28 -movflags +faststart "$OUT/$2.mp4"
  ffmpeg -y -loglevel error -i "$OUT/$2.mp4" -an -c:v libvpx-vp9 -b:v 0 -crf 40 -row-mt 1 "$OUT/$2.webm"
  ffmpeg -y -loglevel error -ss 1 -i "$OUT/$2.mp4" -frames:v 1 "$TMP/p.png"
  webp "$TMP/p.png" "$OUT/$2-1600.webp" 1600 78
  webp "$TMP/p.png" "$OUT/$2-800.webp" 800 74
  ls -lh "$OUT/$2".* "$OUT/$2"-*.webp
}

image() { # $1 input  $2 name
  webp "$1" "$OUT/$2-1600.webp" 1600 80
  webp "$1" "$OUT/$2-800.webp" 800 76
  ls -lh "$OUT/$2"-*.webp
}

# Тёмный «киношный» кадр-заглушка: медленно движущийся градиент + зерно + виньетка
ph_video() { # $1 name  $2 c0  $3 c1
  ffmpeg -y -loglevel error -f lavfi -i "gradients=s=1280x720:c0=$2:c1=$3:c2=0x000000:n=3:speed=0.02:r=24" -t 6 \
    -vf "noise=alls=12:allf=t,vignette=PI/4,format=yuv420p" \
    -c:v libx264 -preset slow -crf 30 -an -movflags +faststart "$OUT/$1.mp4"
  ffmpeg -y -loglevel error -i "$OUT/$1.mp4" -c:v libvpx-vp9 -b:v 0 -crf 42 -row-mt 1 -an "$OUT/$1.webm"
  ffmpeg -y -loglevel error -ss 2 -i "$OUT/$1.mp4" -frames:v 1 "$TMP/p.png"
  webp "$TMP/p.png" "$OUT/$1-1600.webp" 1600 75
  webp "$TMP/p.png" "$OUT/$1-800.webp" 800 72
}

ph_photo() { # $1 name  $2 WxH
  ffmpeg -y -loglevel error -f lavfi -i "gradients=s=$2:c0=0x3a342e:c1=0x0b0a09:type=radial:n=2:x0=0:y0=0" -frames:v 1 \
    -vf "noise=alls=10,vignette=PI/3.2" "$TMP/ph.png"
  cwebp -quiet -q 78 "$TMP/ph.png" -o "$OUT/$1.webp"
}

placeholders() {
  ph_photo hero-wide 2400x1500
  ph_photo hero-tall 1200x2000
  ph_video reel   0x4a4038 0x15120f
  ph_video work-1 0x5a4636 0x0c0b0a
  ph_video work-2 0x34404a 0x0b0c0d
  ph_video work-3 0x4d3838 0x0d0b0b
  ph_video work-4 0x40443a 0x0c0c0a
  ph_video work-5 0x3a384a 0x0b0b0d
  ph_video work-6 0x504838 0x0d0c0a
  ph_photo side-1 1200x900
  ph_photo side-2 1200x900
  ph_photo side-3 1200x900
  # Бумажное зерно для текстуры внутри букв (тайл)
  ffmpeg -y -loglevel error -f lavfi -i "color=c=0xE6DED0:s=256x256,format=rgb24" -frames:v 1 \
    -vf "noise=alls=40:allf=u,boxblur=1:1" "$TMP/paper.png"
  cwebp -quiet -q 72 "$TMP/paper.png" -o assets/img/paper.webp
  # Киноплёночное зерно для оверлея
  ffmpeg -y -loglevel error -f lavfi -i "color=c=gray:s=256x256,format=gray" -frames:v 1 \
    -vf "noise=alls=90:allf=u" "$TMP/grain.png"
  cwebp -quiet -q 60 "$TMP/grain.png" -o assets/img/grain.webp
  du -sh "$OUT" assets/img
}

case "${1:-}" in
  loop) loop "$2" "$3" "${4:-0}" ;;
  image) image "$2" "$3" ;;
  placeholders) placeholders ;;
  *) sed -n '2,7p' "$0" ;;
esac
