# GIF support (issue #73) — implementation progress

> Tracking document for the `gif-support` branch. Intended to help review and to draft the PR description.
> Analysis/plan: [`gif-support.md`](./gif-support.md) (commit `54d7ecc`, by Big Pickle).
> Issue: https://github.com/rosell-dk/webp-convert/issues/73

## Scope / decisions

- Implement GIF support in **webp-convert only** on this branch.
- Port to `image-convert` later, once the feature is ready here (separate change, adapted to that repo's conventions).
- Animated GIFs must not silently lose animation. Converters that cannot preserve animation should fail clearly (so `Stack` can fall back), unless a new `allow-animation-loss` option (default `false`) is set. *Implemented in Gd; other converters pending.*
- Must-have: `gif2webp` path for the Cwebp converter (animated GIF → animated WebP). *Implemented (uncommitted).*
- Decision: **bundle `gif2webp` binaries like `cwebp`** (precompiled 1.6.0 per OS, same discovery/hash/exec-bit/`WEBPCONVERT_GIF2WEBP_PATH` override pattern), rather than system-only. *Implemented (uncommitted)* — binaries verified against the official 1.6.0 archives (bundled `cwebp` hashes match the same archives).
- Workflow: changes are shown for review and committed only after approval.

## Branch / base

- Branch: `gif-support`
- Base: `134ffc5` ("minor [no-ci]")

## Done

### 1. Animated GIF detection helper — commit `a23a609`

- Added `src/Helpers/GifInfo.php`:
  - `GifInfo::isAnimated($filePath): bool` — streaming, dependency-free parser.
  - Walks the GIF block structure and counts image descriptors (`0x2C`); stops and returns `true` at the second image.
  - Skips the logical screen descriptor, global/local color tables, extension sub-blocks, the LZW minimum code size byte and image-data sub-blocks.
  - Deliberately ignores the NETSCAPE2.0 loop extension: a still GIF may contain it, and an animated GIF may omit it.
  - Returns `false` for non-GIF files (header is neither `GIF87a` nor `GIF89a`).
  - Throws `TargetNotFoundException` for a missing/unopenable file (via `PathChecker::checkAbsolutePathAndExists()`), and `InvalidInputException` for a truncated/malformed GIF (missing trailer, unknown block introducer, unexpected EOF).
  - PHP 5.6 compatible (`try`/`finally` used to close the handle; guarded by `Php56CompatibilityTest`).
- Added fixtures in `tests/images/` (generated 1×1 GIFs):
  - `test.gif` — static.
  - `animated.gif` — 2 frames, with NETSCAPE2.0 loop extension.
  - `static-with-netscape-extension.gif` — 1 frame, with loop extension (false-positive trap).
  - `animated-without-netscape-extension.gif` — 2 frames, no loop extension (plays once, still animated).
- Added `tests/Helpers/GifInfoTest.php` (8 tests):
  - static GIF is not animated; animated GIF is animated.
  - loop extension alone does not make a GIF animated.
  - animated GIF without a loop extension is still animated.
  - non-GIF (JPEG) is not animated.
  - missing file throws `TargetNotFoundException`.
  - truncated GIF and unknown block introducer throw `InvalidInputException`.

### 2. Accept GIF as a source image type — commit `ef4b12e`

- `src/Helpers/InputValidator.php`: added `'image/gif'` to the default `$allowedMimeTypes` (JPEG, PNG, GIF).
  - Effect: `AbstractConverter`'s constructor (`InputValidator::checkSourceAndDestination()`) now accepts GIF sources.
  - No converter can convert GIF yet, so an actual conversion still fails at the converter stage.
- Added `tests/Helpers/InputValidatorTest.php` (8 tests):
  - JPEG, PNG and GIF are accepted by `checkMimeType()`.
  - GIF is accepted by `checkSource()`.
  - WebP is still rejected by default; a custom allowlist (`['image/webp']`) is honoured.
  - Non-image files are rejected (`InvalidImageTypeException`); missing files throw `TargetNotFoundException`.

### 3. Option contract: `allow-animation-loss` + `gif` plumbing — commit `893fe3a`

- `src/Convert/Converters/BaseTraits/OptionsTrait.php`:
  - New general boolean option `allow-animation-loss` (near `allow-lossy-fallback`), default **`false`**, advanced checkbox UI. When a converter cannot preserve animation: `false` = fail that converter (Stack tries the next); `true` = convert first frame to a static WebP (converter must warn).
  - New general array option `gif` ( alongside `jpeg`/`png`); `setProvidedOptions()` merges the `gif` sub-array for GIF sources, mirroring `png`/`jpeg`.
  - Source image type is now detected as `png`/`gif`/`jpeg` (previously GIF fell into the `jpeg` branch).
  - GIF defaults like PNG: quality `85` (also `default-quality` and a `default-gif => 85` definition entry for GUIs).
  - `gif`-specific `skip` message in `checkOptions()`, and `gif` excluded from option logging like `png`/`jpeg`.
  - Docblocks updated: `$imageType` is now `png | jpeg | gif`.
- Tests added to `tests/Convert/Converters/AbstractConverterTest.php` (verified red before, green after):
  - `allow-animation-loss` defaults to `false` for JPEG, PNG and GIF.
  - `allow-animation-loss` can be set to `true`.
  - GIF quality defaults to `85` like PNG.
  - `gif` sub-options merge for a GIF source; they do not merge for a JPEG source.

### 4. Gd converter GIF support — commit `6c0232e`

- `src/Convert/Converters/Gd.php`:
  - `checkConvertability()`: new `image/gif` case — requires `imagecreatefromgif()`, then checks animation via `GifInfo` (`checkGifAnimationLossIsAllowed()`).
  - Animated GIF + `allow-animation-loss=false` (default): fails with `SystemRequirementsNotMetException` ("Gd cannot preserve animation when converting GIFs (it only loads the first frame)… set the allow-animation-loss option to true, or use another converter"), so `Stack` falls through to the next converter.
  - Animated GIF + `allow-animation-loss=true`: logs a warning (first frame only, static result) and converts the first frame.
  - Uninspectable/malformed GIF: the helpers `InvalidInputException` from `GifInfo` is translated to a conversion-failed `InvalidInputException`, so `Stack` treats it as a converter failure instead of aborting.
  - `createImageResource()`: new `image/gif` case using `imagecreatefromgif()` (within the existing warning-capturing error handler).
  - `doActualConvert()`: GIFs get `trySettingAlphaBlending()` like PNGs (transparent color index), while the old-Gd alpha-loss "BEWARE" warnings remain PNG-only.
- Tests added to `tests/Convert/Converters/GdTest.php` (verified red before, green after; skip when GD GIF/WebP support is missing):
  - static GIF converts and produces a static WebP (no `ANIM` chunk).
  - animated GIF without `allow-animation-loss` throws `ConversionFailedException` mentioning `allow-animation-loss`, and writes no destination.
  - animated GIF with `allow-animation-loss=true` converts to a static WebP (no `ANIM` chunk) and logs the warning.
  - `checkConvertability()` fails when `imagecreatefromgif` is pretended missing.

### 5. Cwebp converter: `gif2webp` for GIF sources — commits `44a9673` + `563249b`

- Extraction (behaviour-preserving for `cwebp`, verified by the existing CwebpTest suite):
  - New `src/Convert/Helpers/LibwebpBinaryLocator.php`: the generic libwebp binary machinery moved out of `Cwebp` — discovery (plain command / PATH / common paths / supplied, with `try-*` toggles and constant+env override), supplied-binary resolution, hash check, executable-bit repair, version detection (now normalises `gif2webp`'s "WebP Encoder version: 1.6.0" output), timers/logging, and shell-escaping of extra command-line options. `Cwebp` shrinks from 998 to ~700 lines.
  - Removed dead code along the way: the unused `composeMeaningfullErrorMessageNoVersionsWorking()` (+ its PHPStan ignore entry) and a stale commented-out block.
- `src/Convert/Converters/Cwebp.php`:
  - Branches by source mime: GIF → `gif2webp`, otherwise `cwebp`. Discovery toggles and `skip-these…` now govern/cover both binaries; new `WEBPCONVERT_GIF2WEBP_PATH` constant/env override (mirrors `WEBPCONVERT_CWEBP_PATH`). No binary found → clear `SystemRequirementsNotMetException` naming the binary, so Stack falls through.
  - Bundled `gif2webp` 1.6.0 binaries alongside `cwebp` (same official precompiled archives): `gif2webp-160-windows-x64.exe`, `gif2webp-160-linux-x86-64`, `gif2webp-160-mac-x86-64`, `gif2webp-160-mac-arm64` (+~3.7 MB total; store `100755` like the existing binaries at commit time).
  - `createGif2WebpCommandLineOptions()`: maps `-lossy` (lossless is gif2webp's default), `-mixed`, `-q`, `-m`, `-near_lossless`, `-sharp_yuv`, `-loop_compatibility`, filtered `-metadata` (drops `exif`, which gif2webp rejects); logs-and-ignores `preset`, `size-in-percentage`, `alpha-quality`, `auto-filter`, `low-memory`. Extra gif2webp flags (`-min_size`, `-kmin/-kmax`, `-f`, `-mt`) go in the new converter-unique `gif2webp-command-line-options` option — deliberately *not* the shared `command-line-options`, which stays cwebp-only, because gif2webp exits with an error on unknown cwebp flags (verified) and some same-named flags differ (ie `-q` in gif2webp lossless mode).
  - `encoding=auto` works via the existing two-pass selection (lossy run gets `-lossy`, lossless run gets neither flag). The 1.6.0 binary also supports `-near_lossless`/`-sharp_yuv` (undocumented on the docs page; verified by spike).
- New general options in `OptionsTrait` (GIF-oriented, like the cwebp-derived ones):
  - `encoding-mixed` (bool, default `false`): per-frame heuristic lossy/lossless (`-mixed`); overrides `encoding` and bypasses the encoding=auto two-pass selection for GIFs (single run via a `runActualConvert()` override in Cwebp).
  - `loop-compatibility` (bool, default `false`): `-loop_compatibility` for animated GIFs.
  - Other converters ignore both, following the `allow-lossy-fallback` precedent.
- Fixture: `tests/images/animated-two-colors.gif` (frames with different pixels — the earlier animated fixtures have identical frames, which gif2webp collapses to a static WebP).
- Tests (verified red before, green after):
  - Command-option mapping for lossy / lossless (+near-lossless) / mixed+loop-compatibility, incl. ignored-option logging and `exif` filtering.
  - End-to-end with the bundled binary only: animated GIF preserves animation (`ANIM` chunk) for lossy, lossless and mixed; static GIF produces a static WebP; `encoding=auto` runs two-pass for GIF while `encoding-mixed` bypasses it.
  - Supplied-`gif2webp` binary per OS/arch (version + animated conversion), vulnerability floor (≥1.3.2) mirror; existing hash test now covers both binary sets.
- Docs: `docs/v2.0/converting/options.md` updated — new `allow-animation-loss`/`encoding-mixed`/`loop-compatibility` sections, `gif` source-option block, GIF quality defaults, `encoding`/`metadata` GIF notes, cwebp discovery options noted as applying to gif2webp too, and `gif2webp-command-line-options` documented as separate from the cwebp-only `command-line-options`.

### 6. Imagick extension GIF support — commit `4a354e2`

- Spike-verified on ImageMagick 7.1.1-43 (Docker): the previous `getImageBlob()` path silently wrote a static WebP for animated GIFs; `coalesceImages()` + `writeImages($destination, true)` writes a proper animated WebP (lossy and lossless); `getImagesBlob()` just concatenates per-frame files and is unusable.
- `src/Convert/Converters/Imagick.php`:
  - `checkConvertability()`: new `image/gif` case requiring GIF in `queryFormats()`.
  - Extracted single-image option setting into `setWebpOptionsOnImage()` (format, preset, method/lossless/low-memory/alpha-quality, near-lossless and sharp-yuv version gates, metadata strip+ICC restore, quality/auto-limit) so it can be applied per frame.
  - Multi-frame sources (`getNumberImages() > 1`): coalesce frames, apply options to every frame, `writeImages()` to destination.
  - Post-check with `webpFileIsAnimated()` (first-chunks `ANIM` scan): if this ImageMagick build still wrote a static WebP, fail this converter (`ConversionFailedException`, destination unlinked) so Stack falls back — unless `allow-animation-loss=true`, in which case a warning is logged and the static result kept. This guards against older builds without animated WebP writing.
  - `encoding-mixed`/`loop-compatibility` are not supported by Imagick's WebP coder and remain cwebp-only (ignored here).
- Tests added to `tests/Convert/Converters/ImagickTest.php` (skip when Imagick/GIF/WebP unavailable; verified red in Docker before, green after):
  - static GIF converts to a static WebP.
  - animated GIF preserves animation (`ANIM` chunk) for lossy, lossless and auto (two-pass) encodings.

- Follow-up research for the animation-loss help text: same library prerequisites as the CLI (see step 7 follow-up) — ImageMagick >= 7.0.8-68 / 6.9.10-85 plus libwebpmux (>= 0.5.0); older libraries write one file per frame and never create the destination (extension included, per php-imagine #896). Reliable static detection of libwebpmux through the extension is not available (`Imagick::getConfigureOptions()` DELEGATES does not distinguish it and LIBS is not recorded by all builds — verified on Debian IM 7.1.1-43 / PECL imagick 3.8.1; `getFeatures()` carries no webp info either), so messages are version-dependent like the CLI's, with the post-check as authority; a LIBS-based hard gate (cf. php-imagine #898) was deliberately not adopted. Loop counts/delays are preserved by the library itself (verified: finite GIF loop -> correct WebP total plays, durations preserved). The post-check now also handles the missing-destination case (scene files cleaned up via the now-shared `AbstractConverter::unlinkSceneFiles()`, also used by the CLI converter). The identical-frames caveat was likewise added to the CLI and FFMpeg post-check messages (all three share libwebp's anim encoder collapsing identical frames).

### 7. ImageMagick CLI converter GIF support — commit `839e5cf`

- Spike-verified on ImageMagick 7.1.1-43 CLI (Docker; `imagemagick` package added to the Dockerfile so the CLI converter tests actually run there now — previously they silently no-opped): plain `convert animated.gif webp:out.webp` already writes an animated WebP for full-canvas frames, with and without `-coalesce`; `-define webp:lossless=true` works for animated output too.
- Shared helper extracted first: `src/Helpers/WebpInfo::isAnimated()` (first-chunks `ANIM` scan, moved out of the Imagick extension converter, which now uses it too) + `tests/Helpers/WebpInfoTest.php` + animated fixture `tests/images/pre-converted/animated-two-colors.webp`.
- `src/Convert/Converters/ImageMagick.php`:
  - Animated GIF sources get `-coalesce` between input and output (composites sub-rectangle/disposal frames into correct full frames; plain write only happened to work for full-canvas frames). Detection via `GifInfo::isAnimated()`; uninspectable GIFs are treated as not animated (the convert attempt then fails naturally).
  - Post-check after a successful exec: if the output is not animated (`WebpInfo`), fail this converter with the `allow-animation-loss` hint (destination unlinked), or log a warning and keep the static result when animation loss is allowed — guards builds that cannot write animated WebP.
  - Static GIFs use the existing command unchanged.
- Tests added to `tests/Convert/Converters/ImageMagickTest.php` (skip when the converter is not operational; verified red in Docker before — missing `-coalesce` — green after):
  - static GIF converts to a static WebP and the command has no `-coalesce`.
  - animated GIF preserves animation (`ANIM` chunk) for lossy/lossless/auto, and the command contains `-coalesce`.

- Follow-up research for the animation-loss help text: animated WebP writing requires ImageMagick >= 7.0.8-68 (or 6.9.10-85+) built with libwebp **and libwebpmux** (>= 0.5.0) — without libwebpmux only single-frame WebP is supported (per IM maintainer), and the webp delegate/`--with-webp` alone does not prove mux support (check: `magick -list format | grep -i webp`). Older versions write one file per frame (`name-0.webp`, ...) and never create the destination; the post-check now covers that case too (scene files cleaned up, no promotion to a static first frame). The failure/warning messages are version-dependent: an old version gets an "upgrade" message, a new-enough build gets the libwebpmux message, unknown version gets both combined. No loop-count handling needed here (unlike ffmpeg): spike-verified IM translates correctly via its internal iterations (GIF NETSCAPE loop=2, i.e. 3 plays -> WebP loop=3; infinite preserved; delays preserved), and explicit `-coalesce` also pre-empts writer-side coalescing bugs for optimized same-size frames. Known post-check false positive: GIFs whose frames are all identical collapse to static in libwebp's anim encoder (the `animated.gif` fixture does this) and are reported as animation loss — safe-side, Stack falls back.

### 8. GraphicsMagick CLI converter GIF support — commit `5148ef9`

- Coexistence/spike (GraphicsMagick 1.4 snapshot-20250331, Docker): `graphicsmagick` and `imagemagick` CLI packages install side by side without conflicts (`gm` alongside `magick`/`convert`); `graphicsmagick` added to the Dockerfile test image. **GraphicsMagick's WebP encoder only writes a single frame** — plain, `-coalesce`, and lossless conversions of an animated GIF all produced static WebPs (no `ANIM`). Static GIFs convert fine.
- `src/Convert/Converters/GraphicsMagick.php`: new `checkConvertability()` with the Gd-style gate — animated GIF + `allow-animation-loss=false` (default) fails with `SystemRequirementsNotMetException` ("GraphicsMagick cannot preserve animation when converting GIFs (its WebP encoder only writes a single frame)…"); with `true` it logs a warning and converts the first frame. Malformed GIFs: `GifInfo`'s helpers exception is translated to a conversion-failed `InvalidInputException` so Stack falls back.
- Tests added to `tests/Convert/Converters/GraphicsMagickTest.php` (skip when not operational; verified red in Docker before — animated converted silently — green after):
  - static GIF converts to a static WebP.
  - animated GIF without the option throws mentioning `allow-animation-loss`, writes no destination.
  - animated GIF with the option converts to a static first-frame WebP and logs the warning.

### 9. FFMpeg CLI converter GIF support — commit `71b299e`

- Spike-verified on ffmpeg 7.1.6 (Docker; `ffmpeg` package added to the Dockerfile so the CLI converter tests actually run there now — previously they silently no-opped): plain and converter-style conversions of an animated GIF already write an animated WebP (`VP8X` + `ANIM` + 2×`ANMF`), lossy and lossless alike — ffmpeg auto-selects the anim encoder on this build. `-loop` is not a GIF input option (errors). Static GIFs stay static, also with `-c:v libwebp_anim`.
- Research on prerequisites for the anim encoder (for the error message below): `libwebp_anim` has been in ffmpeg since 2.7 (2015) and requires `--enable-libwebp` **plus** libwebpmux at build time (libwebp ≥ 0.5 / libwebpmux ≥ 0.4, `WebPAnimEncoder` API); without libwebpmux, configure warns "using libwebp without libwebpmux" and enables only the still `libwebp` encoder — so `--enable-libwebp` (which `checkOperationality()` verifies) does not guarantee animated support. Detect with `ffmpeg -encoders | grep libwebp_anim`. (A May–Sep 2026 window of BtbN autobuilds also lacked the encoder due to a build-script dependency bug; upstream ffmpeg still ships it.) The webp *muxer* also needs care: its `-loop` option defaults to 1 (play once) and the GIF loop count is not inherited — without an explicit `-loop`, looping was silently lost (verified: infinite-loop source produced loop count 1).
- `src/Convert/Converters/FFMpeg.php`:
  - Animated GIF sources get `-c:v libwebp_anim` explicitly — but only when the build actually has that encoder (detected via `ffmpeg -encoders` in the new `isLibwebpAnimEncoderAvailable()`); builds without it (no libwebpmux at build time, ffmpeg < 2.7, broken autobuilds) fall back to default encoder selection with an explanatory note logged, instead of failing with "Unknown encoder". Detection of animated sources via `GifInfo::isAnimated()`; uninspectable GIFs are treated as not animated (the convert attempt then fails naturally).
  - The GIF loop count is passed to the webp muxer as `-loop <count>` (new `GifInfo::getLoopCount()` parses the NETSCAPE2.0 block; no extension → 1/play once), preserving infinite/finite looping instead of the muxer default of one play.
  - Post-check after a successful exec (same pattern as ImageMagick): if the output is not animated (`WebpInfo`), fail this converter (destination unlinked), or log a warning and keep the static result when animation loss is allowed — with a message naming the concrete prerequisite (libwebp_anim encoder; ffmpeg 2.7+, `--enable-libwebp` against libwebp with libwebpmux; check via `ffmpeg -encoders | grep libwebp_anim`) plus the `allow-animation-loss` hint.
- Deduplication (same batch): `isAnimatedGifSource()` was implemented identically in ImageMagick and FFMpeg; it now lives once as a protected helper in `AbstractConverter` (next to `getMimeTypeOfSource()`), and the two private copies plus ImageMagick's then-unused `GifInfo` import are removed. Behavior unchanged (ImageMagickTest + FFMpegTest green in Docker after the move). `getLoopCountOfSource()` stays in FFMpeg (single consumer, specific to the webp muxer `-loop` option); Gd/GraphicsMagick keep direct `GifInfo::isAnimated()` calls in `checkConvertability()`, where malformed GIFs must throw a conversion failure rather than be treated as not animated.
- Note: `ImagickBinary`/`GmagickBinary` need no GIF work — they are non-functional rename stubs ("use imagemagick/graphicsmagick"), both already covered.
- Tests added to `tests/Convert/Converters/FFMpegTest.php` (skip when the converter is not operational; verified red in Docker before — animated command lacked `-c:v libwebp_anim` — green after). The command-line assertion inspects the `Executing command:` log line specifically, because ffmpeg's own logged output mentions `libwebp_anim` even for static GIFs:
  - static GIF converts to a static WebP and the command line has no `libwebp_anim`.
  - animated GIF preserves animation (`ANIM` chunk, loop count 0 preserved) for lossy/lossless/auto, and the command line contains `-c:v libwebp_anim`.
- `GifInfo::getLoopCount()` tests in `tests/Helpers/GifInfoTest.php` (verified red before — method missing; infinite loop = 0, no extension = null, static GIF with extension = 0, non-GIF = null, missing file throws) and loop-count assertion in the FFMpeg animated test (verified red before — output loop count was 1).

### 10. Gmagick extension GIF support — commit `0962d1d`

- Spike-verified (PECL gmagick 2.0.6RC1 + GraphicsMagick 1.4, Docker): **the imagick and gmagick PHP extensions conflict** ("Cannot load module imagick because conflicting module gmagick is already loaded") — unlike the CLIs they cannot coexist in one PHP process, so tests need a separate image: new `Dockerfile.gmagick` (gmagick instead of imagick; imagick not enabled) + `test-gmagick` compose service.
- Worse than silent first-frame loss, the pre-existing code wrote **GIF bytes into the .webp destination** for animated GIFs: `Gmagick::getImageBlob()` on a multi-frame image returns the source-format (GIF) blob despite `setimageformat('WEBP')` (verified: 85-byte GIF89a blob). Static GIFs were unaffected (valid WebP).
- `src/Convert/Converters/Gmagick.php`:
  - `checkConvertability()`: GIF format gate + Gd/GraphicsMagick-style animated gate (GraphicsMagick's WebP encoder writes a single frame only — same limitation as the CLI, verified there in step 8): animated GIF + `allow-animation-loss=false` (default) fails with `SystemRequirementsNotMetException` mentioning the option; with `true` it logs a warning. Malformed GIFs are translated to a conversion-failed `InvalidInputException` so Stack falls back.
  - `doActualConvert()`: animated GIFs (only reached when animation loss is allowed) are read as first frame only via the `[0]` scene specifier (`$source . '[0]'`), which makes `getImageBlob()` return a valid static WebP instead of GIF bytes.
- Tests added to `tests/Convert/Converters/GmagickTest.php` (run via `docker compose run --rm test-gmagick php vendor/bin/phpunit tests/Convert/Converters/GmagickTest.php`; verified red before — animated converted silently to GIF bytes, destination started with `GIF8` — green after):
  - static GIF converts to a static WebP.
  - animated GIF without the option throws mentioning `allow-animation-loss`, writes no destination.
  - animated GIF with the option converts to a static first-frame WebP (valid RIFF) and logs the warning.

### 11. Vips extension GIF support — commit `80ea6d6`

- Reality check first: this converter uses the old php-vips C extension (`vips_*` functions; PECL vips 1.0.13, deprecated upstream in favour of the FFI-based jcupitt/vips 2.x, which this converter does not use). The extension still builds on PHP 8.4 (verified) and is now installed in the Docker test image, so the converter tests really run there.
- Spike-verified (libvips 8.16.1): animated WebP read/write exists since libvips 8.8, but **loaders load only the first page by default** — the converter passed no loader options, so animated GIFs silently became static first frames. Loading with `n=-1` (all pages as a tall strip with loop/delay metadata) preserves animation, loop count and delays (verified, incl. finite loop counts). The saver additionally requires libwebp with libwebpmux at libvips build time, like ImageMagick.
- `src/Convert/Converters/Vips.php`:
  - `createImageResource()`: animated GIF sources are loaded with `n=-1` (libvips >= 8.8) so webpsave writes an animated WebP — preservation is always attempted first (also when `allow-animation-loss=true`; the option only accepts loss when preservation fails, per maintainer clarification, with the option description updated accordingly). If preservation failed, the post-check falls back to a first-page-only re-save, because loading all pages on a build without animated support would stack all frames into one tall static image.
  - Post-check after webpsave (same pattern as the other animated-capable converters): a static result for an animated GIF fails this converter (destination unlinked) or logs a warning when animation loss is allowed, with a version-dependent prerequisite message (libvips < 8.8 / built without libwebpmux / unknown, plus the identical-frames caveat). Version detected via `vips_version()` (library version, not extension version).
- Tests added to `tests/Convert/Converters/VipsTest.php` (skip when not operational via `checkOperationality()`; verified red before in Docker — animated GIFs became static — green after):
  - static GIF converts to a static WebP.
  - animated GIF preserves animation (`ANIM` chunk, loop count 0 preserved) for lossy/lossless/auto.
  - animated GIF with `allow-animation-loss=true` still preserves animation on a capable build (option only accepts loss when preservation fails).
  - animated GIF with identical frames (collapsed to static by the encoder) with `allow-animation-loss=true` accepts the static first frame with a warning.

### 12. Ewww cloud converter GIF support — commit `ade570b`

- Docs + manual test with the maintainer's API key (`WEBPCONVERT_EWWW_API_KEY`, status "great"): EWWW's `/v2/` endpoint with `webp=1` converts GIFs (paid API per EWWW docs; plugin changelog: GIF-to-WebP via API since 5.5.0/2020) and **preserves animation** — verified: animated-two-colors.gif -> VP8X ANIM loop=0, 2x100ms ANMF (lossless, as EWWW docs note for GIF conversion); static GIF -> static VP8L.
- So no conversion-path changes were needed; what was missing is the safety net (a static result for an animated GIF would previously be accepted silently — e.g. GIFs whose frames are all identical collapse in the encoder):
  - Post-check after writing the response: animated GIF source + static result -> fail this converter (destination unlinked) with a message naming the paid-API/animation expectation and the identical-frames caveat, or log a warning and keep the static result when `allow-animation-loss=true`.
  - `checkConvertability()` remains the CloudConverterTrait file-size checks (the commented-out override in the class would duplicate them).
- Tests added to `tests/Convert/Converters/EwwwTest.php` (skip when no key is configured or the key is not operational; each conversion consumes API credits — verified red before for the identical-frames gate tests, green after):
  - static GIF converts to a static WebP.
  - animated GIF preserves animation (`ANIM` chunk, loop count 0 preserved).
  - animated GIF with identical frames throws mentioning `allow-animation-loss` by default (no destination written), and converts to an accepted static WebP with a warning when animation loss is allowed.

### 13. Identical-frames GIFs accepted as static — *uncommitted, awaiting review*

- Maintainer decision: a GIF whose frames are all identical is not meaningfully animated, so a static WebP should be accepted without `allow-animation-loss`. Implemented as a conservative byte-identity heuristic in `GifInfo::allFramesIdentical()` (streaming hash of each frame's GCE disposal/transparency, descriptor, local palette, LZW data; delays ignored; disposal other than 0/1 never qualifies; >= 2 frames required). False negatives are safe-side (recompressed duplicates still treated as animated), false positives are not possible under these restrictions. New fixtures: `animated-identical-frames-different-delays.gif` (identical, accepted), `animated-identical-frames-dispose-background.gif` (identical bytes but disposal=2, rejected).
- Called only at decision points (not inside `isAnimatedGifSource()`, per maintainer input): the three pre-gates (Gd, GraphicsMagick, Gmagick) treat identical frames as not animated; the five post-checks (Imagick, ImageMagick, FFMpeg, Vips, Ewww) accept the static result with a note instead of throwing/warning. Vips additionally re-saves first-frame-only in that case (tall-strip guard). Shared wrapper `AbstractConverter::allGifFramesIdentical()` handles uninspectable GIFs as "not identical".
- Note the default Stack already accepted such files via Cwebp/gif2webp (which collapses identical frames and has no gate); this closes the explicit-converter and no-cwebp paths.
- Tests: `GifInfoTest` (+7: identical true incl. different-delays, distinct/single/disposal/non-GIF false, missing throws); Gd gate tests switched to the distinct-frame fixture (they previously used the identical-frame `animated.gif`, which now legitimately passes the gate) plus identical-acceptance tests in the Gd, GraphicsMagick, Gmagick, Imagick, ImageMagick, FFMpeg, Vips and Ewww suites (Ewww/Vips identical tests updated from throw/warn expectations to acceptance).

### 14. Review follow-up: CI workflow cleanup - *uncommitted*

- `.github/workflows/ci.yml`: restored the PHP matrix to `[7.4, 8.5]` (OS `ubuntu-26.04`, `windows-2025` and original excludes), removed the temporary `test ci on 7.2` changes (including the PHP 7.2 `php-cs-fixer` removal) and removed `gmagick` from the shared `setup-php` extension list because it conflicts with `imagick` (confirmed in CI logs: `Cannot load module 'imagick' because conflicting module 'gmagick' is already loaded` on Linux, with Imagick tests skipped; gmagick install failed on Windows).
- Gmagick coverage remains in the Docker `test-gmagick` service; a dedicated CI job can be added separately if wanted.
- Kept the new install steps and all three new Verify steps (ffmpeg/WebP, ImageMagick/WebP, vips extension).

### 15. Review follow-up: GifInfo malformed NETSCAPE loop fix + tests - *uncommitted*

- Fixed `GifInfo::readNetscapeLoopCount()`: when the NETSCAPE2.0 loop sub-block size is `0`, that zero byte is already the extension's terminator. Previously the code then called `skipSubBlocks()`, which consumed the following GIF block as a sub-block and threw `Malformed GIF: unexpected end of file while reading sub-block size` for a structurally terminated GIF. It now returns `null` immediately when the sub-block size is `0`.
- Regression test written first and confirmed red (`testGetLoopCountReturnsNullWhenNetscapeLoopSubBlockIsEmpty` failed with the exception above), then green after the fix.
- Added 10 new tests to `GifInfoTest` (20 -> 30):
  - `getLoopCount`: empty NETSCAPE loop sub-block (regression), wrong-sized loop sub-block, loop marker other than 1, finite loop count (300, little-endian), skipping other application extensions before a following loop extension, empty application extension, truncated GIF, unknown block introducer.
  - `allFramesIdentical`: truncated GIF and unknown block introducer error paths.
- Verification: `docker compose run --rm test php vendor/bin/phpunit tests/Helpers/GifInfoTest.php` -> OK (30 tests, 34 assertions); `phpcs` clean on changed source/test files; PHP 5.6 syntax lint clean for both files.

### 16. Review follow-up: Vips unknown-version mixed encoding - *uncommitted*

- `Vips::supportsMixedEncoding()` now returns `false` when `vips_version()` is unavailable or unparseable (`'unknown'`), instead of optimistically claiming mixed support. `encoding=auto` therefore takes the normal two-pass lossy/lossless selection and compares the results. Previously the single-pass mixed path was entered with `lossless=false`; if the runtime rejected `mixed`, `webpsave()` stripped it and retried, leaving a lossy-only result for `encoding=auto`.
- Regression test added to `VipsTest` (verified red before the fix — `supportsMixedEncoding()` returned true): with `vips_version` pretended missing, asserts `supportsMixedEncoding()` and `isMixedEncodingActive()` are false and webpsave params have no `mixed`/`kmin`/`kmax`. Added `VipsExposer::isMixedEncodingActive()` to call the protected trait method.
- Verification: `docker compose run --rm test php vendor/bin/phpunit tests/Convert/Converters/VipsTest.php` -> OK (16 tests, 61 assertions, including actual mixed encoding on libvips >= 8.13); PHP 5.6 syntax lint clean on changed files; phpcs clean for `Vips.php`.

### 17. Review follow-up: Imagick non-GIF multi-frame gating - *uncommitted*

- Extracted the multi-frame branch decision into `Imagick::isMultiFrameGifSource()` and gated it on `getMimeTypeOfSource() === 'image/gif'` as well as `$numberOfImages > 1`. Non-GIF multi-frame sources (e.g. APNG PNG) return to the previous single-image `getImageBlob()` path, while multi-frame GIFs keep animation preservation and the post-check. Using the MIME type rather than `GifInfo::isAnimated()` keeps malformed multi-frame GIFs on the animation-loss gate instead of silently falling through to a static conversion.
- Regression test added (verified red before the fix — PNG with 2 images returned true): `ImagickExposer` exposes `isMultiFrameGifSource()`, and `ImagickTest::testMultiFrameGifSourceClassification` asserts false for multi-image PNG and 1-image GIF, true for multi-image GIF.
- Verification: `docker compose run --rm test php vendor/bin/phpunit tests/Convert/Converters/ImagickTest.php` -> OK (9 tests, 38 assertions); phpcs clean for `Imagick.php`; PHP 5.6 syntax lint clean on changed files.

## Verification so far

| Check | Result |
| --- | --- |
| `php vendor/bin/phpunit tests/Helpers/GifInfoTest.php` | OK (8 tests) |
| `php vendor/bin/phpunit tests/Helpers/InputValidatorTest.php` | OK (8 tests) |
| `php vendor/bin/phpunit tests/Helpers` | OK (54 tests) |
| `php vendor/bin/phpunit tests/Php56CompatibilityTest.php` | OK |
| `php vendor/bin/phpunit tests/Convert/Converters/AbstractConverterTest.php` | OK (11 tests, incl. new option-contract tests) |
| `php vendor/bin/phpunit tests/Convert/Converters/GdTest.php` (local GD) | OK (26 tests, incl. 4 new GIF tests) |
| `docker compose run --rm --build test php vendor/bin/phpunit tests/Convert/Converters/GdTest.php --filter "Gif\|AnimatedGif"` | OK (4 tests, Linux GD) |
| `php vendor/bin/phpunit tests/Convert/Converters/CwebpTest.php` (local, Windows binaries) | OK (25 tests, 4 skipped) |
| `docker compose run --rm test php vendor/bin/phpunit tests/Convert/Converters/CwebpTest.php` (Linux binaries) | OK (25 tests, 110 assertions) |
| `phpstan analyse` on changed src files (Cwebp, LibwebpBinaryLocator, OptionsTrait) | `[OK] No errors` (full-suite run shows only pre-existing errors in unrelated files) |
| `docker compose run --rm test php vendor/bin/phpunit tests/Convert/Converters/ImagickTest.php` | OK (7 tests, incl. 4 new GIF tests; local PHP has no Imagick extension) |
| `phpstan analyse src/Convert/Converters/Imagick.php --level=4` | `[OK] No errors` |
| `docker compose run --rm test php vendor/bin/phpunit tests/Convert/Converters/ImageMagickTest.php` | OK (6 tests, incl. 4 new GIF tests; IM CLI now in the test image) |
| `php vendor/bin/phpunit tests/Helpers` | OK (58 tests, incl. new WebpInfoTest) |
| `docker compose run --rm test php vendor/bin/phpunit tests/Convert/Converters/GraphicsMagickTest.php` | OK (5 tests, incl. 3 new GIF tests; gm CLI now in the test image) |
| `docker compose run --rm test php vendor/bin/phpunit tests/Convert/Converters/FFMpegTest.php` | OK (6 tests, incl. 4 new GIF tests; ffmpeg now in the test image) |
| `php vendor/bin/phpunit tests/Helpers/GifInfoTest.php` | OK (13 tests, incl. 5 new getLoopCount tests) |
| `docker compose run --rm test-gmagick php vendor/bin/phpunit tests/Convert/Converters/GmagickTest.php` | OK (4 tests, incl. 3 new GIF tests; separate image without imagick, which conflicts with gmagick) |
| `docker compose run --rm test php vendor/bin/phpunit tests/Convert/Converters/VipsTest.php` | OK (14 tests, incl. 6 new GIF tests; php-vips C extension now in the test image) |
| `php vendor/bin/phpunit tests/Convert/Converters/EwwwTest.php` (with `WEBPCONVERT_EWWW_API_KEY` set) | OK (10 tests, incl. 4 new GIF tests that skip when no key is configured) |
| `php vendor/bin/phpunit tests/Helpers/GifInfoTest.php` | OK (20 tests, incl. 7 new allFramesIdentical tests; identical-acceptance tests also green in Gd/GraphicsMagick/Gmagick/Imagick/ImageMagick/FFMpeg/Vips/Ewww suites) |
| `docker compose run --rm test php vendor/bin/phpunit tests/Helpers/GifInfoTest.php` | OK (30 tests, 34 assertions; malformed NETSCAPE loop regression + 9 additional GifInfo edge/error tests) |
| `docker compose run --rm test php vendor/bin/phpunit tests/Convert/Converters/VipsTest.php` | OK (16 tests, 61 assertions; unknown-version mixed-encoding regression test) |
| `docker compose run --rm test php vendor/bin/phpunit tests/Convert/Converters/ImagickTest.php` | OK (9 tests, 38 assertions; non-GIF multi-frame gating regression test) |
| `php vendor/bin/phpunit tests/Helpers/GifInfoTest.php` | OK (20 tests, incl. 7 new allFramesIdentical tests; identical-acceptance tests also green in Gd/GraphicsMagick/Gmagick/Imagick/ImageMagick/FFMpeg/Vips/Ewww suites) |
| `phpcs src/Helpers/GifInfo.php tests/Helpers/GifInfoTest.php` | Clean |
| `phpcs src/Convert/Converters/Vips.php` | Clean |
| PHP 5.6 syntax lint (`src/Helpers/GifInfo.php`, `tests/Helpers/GifInfoTest.php`, `src/Convert/Converters/Vips.php`, `tests/Convert/Converters/VipsTest.php`, `tests/Convert/Exposers/VipsExposer.php`) | No syntax errors |
| `composer phpcs-all` | Clean (no output) |

## Current state / limitations

- **Gd** supports GIF: static GIFs convert; animated GIFs fail unless `allow-animation-loss=true` (then first frame + warning).
- **Cwebp** supports GIF via `gif2webp`: static and animated GIFs convert (animation preserved, incl. `encoding=auto` and the new `encoding-mixed`).
- **Imagick** supports GIF: static GIFs convert; animated GIFs convert with animation preserved (coalesce + writeImages, verified on IM 7.1.1-43), failing clearly instead if a build writes a static result (unless `allow-animation-loss=true`).
- **ImageMagick (CLI)** supports GIF: static GIFs convert; animated GIFs are `-coalesce`d and preserved (verified on IM 7.1.1-43 CLI), with the same static-output post-check gate.
- **GraphicsMagick (CLI)** supports static GIFs; animated GIFs are gated by `allow-animation-loss` (its WebP encoder writes a single frame only — verified, no animated output possible).
- **FFMpeg (CLI)** supports GIF: static GIFs convert; animated GIFs get `-c:v libwebp_anim` and are preserved (verified on ffmpeg 7.1.6), with the same static-output post-check gate.
- **Gmagick (extension)** supports static GIFs; animated GIFs are gated by `allow-animation-loss` (GraphicsMagick's WebP encoder only writes a single frame). Previously animated GIFs produced GIF bytes in the .webp destination.
- **Vips (extension)** supports GIF: static GIFs convert; animated GIFs are loaded with all pages (`n=-1`, libvips >= 8.8) and preserved, with the same static-output post-check gate.
- **Ewww (cloud)** supports GIF: static and animated GIFs convert via the EWWW API (`webp=1`, paid key), animation preserved (verified manually with a real key), with an ANIM post-check gate.
- **Stack**: with `allow-animation-loss=true` and an animated GIF with non-identical frames, the stack makes a first pass with `allow-animation-loss` forced to false for every converter (including per-converter options), and only re-runs with it honoured when no converter preserved the animation. Without this, a static-only converter early in the stack would accept the loss immediately even though a later converter could preserve animation.
- **All converters**: GIFs whose frames are all identical (conservative byte-identity check in `GifInfo::allFramesIdentical()`; disposal restricted to 0/1; delays ignored) are accepted as static WebP without `allow-animation-loss` — the static result is visually equivalent. `allFramesIdentical()` guards `hash_init`/`hash_update`/`hash_final` with `function_exists()` (a host could block them via `disable_functions`) and reports "not identical" in that case.
- **Wpc (cloud)** rejects GIF outright: the cloud service is built on webp-convert and no released version of it supports GIF yet, so sending one would fail remotely. The gate sits in `Wpc::checkConvertability()` so the Stack falls through to another converter; it should be removed once the service adds GIF support (tracked in rosell-dk/webp-convert-cloud-service#16).
- Every other converter still rejects GIF (most simply don't handle it).
- Animated detection is based on image-descriptor count (>1 = animated), even if the GIF would only play once (no loop extension). This is intentional/safe-side for animation-loss detection.

## Remaining work (planned order)

1. Port to `image-convert` (adapted, with its own tests).

## Future: vips2 converter (jcupitt/vips 2.x, FFI)

Notes for when a converter based on the modern `jcupitt/vips` 2.x (FFI) library is created (probably the next feature after GIF support; see GitHub issue #376):

- Animated GIF support comes from libvips itself: load all pages (`n = -1`, needs libvips ≥ 8.8) and save with `webpsave`; keep the ANIM post-check and identical-frames handling from the `vips` converter.
- **Mixed encoding is available for free**: libvips' `webpsave` has a `mixed` boolean option (plus `kmin`/`kmax`) since libvips 8.13, and the FFI binding passes operation options through dynamically — so whenever the libvips at runtime is ≥ 8.13, `EncodingAutoTrait::isMixedEncodingActive()` can drive it by implementing `supportsMixedEncoding()` with a version check (exactly like the `vips` converter now does), with no binding-side work.
- Version detection: the FFI library exposes the libvips version string; gate `supportsMixedEncoding()` on ≥ 8.13 (with the trait falling back to the two-pass selection on older builds).

## Open questions

- Animated GIF with a static-only converter: settled for Gd as a convertability (`checkConvertability()`) failure via `SystemRequirementsNotMetException`, which `Stack` catches and falls through on. Keep this pattern for other static-only converters unless a case suggests otherwise.
- Cloud converters (Ewww/Wpc): how to detect animation loss remotely?
- Future idea (noted for later assessment, maintainer suggestion): a `discard-animation` option so users can intentionally drop animation and get a static first-frame WebP even with converters that could preserve it. Distinct from `allow-animation-loss` (which only accepts loss when preservation is not possible, after trying). Open questions if pursued: naming/interaction with `allow-animation-loss`, how Stack/converter selection should behave when discarding is requested, and per-converter implementation (first-frame loading, single-frame gif2webp/cwebp modes, etc.). Default would presumably be `false`.
- `gif` in docs everywhere `jpeg`/`png` are mentioned? (option plumbing done; docs pending)
- Separate "supports animated GIF" capability signal for converter metadata/UI?
- Remaining gif2webp flags (`-min_size`, `-kmin`/`-kmax`, `-f` filter strength, `-mt`): currently only via `gif2webp-command-line-options`; promote to general/unique options if demand appears?

## Commit log (this branch)

| Commit | Subject |
| --- | --- |
| `a23a609` | Add animated GIF detection helper |
| `ef4b12e` | Accept GIF as a source image type |
| `54d7ecc` | GIF support (issue #73) — analysis / implementation starting point |
| `8183438` | Track GIF support progress |
| `893fe3a` | Add allow-animation-loss option and gif option plumbing |
| `6c0232e` | Add GIF support to the Gd converter |
| `44a9673` | Add bundled gif2webp 1.6.0 binaries |
| `563249b` | Add gif2webp support to the Cwebp converter |
| `4a354e2` | Add GIF support to the Imagick converter |
| `839e5cf` | Add GIF support to the ImageMagick converter |
| `5148ef9` | Add GIF support to the GraphicsMagick converter |
| `71b299e` | Add GIF support to the FFMpeg converter |
| `41931ef` | Name ImageMagick animated WebP prerequisites in failure messages |
| `1086317` | Name Imagick animated WebP prerequisites in failure messages |
| `0962d1d` | Add GIF support to the Gmagick converter |
| `80ea6d6` | Add GIF support to the Vips converter |
| `ade570b` | Add GIF support to the Ewww converter |
| `919426c` | Accept identical-frame GIFs as static WebP (GifInfo::allFramesIdentical() heuristic; gates + post-checks in all converters) |
| — (uncommitted) | Guard hash_* functions in GifInfo::allFramesIdentical() against disable_functions hosts (report "not identical") |
| `6793a1a` | Guard hash_* functions in GifInfo::allFramesIdentical() against disable_functions hosts |
| `a102f99` | Reject GIF in the Wpc converter until the cloud service supports it (rosell-dk/webp-convert-cloud-service#16) |
| `ec05bf4` | Stack: two-pass animated GIF handling (preserve-first pass with allow-animation-loss forced off, loss-accepting second pass only if preservation is unachievable in the whole stack) |
| — (uncommitted) | Docs/metadata: GIF announcement + support matrix in README, new docs/v2.0/gif-support.md, composer.json description/keywords, changelog ## Upcoming, converting introduction GIF mentions; also rename `encoding-mixed` to `encoding-auto-mixed` (default `true`, only affects `encoding: auto` for GIFs; explicit lossy/lossless never overridden) |
| `d8d4f03` | Generalize mixed encoding into EncodingAutoTrait (`supportsMixedEncoding()` opt-in, default `false`; Cwebp migrated); add mixed support to Vips converter (libvips ≥ 8.13, two-pass bypass only then); document ImageMagick animation options situation in-code; note vips2 mixed findings in tracking doc Future section |
| `ecd2a48` | Add general `kmin`/`kmax` animation options (null default = converter native; cwebp gif2webp flags, vips webpsave options with ≥8.13 fallback stripping); audit loop-compatibility (cwebp-only) and other animation options per converter in gif-support.md |
| `6b7d8bf` | Drop the general `loop-compatibility` option (obsolete pre-M62 Chrome/old Firefox workaround; makes loop counts wrong for modern browsers, gif2webp-only) — still reachable via `gif2webp-command-line-options` |
| `d6190dd` | Audit Imagick extension + FFMpeg for mixed/kmin/kmax/min_size: both unsupported (Imagick shares the IM coder; FFmpeg libwebp_anim exposes only lossless/preset/cr_threshold/cr_size/quality) — documented in-code (Imagick.php) and in gif-support.md audit notes |
| — (uncommitted) | kmin/kmax defaults owned by webp-convert (encoding-dependent, mirroring libwebp: lossless 9/17, lossy/mixed 3/5) via EncodingAutoTrait helpers, instead of converter-native defaults — consistent keyframe policy across cwebp/vips; kmax special values smoothed to one webp-convert semantics (0 = keyframe insertion disabled, 1 = every frame keyframe, in both gif2webp and libvips/libwebp — libvips' doc text saying otherwise is stale) |
| `11003d7` | Fix malformed NETSCAPE loop parsing and clean up CI |
| `414f46f` | Disable mixed encoding when libvips version is unknown |
| — (uncommitted) | Review follow-up: Imagick multi-frame preservation gated to GIF sources (non-GIF multi-frame sources keep single-image path) + regression test |
