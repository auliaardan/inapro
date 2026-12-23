#!/usr/bin/env bash
# Rebuilds inapro-linkedin.mp4. Needs ffmpeg, Node with Playwright, and Python with numpy and scipy.
# Text, timing and animation: page/index.html. Sounds: sfx.py. The other pages are saved demo screens.
set -e
cd "$(dirname "$0")"
cp ../webapp/public/fonts/jakarta.woff2 page/
python3 -m http.server 8100 -d page >/dev/null 2>&1 & server=$!
trap 'kill $server; rm -rf part?.mp4 parts.txt sfx.wav cues.json shots page/jakarta.woff2' EXIT
sleep 1; mkdir -p shots; node render.js stills 0
for i in 0 1 2 3; do node render.js part $i 4 30 & jobs[$i]=$!; done
python3 sfx.py; wait "${jobs[@]}"
printf "file part%d.mp4\n" 0 1 2 3 > parts.txt
ffmpeg -v error -y -f concat -i parts.txt -i sfx.wav -c:v copy -c:a aac -b:a 192k -movflags +faststart -shortest inapro-linkedin.mp4
