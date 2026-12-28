# Animated PNG (APNG) support — working plan

Working document for #378. This is the plan under revision as the feature is
implemented; update it when decisions change. User-facing documentation will
live in `docs/v2.0/` (see "Documentation" below) — this file is internal.

_Last revised: 2026-12-28_

## Goal

Preserve animation when converting animated PNG (APNG) sources to animated
WebP, where the available converter supports it — and fail clearly (so the
`Stack` can fall back) where it cannot. Modelled on the GIF support from #73,
with one deliberate difference: the rollout default (see below).

## Current behaviour (verified)

APNG files are `image/png`, so they pass input validation. Every converter
currently treats them as static images and reports success, silently dropping
all but the first frame. Probe (Docker, PHP 8.4, 2-frame APNG, red/blue):

- **ffmpeg preserved** animation (`ANIM` chunk present) — the only one.
- gd, cwebp, imagick, imagemagick, graphicsmagick, vips (as currently wired):
  static WebP, reported success.
- Imagick reads the APNG as 1 image (`getNumberImages() === 1`); its
  multi-frame path is GIF-gated (`Imagick.php`, `isMultiFrameGifSource()`).
- gmagick not present in the test image; assumed static-only (to confirm).

## The `preserve-animation` option

A new general boolean option that expresses *intent*:

- **`preserve-animation: true`** — "preserve the animation; fail if no
  converter in play can" (subject to `allow-animation-loss`, below).
- **`preserve-animation: false`** — "I explicitly want a static first frame.
  Do not try to preserve; do not fail; log a note."

This is distinct from the existing `allow-animation-loss` (default `false`),
which means "try to preserve first, and only accept the static result when
preservation turns out to be impossible". `allow-animation-loss` is a fallback
permission; `preserve-animation: false` is a deliberate request for static
output. Both apply to animated GIF and APNG sources.

### Defaults — no silent behaviour change for PNG

The defaults differ per source type, on purpose:

