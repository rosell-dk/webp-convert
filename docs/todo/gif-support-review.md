# GIF support review (issue #73)

- Branch: `gif-support`
- Reviewed commit: `fc43834`
- Review date: 2026-12-27
- Status: working notes for resolving findings before opening a PR/draft PR

Note: this file is a working note and should not be shipped in the final PR.

## Verdict

The GIF implementation is well covered and thoughtfully integrated: GIF input
validation, option plumbing (`gif` option block, quality default 85),
`encoding-auto-mixed`, `allow-animation-loss`, `kmin`/`kmax`, binary discovery,
and the converter stack behavior are all tested.

Do not merge yet. Resolve the findings below first, then open a draft PR so the
remaining discussion can happen inline on the PR.

## Findings to resolve before merge

### 1. CI workflow contains temporary debug changes

**Status: resolved in working tree**

- `.github/workflows/ci.yml` matrix restored to `[7.4, 8.5]` with the original
  `os` list and excludes.
- `gmagick` removed from the shared `setup-php` extension list so it no longer
  conflicts with `imagick`; the three new Verify steps were kept.
- The temporary PHP 7.2 `php-cs-fixer` removal was reverted.
- Gmagick coverage remains in the Docker `test-gmagick` service; a dedicated CI
  job can be added separately if desired.

Original findings:

File: `.github/workflows/ci.yml`

- The PHP matrix was changed from `[7.4, 8.5]` to only `[7.2]`. Commits such as
  `test ci on 7.2` and `php 7.2 fix for ci action` indicate this was temporary
  debugging rather than an intentional support-matrix change.
- The PHP 7.2 workaround removes `php-cs-fixer` and downgrades PHPUnit, and
  PHPStan is skipped on PHP 7.2.
- CI installs both `gmagick` and `imagick`, while `release.yml` explicitly omits
  `gmagick` because it cannot coexist with `imagick` in the setup. Earlier
  branch commits also note that adding `gmagick` to the shared extension list
  does not work. Split `gmagick` into a separate job or remove it from the shared
  extension list.
- Restore the normal PHP matrix (`[7.4, 8.5]` or the intended supported matrix)
  and remove debug-only setup steps before merging.

### 2. Working notes are committed to the branch

Files:

- `docs/todo/gif-support.md`
- `docs/todo/gif-support-progress.md`

These are internal planning/progress notes (~500 lines), and
`docs/todo/gif-support.md` still says GIF support is "not implemented yet",
which is misleading. Remove them from the branch or move/update them so they do
not ship as user documentation. This includes the current review note before
the final merge.

### 3. Malformed GIF edge case in NETSCAPE loop parsing

**Status: resolved in working tree**

- `GifInfo::readNetscapeLoopCount()` now returns `null` immediately when the
  loop sub-block size is `0`.
- Added a failing regression test for an empty NETSCAPE loop sub-block, plus
  focused tests for other untested `getLoopCount` branches (wrong-sized
  sub-block, non-1 marker, finite loop count, other application extensions,
  empty application extension) and `getLoopCount` / `allFramesIdentical`
  malformed-input error paths.
- `GifInfoTest` now has 30 tests, all green; phpcs and PHP 5.6 syntax lint are
  clean.

Original findings:

File: `src/Helpers/GifInfo.php` (`readNetscapeLoopCount()`, around lines 355-359)

If the loop sub-block size is `0`, the `$size !== 3` branch calls
`skipBytes($handle, 0)` and then `skipSubBlocks($handle)`. The zero byte is
already the sub-block terminator, so `skipSubBlocks()` starts reading the next
GIF block as a sub-block. This causes a misparse or a spurious "Malformed GIF"
error.

Fix direction:

- Return `null` immediately when `$size === 0`.
- Only skip data and remaining sub-blocks when `$size > 0`.
- Add a regression test using a malformed/truncated NETSCAPE extension with a
  zero-length loop sub-block.

### 4. Vips unknown-version mixed encoding fallback is lossy-only

**Status: resolved in working tree**

- `Vips::supportsMixedEncoding()` now returns `false` when the libvips
  version is unknown, so `encoding=auto` keeps its normal two-pass
  lossy/lossless selection instead of attempting a single mixed pass.
