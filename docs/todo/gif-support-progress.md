# GIF support (issue #73) — implementation progress

> Tracking document for the `gif-support` branch. Intended to help review and to draft the PR description.
> Analysis/plan: [`gif-support.md`](./gif-support.md) (untracked, by Big Pickle).
> Issue: https://github.com/rosell-dk/webp-convert/issues/73

## Scope / decisions

- Implement GIF support in **webp-convert only** on this branch.
- Port to `image-convert` later, once the feature is ready here (separate change, adapted to that repo's conventions).
- Animated GIFs must not silently lose animation. Converters that cannot preserve animation should fail clearly (so `Stack` can fall back), unless a new `allow-animation-loss` option (default `false`) is set. *Option not implemented yet — see Remaining work.*
- Must-have: `gif2webp` path for the Cwebp converter (animated GIF → animated WebP). *Not implemented yet.*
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

## Verification so far

| Check | Result |
| --- | --- |
| `php vendor/bin/phpunit tests/Helpers/GifInfoTest.php` | OK (8 tests) |
| `php vendor/bin/phpunit tests/Helpers/InputValidatorTest.php` | OK (8 tests) |
| `php vendor/bin/phpunit tests/Helpers` | OK (54 tests) |
| `php vendor/bin/phpunit tests/Php56CompatibilityTest.php` | OK |
| `composer phpcs-all` | Clean (no output) |

## Current state / limitations

- GIF passes input validation, but **no converter supports it yet** — conversion will fail.
- `GifInfo::isAnimated()` exists but is **not wired into any converter or option** yet.
- Animated detection is based on image-descriptor count (>1 = animated), even if the GIF would only play once (no loop extension). This is intentional/safe-side for animation-loss detection.

## Remaining work (planned order)

1. Option contract: add `allow-animation-loss` (boolean, default `false`) in `OptionsTrait`, plus `gif` source-option plumbing (`gif` block alongside `jpeg`/`png`). Document in `docs/v2.0/converting/options.md`.
2. Gd converter: `imagecreatefromgif()` support; animated GIF fails unless `allow-animation-loss=true` (then first frame + warning).
3. Cwebp converter: `gif2webp` discovery/invocation for GIF sources; clear failure when unavailable; map/ignore unsupported `cwebp` options.
4. Imagick extension: animation-preserving path (coalesce/writeImages) if verified; otherwise gate with `allow-animation-loss`.
5. CLI converters (ImageMagick, GraphicsMagick, ImagickBinary, GmagickBinary, FFMpeg): verify animated WebP output; gate otherwise.
6. Vips / Ewww / Wpc: verify capability; support static GIF where possible, gate animated otherwise.
7. Docs/metadata: `README.md`, `composer.json`, converting docs, `changelog.md` (`## Upcoming`).
8. Port to `image-convert` (adapted, with its own tests).

## Open questions

- Bundle `gif2webp` binaries (like `cwebp`) or system/discovered only initially?
- `allow-animation-loss` default: proposed `false` (safe).
- Animated GIF with a static-only converter: convertability failure vs operationality failure? (Prefer a clear failure that lets `Stack` continue.)
- Cloud converters (Ewww/Wpc): how to detect animation loss remotely?
- `gif` as a first-class source option block everywhere `jpeg`/`png` are mentioned?
- Separate "supports animated GIF" capability signal for converter metadata/UI?

## Commit log (this branch)

| Commit | Subject |
| --- | --- |
| `a23a609` | Add animated GIF detection helper |
| `ef4b12e` | Accept GIF as a source image type |
