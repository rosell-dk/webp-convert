# GIF support (issue #73) — analysis / implementation starting point

> Status: analysis for future implementation (not implemented yet).  
> Issue: https://github.com/rosell-dk/webp-convert/issues/73

## Decision / context

- The library currently converts **JPEG and PNG to WebP** (`composer.json`, `README.md`, `src/WebPConvert.php`, converter checks).
- Issue #73 asked for GIF support. It was previously left out because animated WebP support was unclear; **animated WebP is now effectively universally supported by modern browsers** (Chrome/Firefox/Edge and Safari 14+ / iOS 14+), so browser support is no longer a blocker.
- Decision: implement GIF support. Not all converters will be able to support GIF, and some may only support *static* GIF. That is acceptable as long as behaviour is explicit and Stack can fall back (same model as other converter-specific limitations).
- **Must-have:** `gif2webp` support for the Cwebp converter path (animated GIF → animated WebP is the core case).

## Current codebase state (what blocks GIF today)

- `src/Helpers/InputValidator.php`
  - `$allowedMimeTypes` is only `image/jpeg`, `image/png`.
  - `checkSource()` validates path + mime, so GIF is rejected before any converter runs.
- `src/Helpers/MimeType.php` delegates to `image-mime-type-guesser` (`lenientGuess`). It can detect GIF already; the blocker is the allowlist.
- `src/Convert/Converters/AbstractConverter.php` logs "WebP Convert ..." and routes conversion; no GIF-specific logic.
- `src/Convert/Converters/*`
  - `Gd.php`: explicit `image/jpeg` / `image/png` branches (`imagecreatefromjpeg/png`, capability checks, PNG alpha logging). No GIF.
  - `Imagick.php`: explicit PNG/JPEG support checks; reads with `new \Imagick($source)` and writes a single blob (`getImageBlob()`), which is not animation-aware.
  - `Gmagick.php`: explicit PNG/JPEG support checks; single-frame style conversion.
  - `Vips.php`: comment says "It seems that png and jpeg are always supported by Vips"; loads via `vips_image_new_from_file()`.
  - `Cwebp.php`: drives the `cwebp` binary only (discovery, version checks, command options). `cwebp` is not the right tool for animated GIF; `gif2webp` is.
  - Binary converters (`ImageMagick`, `GraphicsMagick`, `ImagickBinary`, `GmagickBinary`, `FFMpeg`) build CLI commands assuming still-image input.
  - Cloud converters (`Ewww`, `Wpc`) validate/forward source; capability depends on remote service.
- `src/Serve/ServeFile.php` already allows serving `image/gif` (and uses InputValidator allowlist for serve validation) — this is already GIF-friendly.
- Docs/options text currently describe JPEG/PNG only (README, composer keywords/description, `docs/v2.0/converting/*`).

## Core constraint: do not silently lose animation

Converting an **animated** GIF to a **static single-frame** WebP would be a correctness regression (the image "converts", but animation disappears). This must not happen silently.

The implementation needs to distinguish:

1. **Static GIF** (1 frame): safe to convert with any converter that can decode GIF.
2. **Animated GIF** (>1 frame): only convert when the chosen converter/path preserves animation; otherwise fail that converter with a clear error (so Stack can try the next converter).

This is the main behavioural risk.

## Proposed option: `allow-animation-loss`

Add a general boolean option, analogous to `allow-lossy-fallback`:

- Name: `allow-animation-loss`
- Type: `boolean`
- Default: **`false`** (safe default; do not silently drop animation)
- Meaning: when the source is an animated GIF and the converter cannot preserve animation (or the selected path would produce a single frame), allow conversion to continue and produce a static WebP (first frame) **only if** this is `true`. When `false`, fail the conversion for that converter with a clear message so Stack can try another converter.
- Behaviour when `true`: log a warning (similar tone to the lossy-fallback warning in `Gd.php`).

Why default `false` (unlike `allow-lossy-fallback` default `true`): lossy fallback preserves the image content but changes encoding; animation loss discards content/timing. A permissive default would silently break animated GIFs.