- Added a regression test covering the unknown-version path:
  `supportsMixedEncoding()` and `isMixedEncodingActive()` are false and the
  webpsave parameters contain neither `mixed` nor `kmin`/`kmax`.
  `VipsExposer` now exposes `isMixedEncodingActive()`.
- `VipsTest` passes (16 tests, 61 assertions); PHP 5.6 syntax lint is clean.

Original findings:

File: `src/Convert/Converters/Vips.php` (around lines 54-58, 190-195, 270-330)

`supportsMixedEncoding()` returns `true` when the libvips version is `unknown`.
`createParamsForVipsWebPSave()` then sets `mixed = true` and `lossless = false`.
If the runtime actually does not support `mixed`, `webpsave()` catches the
unsupported option, removes `mixed`, and retries. The retry still has
`lossless = false`, while `EncodingAutoTrait` has already bypassed the normal
two-pass lossy/lossless selection because it thought mixed encoding was active.

The result is a lossy-only conversion for `encoding=auto`, rather than a true
auto fallback.

Fix direction:

- Do not report mixed support for an unknown libvips version; return `false`
  and let the normal two-pass auto selection run, or
- When an unsupported `mixed` option is stripped, explicitly fall back to the
  lossy/lossless selection or clearly handle and log the degraded behavior.
- Add a test covering unknown version / unsupported `mixed` behavior.

### 5. Imagick multi-frame path also applies to non-GIF sources

**Status: resolved in working tree**

- Extracted `Imagick::isMultiFrameGifSource()` and gated the animation path
  on both `$numberOfImages > 1` and `getMimeTypeOfSource() === 'image/gif'`.
  Multi-frame non-GIF sources take the previous single-image `getImageBlob()`
  path again.
- The gate uses the source MIME type rather than `isAnimatedGifSource()`, so
  a malformed multi-frame GIF that `GifInfo` cannot inspect still goes through
  the animation-preservation/post-check path instead of silently dropping
  animation.
- Added `ImagickExposer` and a regression test (verified red before the fix):
  PNG with multiple images returns false; GIF returns true only with more than
  one image. `ImagickTest` passes (9 tests, 38 assertions); phpcs and PHP 5.6
  syntax lint are clean for the changed files.

Original findings:

File: `src/Convert/Converters/Imagick.php` (around lines 228-233, 253)

The condition is only `$numberOfImages > 1`, while the comments and surrounding
logic describe animated GIFs. A multi-frame/APNG PNG (accepted by input
validation) now enters the animation-preservation flow. If ImageMagick writes a
static result, the converter can throw the GIF/animation-loss error path unless
`allow-animation-loss` is enabled, whereas it previously took the static
`getImageBlob()` path.

Fix direction:

- Gate the branch on `isAnimatedGifSource()` if this feature is intended to be
  GIF-only, or
- Explicitly decide and document that multi-frame PNG/APNG preservation is in
  scope, update messages accordingly, and add coverage for that case.

## Verification already performed

Docker test runs:

- Main test image: 274 tests, 759 assertions, 8 skipped, 1 risky.
- Gmagick test image: 274 tests, 712 assertions, 19 skipped, 1 risky.

Other checks:

- `vendor/bin/phpcs --standard=phpcs-ruleset.xml src --report=full`: clean.
- PHP 5.6 syntax lint of `src/` and `tests/`: no syntax errors.
- PHP 5.6 was syntax-linted only, not runtime-tested.
- Local PHP 8.4 PHPStan reported existing/version-related noise; no
  branch-specific failure established. Re-run on the intended CI matrix.

Coverage gaps to address while working through the findings:

- No fully combined environment with all converter extensions/binaries tested
  together.
- CI changes need to be restored and verified on the normal matrix.
- Add focused regression tests for the GifInfo, Vips, and Imagick cases above.

## Suggested order of work

1. Restore/clean `.github/workflows/ci.yml` and decide the gmagick job setup.
2. Fix `GifInfo::readNetscapeLoopCount()` and add regression test.
3. Fix Vips unknown-version/mixed fallback and add regression test.
4. Decide and implement Imagick non-GIF multi-frame gating/handling.
5. Remove/relocate working notes (`docs/todo/`) before opening/finishing the PR.
6. Re-run focused tests, full test suite, phpcs, and CI matrix; open a draft PR.
