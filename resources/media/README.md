# The public site's own media

Photos, portraits, video posters, video and music from the Claude Design
project (966a8fa4), used by the public pages as the **default** for every slot
the design draws them in. The shop's own upload replaces a slot's photo when
there is one — see `App\Support\SiteImage` and `config/site.php` (`design`).

```
resources/media/design/<group>/<name>.jpg      originals, as the design has them
public/frontend_assets/media/<group>/<name>-<w>.webp   built, committed
public/frontend_assets/media/video/*.mp4       committed as supplied
public/frontend_assets/media/audio/*.mp3       committed (rendered, below)
resources/media/manifest.json                  built: sizes, widths, fingerprints
```

Nothing here runs on the server. `deploy.sh` copies `public/` and that is all.

## Adding or replacing a photo

1. Put the JPEG in `resources/media/design/<group>/` (`photos`, `barbers`,
   `posters`).
2. `php artisan media:build` — WebP at 320/640/960/1280/1600 (never wider
   than the original; same encoder and quality as `App\Support\Picture`) and a
   new manifest with each file's fingerprint.
3. Name it in `config/site.php` → `design` if a slot should use it.
4. `php artisan test --filter=DesignMediaTest` — fails if anything the config
   names is not built, or a built file changed after the build.

A video goes in `public/frontend_assets/media/video/` as-is, with its poster
in `resources/media/design/posters/`; then `media:build`.

## The music

The design has no audio file: its homepage synthesised the music in the
browser. `scripts/render-music.mjs` renders that same synth to a seamless
32-second loop, then LAME encodes it:

```
node scripts/render-music.mjs /tmp/shop-loop.wav
lame --quiet -m m -b 96 --cbr -q 2 --tt "Nexo shop loop" --ta "Nexo Barbershop" \
     --tc "Rendered from the Claude Design project's in-browser synth (Home.dc.html)" \
     --add-id3v2 /tmp/shop-loop.wav public/frontend_assets/media/audio/shop-loop.mp3
php artisan media:build
```

96 kbps mono, about 380 KB. It is played by `frontend_assets/js/music.js`:
it starts on the visitor's first tap anywhere (browsers allow no sooner), and
the speaker turns it off for good on that browser.
