# GIF support

WebP Convert can now convert GIF images to WebP — including **animated** GIFs,
which become animated WebP files. This document explains what that means, the
one new way a conversion can fail because of GIF, and which converters preserve
animation.

## The short version

- GIF is accepted wherever JPEG and PNG are: as a source for
  `WebPConvert::convert()`, the `serveConverted()` pipeline, and every
  converter.
- **Animation is never lost silently.** The library always tries to preserve
  animation first. Animation is only dropped when preservation is not
  possible — and even then only if you opted in (see below).
- Static GIFs convert to static WebP as you would expect.

## The new failure mode: "animation cannot be preserved"

GIF introduces a genuinely new outcome: a converter may be perfectly capable of
converting the image, yet unable to preserve its animation (for example the Gd
extension only ever loads the first frame). To avoid silently turning an
animated GIF into a still image, such conversions **fail** by default:

- When you call a single converter directly, it fails with a
  `ConversionFailedException` (usually a
  `SystemRequirementsNotMetException`) explaining that animation would be lost
  and how to allow it.
- When you use the default converter stack, the stack simply moves on to the
  next converter — a converter that can preserve animation gets its chance
  before any animation loss is accepted.

Note that `gd` can never preserve animation, and many systems may only have
`gd` operational. On such a system, animated GIFs will fail by default (unless
`allow-animation-loss` is set): handle conversion failures in your code, and
do not assume every system can preserve animation. Before GIF support, GIF
inputs simply threw as unsupported; now failure is selective — static GIFs
convert, animated ones only where preservation is possible.

### `allow-animation-loss` (default: `false`)

Set this option to `true` to accept a static WebP (first frame) when animation
cannot be preserved:

```php
WebPConvert::convert($source, $destination, [
    'allow-animation-loss' => true,
]);
```

The meaning is deliberately narrow: *"try to preserve the animation first;
accept the loss only when preservation is not possible."* It is not a request
to discard animation. When the stack is used, it makes a first pass with
preservation required for every converter, and only accepts animation loss on
a second pass after every converter in the stack has failed to preserve it.
A warning is logged whenever animation loss is accepted.

### GIFs with identical frames

If every frame of an animated GIF is identical, a static WebP is visually
equivalent to the animation, so it is accepted as static **without** needing
`allow-animation-loss`. This is detected conservatively (identical frame data,
palettes and compositing settings; GIFs that merely *look* identical after
recompression are treated as animated, which is the safe side).

## Animated GIF support per converter

The authoritative per-converter matrix lives in the
[README](https://github.com/rosell-dk/webp-convert/blob/master/README.md#animated-gif-support-per-converter).
In short: `cwebp`, `vips`, `imagick`, `imagemagick`, `ffmpeg` (with the right
build) and `ewww` preserve animation; `gd`, `gmagick` and `graphicsmagick`
are static-only and gated by `allow-animation-loss`; `wpc` rejects GIF until
the cloud service gains support.

When a preserving converter's build turns out to be too old (for example it
writes the frames as separate files, or writes a static WebP despite being
asked for animation), the converter fails with a message naming the
prerequisite version — rather than returning a static result — so the stack
can try the next converter.

## GIF-specific options

Besides the general options, GIF sources have their own option block, mirroring
`jpeg` and `png`, plus a few GIF-specific ones:

- `gif` — source-specific options for GIFs (e.g. `['gif' => ['quality' => 85]]`).
  Quality defaults to 85, like PNG.
- `encoding-auto-mixed` (default `true`) — when `encoding` is `auto`, use
  per-frame mixed encoding in a single run (gif2webp's `-mixed` mode, or
  libvips webpsave's `mixed` option with libvips ≥ 8.13) instead of
  converting to both and picking the smallest. Only applies to
  `encoding: auto` for GIF sources, and only with converters that support
  mixed encoding (`cwebp`, and `vips` on recent libvips); explicit `lossy`
  and `lossless` are never affected.
- `loop-compatibility` — use gif2webp's `-loop_compatibility` flag (loop the
  animation backwards and forwards). Only applies to GIF sources converted
  with `cwebp`.
- `gif2webp-command-line-options` — extra command line options passed to the
  `gif2webp` binary. Separate from `command-line-options`, which remains
  cwebp-only (gif2webp rejects unknown cwebp flags).

The `cwebp` converter uses `gif2webp` for GIF sources; gif2webp binaries are
bundled and extraction/discovery works like cwebp (including the
`WEBPCONVERT_GIF2WEBP_PATH` constant to point at your own binary).