Suggested option wiring:
- Declare in `src/Convert/Converters/BaseTraits/OptionsTrait.php` (general option, near `allow-lossy-fallback` / encoding options), with `ui` component checkbox + advanced.
- Document in `docs/v2.0/converting/options.md` and the introduction.
- Consider per-source option block support: `OptionsTrait` currently merges `jpeg`/`png` keys (`setProvidedOptions()` / `$imageType` handling). Add `gif` support so users can configure GIF-specific behaviour (e.g. `"gif": {"allow-animation-loss": true}` or GIF-specific quality/encoding). This fits existing option semantics.

## Animated GIF detection

We need a cheap, dependency-free way to detect animated GIFs (frame count > 1).

Suggested approach:
- Add a small helper, e.g. `src/Helpers/GifInfo.php` (or similar) with `isAnimated($filePath)`.
- Implementation: stream-read the GIF and count Graphic Control Extension / image descriptor blocks (or count rendered frames) until 2 frames are found; return early. No full decode, no GD/Imagick dependency.
- Must be PHP 5.6 compatible and careful about malformed files (return false / throw a controlled exception only where appropriate).
- Also consider exposing frame count if useful, but `isAnimated()` is enough for the option gate.

Be careful not to mis-detect static GIFs as animated.

## Per-converter analysis / expected work

### Cwebp (`src/Convert/Converters/Cwebp.php`) — must-have

- Current converter shells out to `cwebp` only. `cwebp` is for still images; animated GIF conversion should use **`gif2webp`**.
- Implementation direction:
  - For GIF sources, use `gif2webp` instead of `cwebp`.
  - Add binary discovery for `gif2webp` (similar to cwebp): system PATH / common locations / configured path env/constant (e.g. `WEBPCONVERT_GIF2WEBP_PATH`; keep naming consistent with existing `WEBPCONVERT_CWEBP_PATH`). Decide whether to bundle gif2webp binaries (size/licensing/platform maintenance) or start with system/discovered binaries only; document the choice.
  - Map options carefully: gif2webp supports options like `-lossy`, `-mixed`, `-q`, `-m`, `-min_size`, `-loop_compatibility`, `-f`, metadata options etc., but not the full cwebp option set. Unsupported/unknown cwebp-specific options should be ignored with a log note (or handled explicitly).
  - Static GIF: gif2webp can handle GIF input; verify it works for single-frame GIF too (or fall back to cwebp if appropriate and supported).
  - Animated GIF: gif2webp preserves animation; this is the preferred path.
  - If gif2webp is not available: converter should be not operational / fail convertability for GIF with a clear message (Stack can try next converter).

### Gd (`src/Convert/Converters/Gd.php`)

- GD can decode GIF via `imagecreatefromgif()` (when compiled with GIF support) but only loads the **first frame**.
- Required changes:
  - Add GIF to mime handling (`image/gif`) in `checkConvertability()` and `createImageResource()`.
  - Check `function_exists('imagecreatefromgif')`.
  - For animated GIF: if `allow-animation-loss` is false, throw `ConversionFailedException` / a convertability error explaining that GD cannot preserve GIF animation (suggest another converter / gif2webp). If true, log warning and continue with first frame.
  - Reuse existing alpha/palette handling as needed; GIF transparency/palette behaves closer to PNG palette cases.
  - Add GIF-specific test coverage (static + animated).

### Imagick extension (`src/Convert/Converters/Imagick.php`)

- Current code loads with `new \Imagick($source)` and outputs with `$im->getImageBlob()` then `file_put_contents()`. For animated GIF this is not animation-preserving.
- Needed:
  - Accept `image/gif` in `checkConvertability()` (and check Imagick GIF format support if relevant).
  - Detect animated GIF.
  - If animated and `allow-animation-loss` is false: either convert using an animation-preserving path or fail clearly. Prefer preserving animation when possible.
  - Animation-preserving path (verify): load frames (`readImage`/`readImages` or constructor), `$im = $im->coalesceImages()`, set format/options per frame as required, then write animated webp via `$im->writeImages($this->destination, true)` or `$im->getImagesBlob()` equivalent. Need to confirm Imagick+ImageMagick delegate actually supports animated WebP on target builds.
  - If animation cannot be preserved by the installed Imagick/IM build: fail unless `allow-animation-loss` is true.
  - If `allow-animation-loss` is true: may flatten to first frame but must log warning.