| Source | Effective default when `preserve-animation` is not set |
| --- | --- |
| Animated GIF | `true` (current behaviour since #73, unchanged) |
| Animated PNG | `false` (**current behaviour preserved**: static first frame, no failure) |

Rationale: APNG conversion *works* today (statically), so users may rely on it.
GIF support in #73 was not a breaking change because animated GIFs previously
threw as unsupported; APNG has no such cover. Flipping the PNG default
immediately would break gd-only installs (see probe: only ffmpeg preserved).

**Announced future change:** the PNG default will flip to `true` in an upcoming
release (target release to be recorded here and in the changelog when decided).
Until then:

- When an animated PNG is converted without `preserve-animation` being
  explicitly set, log a note to that effect: animation is being dropped to a
  static first frame under the current default, set `preserve-animation` to
  `true` to preserve it, and the default will change in an upcoming release.
- The changelog entry for the release that introduces APNG handling must
  announce the planned default flip, giving users a release cycle to set the
  option explicitly on either side.

Implementation note: the option needs to distinguish "not set" from an explicit
value, since the effective default depends on the source type. Declare the
option with no/default-`null` value and resolve the effective value in
`AbstractConverter` (GIF → `true`, PNG → current-release default `false`),
checking whether the user actually provided the option. Verify how
`setProvidedOptions()` records provided keys before settling this.
Note that webp-convert already lets users override general options per source
type via the `png`/`gif` sub-arrays (see `OptionsTrait::setProvidedOptions()`),
so `['png' => ['preserve-animation' => true]]` is a natural way for users to
opt a single source type in/out; the resolution above runs after that merging.

Effective-preservation decision, in one place (helper on `AbstractConverter`):

1. Animated source? No → normal static conversion.
2. `preserve-animation` explicitly `false` → static, note logged.
3. `preserve-animation` explicitly `true`, or unset with GIF → preserve or fail
   (identical-frames exemption applies, see GIF docs).
4. Unset with PNG (until the announced flip) → static first frame, note logged
   announcing the future default change. Once flipped: same as GIF.
5. `allow-animation-loss: true` only softens case 3 (preserve first via the
   Stack's two passes, static only if no converter preserved).

## Implementation steps

1. **`src/Helpers/PngInfo.php`** (new, mirrors `GifInfo`):
   - `isAnimated()`: `acTL` chunk with `num_frames > 1` before first `IDAT`.
   - `getLoopCount()`: from `acTL` (0 = infinite), `null` if not APNG.
   - `allFramesIdentical()`: conservative per-frame hash over compositing-
     relevant `fcTL` fields (`dispose_op`, `blend_op`, geometry) plus the
     compressed frame data (`IDAT` if part of the animation, `fdAT` payloads),
     ignoring delays/sequence numbers. Differing dispose/blend → not identical.
   - Malformed input throws `InvalidInputException`, callers catch and treat
     as not animated (same pattern as `GifInfo`/`isAnimatedGifSource()`).
2. **Verify uncertain converters** before gating them — **done** (2026-12-28,
   Docker: libvips 8.16.1 / php-vips 1.0.13, ImageMagick 7.1.1-43 / imagick
   3.8.1, GraphicsMagick, ffmpeg 7.1.6):
   - **vips: static-only for APNG.** `pngload` has no `n` property at all
     (`pngload: no property named 'n'`; `gifload` accepts `n`), and exposes no
     `n-pages`/`page-height`/`loop`/`delay` metadata. Loading with `n=-1`
     works for the GIF control and produces animated WebP; for APNG there is
     no multi-page load to attempt. Gate APNG like the static-only group.
   - **imagick/imagemagick: static-only for APNG, confirmed.** `identify`
     reports a single PNG image; Imagick `getNumberImages() === 1`;
     coalesce/writeImages produce static WebP (GIF control produces animated).
   - **graphicsmagick: static-only, confirmed** (`gm identify` → 1 image).
   - **ffmpeg: preserves.** Its `apng` demuxer reads the file natively and
     the existing converter path already emitted an animated WebP in the
     probe; loop count will be passed explicitly from `PngInfo` (step 6).
   - Exploding APNG frames via a helper tool (e.g. ffmpeg) inside the
     vips/imagick converters was considered and rejected: converters stay
     single-strategy; the Stack's fallback is the mechanism.
   - **ewww: does not handle APNG (verified with a real key, 2026-12-28).**
     GIF converts animated and static PNG converts, but an APNG upload
     returns HTTP 200 with an empty `text/html` body — confirmed both with
     the hand-crafted fixture and an ffmpeg-generated APNG. The converter
     currently surfaces this as a misleading "key is invalid" failure. Gate
     APNG explicitly in `checkConvertability()` with a clear message instead
     of uploading (when preservation is required; when a static result is
     accepted the upload still fails server-side today, so gating outright
     is the honest behaviour — revisit if EWWW adds APNG support).
   - **wpc: untestable with the available key** (access denied even for a
     static PNG; the key must be bound/crypted elsewhere). GIF is already
     rejected locally in the converter; do the same for APNG until the cloud
     service (built on webp-convert) supports it.
3. **`AbstractConverter`**: add `isAnimatedPngSource()` /
   `allPngFramesIdentical()` alongside the GIF helpers (or generalise to an
   animated-source dispatch), plus the effective-`preserve-animation`
   resolution and a shared "animation loss accepted" helper to replace the
   per-converter if/elseif chains.
4. **`OptionsTrait`**: declare `preserve-animation` (see defaults above) with
   UI metadata.
5. **`Stack`**: extend the two-pass logic (`Stack.php`, animated-GIF handling)
   to animated sources where preservation is effectively required; skip the
   two-pass when `preserve-animation` is effectively `false`.
6. **Converters**:
   - Static-only gates (gd pattern): `Gd`, `Gmagick`, `GraphicsMagick`, and
     `Cwebp` (cwebp cannot read APNG; `gif2webp` is GIF-only).
   - `FFMpeg`: extend `libwebp_anim` + loop handling to APNG, loop count from
     `PngInfo`; extend the `ANIM` post-check.
   - `Vips`, `Imagick`, `ImageMagick`: static-only gates for APNG (per step 2
     findings); the `ANIM` post-check still applies where a preserving path
     exists for GIF, so a static result is never accepted silently when
     preservation is required.
   - `Ewww`, `Wpc`: `ANIM` post-check / explicit rejection as for GIF.
   - Check the `EncodingAutoTrait` (lossy/lossless double conversion)
     interacts with the new gates for APNG.
7. **Tests** (red first):
   - Fixtures: `animated-two-colors.png`, `animated-identical.png`, plus a
     malformed APNG; static `test.png` as control.
   - `tests/Helpers/PngInfoTest.php` mirroring `GifInfoTest`.
   - Per-converter APNG tests mirroring the animated-GIF ones: preserves
     (where supported), fails by default with a message naming
     `preserve-animation`/`allow-animation-loss`, succeeds with
     `allow-animation-loss: true`, succeeds statically (with note) with
     `preserve-animation: false`, identical-frames accepted without options.
   - Stack tests (fake converters): two-pass behaviour, and no two-pass when
     `preserve-animation: false`; PNG default (unset) stays static + note.
   - Static PNG regression tests must be unaffected.
8. **Mirror** to `image-convert` (shared code: `PngInfo`, helpers, `Stack`,
   converter gates) as a separate change, respecting its format matrix.

## Documentation

- `docs/v2.0/converting/options.md`: `preserve-animation` entry (including the
  per-source-type defaults and the announced PNG flip); update
  `allow-animation-loss` ("Only relevant for GIF sources" → GIF/APNG).
- `docs/v2.0/apng-support.md` (new, modelled on `gif-support.md`) and a README
  APNG column in the converter matrix.
- `CHANGELOG.md` under `## Upcoming`: APNG handling, the option, and explicit
  advance notice that the PNG default flips to `true` in an upcoming release.

## Verification

- Focused test files per converter + `PngInfoTest` + Stack tests (Gd via
  Docker: `docker compose run --rm --build test php vendor/bin/phpunit <file>`).
- `composer phpcs-all`; `composer ci` before finishing.
- Normalise line endings per AGENTS.md before staging; stage only relevant
  files (`git commit` pathspec if asked; default is stage only).

## Open decisions

- Target release for flipping the PNG `preserve-animation` default to `true`,
  and exact wording/location of the announcement log note.
- Whether `preserve-animation: false` should also suppress the identical-
  frames note (it subsumes it; likely yes).