### Gmagick extension (`src/Convert/Converters/Gmagick.php`)

- Similar to Imagick but different API and historically weaker animated WebP support.
- Add GIF capability checks and animated handling only if verified; otherwise reject animated GIF (with clear message) unless `allow-animation-loss` is true.

### ImageMagick / GraphicsMagick / ImagickBinary / GmagickBinary (CLI converters)

- Need to confirm command-line support for GIF input and animated WebP output on common versions.
- Animated GIF handling likely requires frame-aware commands (e.g. `-coalesce` before processing) and care not to emit only first frame.
- Must gate animated GIF with `allow-animation-loss` when animation cannot be preserved.
- `ImageMagick.php` / `GraphicsMagick.php` currently use `exec` command strings; be careful with quoting (Windows-safe double quotes, as per project conventions).

### FFmpeg (`src/Convert/Converters/FFMpeg.php`)

- FFmpeg with libwebp can encode animated WebP from GIF in many builds; promising for animated GIFs.
- Verify command shape and option mapping (`-loop`, frame timing preservation, quality/lossless mapping). Current option set is limited.
- Must confirm it preserves animation; if not, gate with `allow-animation-loss`.

### Vips (`src/Convert/Converters/Vips.php`)

- vips can load GIFs in some builds; animation support depends on loader/options (`n` / page handling) and libvips version.
- Current code uses `vips_image_new_from_file()` which typically loads one frame; animated support needs explicit verification.
- Safest initial behaviour: support static GIF where supported; reject animated GIF unless `allow-animation-loss` is true or animation-preserving path is implemented and tested.

### Ewww (`src/Convert/Converters/Ewww.php`)

- Cloud API; local code mainly validates and uploads. GIF support depends on API. Add/confirm GIF acceptance and animated behaviour; do not claim animation preservation without verification.
- For animated GIF, if API returns static webp / cannot preserve animation, this is hard to detect remotely; at minimum document/guard based on known API behaviour.

### Wpc (`src/Convert/Converters/Wpc.php`)

- Cloud converter forwarding options to a remote WPC instance. Same consideration as Ewww: capability depends on remote converter stack.
- Ensure mime/extension validation allows GIF and that options (including `allow-animation-loss`) are forwarded as appropriate.

### Stack (`src/Convert/Converters/Stack.php`)

- No special-case needed beyond normal converter failure/fallback, but GIF support makes Stack more valuable (e.g. gif2webp/imagick for animated, gd for static fallback when allowed).
- Ensure errors are clear so users understand why a converter was skipped/failed.

## Input validation / options plumbing changes (expected)

- `src/Helpers/InputValidator.php`: add `image/gif` to `$allowedMimeTypes` (or make allowed types configurable in a controlled way; keep JPEG/PNG default behavior intact).
- `src/Helpers/MimeType.php`: likely no change needed.
- `src/Convert/Converters/BaseTraits/OptionsTrait.php`:
  - add `allow-animation-loss` general option.
  - support `gif` source-specific option overrides where `png`/`jpeg` are currently handled (`setProvidedOptions()` / `getOptions()` logic around `$imageType`).
  - update quality-default logic only if needed (GIF has no JPEG quality; likely treat like PNG for default quality selection, but confirm).
- `src/Convert/Converters/AbstractConverter.php`: consider logging source mime/type when useful (already logs options/call args optionally).
- `ServeFile` already accepts GIF; confirm no other serve-path validation rejects it.

## Tests (minimum)

Add fixtures:
- `tests/images/test.gif` (static GIF)
- `tests/images/animated.gif` (animated GIF, small)

Add/extend tests:
- `tests/Helpers/InputValidatorTest.php` / mime-related tests: GIF accepted.
- New `tests/Helpers/GifInfoTest.php` (or equivalent): detects static vs animated.
- Converter tests:
  - static GIF converts for converters that support GIF in the test environment (skip when binary/extension missing, following existing patterns).
  - animated GIF + `allow-animation-loss=false` => fails with clear message for converters that cannot preserve animation (notably Gd; also others as applicable).
  - animated GIF + `allow-animation-loss=true` => converts (static result) for converters that can decode GIF but not preserve animation; logs warning.
  - animated GIF preserves animation for gif2webp-capable Cwebp path (where available) / other verified animation-capable converters.
- `tests/Convert/Converters/ConverterTestHelper.php`: may need GIF-aware helpers (current helpers assume JPEG/PNG fixtures).
- Stack test: animated GIF falls back from non-animation-preserving converter to animation-preserving converter when available.

Test runtime note (from AGENTS): some tests require GD/Imagick binaries; run focused files; use Docker for GD tests if local PHP lacks GD.

## Docs / metadata to update when implementing

- `README.md` (JPEG/PNG -> JPEG/PNG/GIF as supported; note animation constraints).
- `composer.json` description/keywords.
- `docs/v2.0/converting/introduction-for-converting.md` (supported input types, animated GIF note, new option).
- `docs/v2.0/converting/options.md` (`allow-animation-loss`, gif source option block).
- `docs/v2.0/serving/*` only if needed.
- `src/Convert/Converters/BaseTraits/OptionsTrait.php` option metadata (UI/help) — keep in sync with docs.
- `changelog.md` under `## Upcoming` when the feature lands (user-facing).

## image-convert fork note (must mirror when implementing)

Per AGENTS, shared conversion code usually needs mirroring to `C:/code/php-libraries/image-convert`.

Relevant observations:
- `image-convert` already allows `image/gif` in `InputValidator` and has some GIF handling in `Gd.php` / `Vips.php` / `ImageMagick.php` (different architecture: source/target types).
- But it likely has the same animation-loss risk (GD `imagecreatefromgif()` first frame only; other converters may not be animation-aware).
- When implementing here, inspect image-convert for the same issue and port the animation-detection / `allow-animation-loss` (or equivalent naming) behaviour with image-convert conventions:
  - namespace `ImageConvert\`
  - `IMAGECONVERT_*` env/constants
  - no `.webp`-only destination assumptions
  - respect image-convert's source/target type model and option structure

Do not blindly copy; adapt and add/port tests in both repos.

## Suggested implementation order

1. Add/agree option contract (`allow-animation-loss`, default false) + GIF source-option plumbing + docs draft.
2. Add GIF input validation + animated-GIF detector helper + unit tests.
3. Implement Gd GIF support (static + explicit animated behavior) — easy to test locally/CI.
4. Implement Cwebp `gif2webp` path (must-have for animated GIF) with clear fallback/error when missing.
5. Implement/verify Imagick extension animated path; then CLI converters (ImageMagick/GraphicsMagick/FFMpeg) where feasible.
6. Handle Vips/Ewww/Wpc based on verified capability.
7. Update docs/README/changelog, run focused tests + `composer phpcs-all` (+ `composer ci` for broad/risky change).
8. Mirror shared/analogous fixes to `image-convert` with its own tests.

## Open questions to settle during implementation

- Should `gif2webp` binaries be bundled like cwebp binaries, or discovered/system-only initially? (bundling gives convenience but adds maintenance/size/platform burden.)
- What is the best default for `allow-animation-loss`? (recommended: `false`).
- For animated GIF input, should converters that can only output static webp be marked "not operational for this input" vs "failed conversion"? (prefer a clear conversion/convertability failure that lets Stack continue.)
- How to detect "would lose animation" for cloud converters / remote tools where local detection is limited?
- Should we expose `gif` as a first-class source option block everywhere docs mention `jpeg`/`png`?
- Do we need a separate capability signal for "supports animated GIF" in converter metadata/UI?
