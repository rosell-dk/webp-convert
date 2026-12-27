# WebP Convert

[![Latest Stable Version](https://img.shields.io/packagist/v/rosell-dk/webp-convert.svg)](https://packagist.org/packages/rosell-dk/webp-convert)
[![Minimum PHP Version](https://img.shields.io/packagist/dependency-v/rosell-dk/webp-convert/php.svg)](https://php.net)
[![Build Status](https://img.shields.io/github/actions/workflow/status/rosell-dk/webp-convert/ci.yml?logo=GitHub&style=flat-square)](https://github.com/rosell-dk/webp-convert/actions/workflows/ci.yml)
[![Coverage](https://img.shields.io/endpoint?url=https://webp-convert-coverage-report.littlebit.workers.dev/coverage-badge.json)](https://webp-convert-coverage-report.littlebit.workers.dev/coverage/)
[![Software License](https://img.shields.io/badge/license-MIT-brightgreen.svg)](https://github.com/rosell-dk/webp-convert/blob/master/LICENSE)
[![Monthly Downloads](http://poser.pugx.org/rosell-dk/webp-convert/d/monthly)](https://packagist.org/packages/rosell-dk/webp-convert)
[![Dependents](http://poser.pugx.org/rosell-dk/webp-convert/dependents)](https://packagist.org/packages/rosell-dk/webp-convert/dependents?order_by=downloads)

*Convert JPEG, PNG & GIF to WebP with PHP*

This library enables you to do webp conversion with PHP. It supports an abundance of methods for converting and automatically selects the most capable of these that is available on the system.

The library can convert using the following methods:
- *cwebp* (executing [cwebp](https://developers.google.com/speed/webp/docs/cwebp) binary using an `exec` call)
- *vips* (using [Vips PHP extension](https://github.com/libvips/php-vips-ext))
- *imagick* (using [Imagick PHP extension](https://github.com/Imagick/imagick))
- *gmagick* (using [Gmagick PHP extension](https://www.php.net/manual/en/book.gmagick.php))
- *imagemagick* (executing [imagemagick](https://imagemagick.org/index.php) binary using an `exec` call)
- *graphicsmagick* (executing [graphicsmagick](http://www.graphicsmagick.org/) binary using an `exec` call)
- *ffmpeg* (executing [ffmpeg](https://ffmpeg.org/) binary using an `exec` call)
- *wpc* (using [WebPConvert Cloud Service](https://github.com/rosell-dk/webp-convert-cloud-service/) - an open source webp converter for PHP - based on this library)
- *ewwww* (using the [ewww](https://ewww.io/plans/) cloud converter (1 USD startup and then free webp conversion))
- *gd* (using the [Gd PHP extension](https://www.php.net/manual/en/book.image.php))

In addition to converting, the library also has a method for *serving* converted images, and we have instructions here on how to set up a solution for automatically serving webp images to browsers that supports webp.

## New: GIF support (including animation)

WebP Convert can now convert GIF images — and **animated GIFs become animated WebP**, with animation (frames, delays, loop count) preserved.

Animation is never lost silently. If no converter can preserve it — note that *gd* never can, and many systems may only have *gd* available — the conversion **fails** by default, instead of quietly producing a first-frame still. Before this feature, GIFs always threw as unsupported; now failure is selective: static GIFs convert everywhere, animated ones only where preservation is possible. Handle the exception, or set `'allow-animation-loss' => true` to accept a static first frame when preservation is impossible (the stack still tries preserving first).

### Animated GIF support per converter

| Converter | Static GIF | Animated GIF |
| --- | --- | --- |
| `cwebp` | ✅ (via `cwebp`) | ✅ preserved (via `gif2webp`, bundled binaries included) |
| `vips` | ✅ | ✅ preserved (needs libvips ≥ 8.8, which can load all pages) |
| `imagick` | ✅ | ✅ preserved (needs a recent ImageMagick/WebP encoder; older builds are detected and reported) |
| `gmagick` | ✅ | ⚠️ static only — fails unless `allow-animation-loss` is true |
| `imagemagick` | ✅ | ✅ preserved (on sufficiently recent ImageMagick builds; older builds are detected and reported) |
| `graphicsmagick` | ✅ | ⚠️ static only — fails unless `allow-animation-loss` is true |
| `wpc` | ❌ rejected for now | ❌ rejected for now (the cloud service itself must gain GIF support first) |
| `ffmpeg` | ✅ | ✅ preserved when the ffmpeg build has the `libwebp_anim` encoder (ffmpeg ≥ 2.7 built with `--enable-libwebp`); builds without it are detected and reported |
| `ewww` | ✅ | ✅ preserved by the EWWW service (paid API key required for GIF) |
| `gd` | ✅ | ⚠️ static only — fails unless `allow-animation-loss` is true |

When a preserving converter's build turns out to be too old (for example it writes the frames as separate files, or writes a static WebP despite being asked for animation), the converter fails with a message naming the prerequisite version — rather than returning a static result — so the stack can try the next converter.

See [docs/v2.0/gif-support.md](https://github.com/rosell-dk/webp-convert/blob/master/docs/v2.0/gif-support.md) for details.

## Installation
Require the library with *Composer*, like this:

```text
composer require rosell-dk/webp-convert
```

## Converting images
Here is a minimal example of converting using the *WebPConvert::convert* method:

```php
// Initialise your autoloader (this example is using Composer)
require 'vendor/autoload.php';

use WebPConvert\WebPConvert;

$source = __DIR__ . '/logo.jpg';
$destination = $source . '.webp';
$options = [];
WebPConvert::convert($source, $destination, $options);
```

The *WebPConvert::convert* method comes with a bunch of options. The following introduction is a *must-read*:
[docs/v2.0/converting/introduction-for-converting.md](https://github.com/rosell-dk/webp-convert/blob/master/docs/v2.0/converting/introduction-for-converting.md).

If you are migrating from 1.3.9, [read this](https://github.com/rosell-dk/webp-convert/blob/master/docs/v2.0/migrating-to-2.0.md)

## Serving converted images
The *WebPConvert::serveConverted* method tries to serve a converted image. If there already is an image at the destination, it will take that, unless the original is newer or smaller. If the method cannot serve a converted image, it will serve original image, a 404, or whatever the 'fail' option is set to. It also adds *X-WebP-Convert-Log* headers, which provides insight into what happened.

Example (version 2.0):
```php
require 'vendor/autoload.php';
use WebPConvert\WebPConvert;

$source = __DIR__ . '/logo.jpg';
$destination = $source . '.webp';

WebPConvert::serveConverted($source, $destination, [
    'fail' => 'original',     // If failure, serve the original image (source). Other options include 'throw', '404' and 'report'
    //'show-report' => true,  // Generates a report instead of serving an image

    'serve-image' => [
        'headers' => [
            'cache-control' => true,
            'vary-accept' => true,
            // other headers can be toggled...
        ],
        'cache-control-header' => 'max-age=2',
    ],

    'convert' => [
        // all convert option can be entered here (ie "quality")
    ],
]);
```

The following introduction is a *must-read* (for 2.0):
[docs/v2.0/serving/introduction-for-serving.md](https://github.com/rosell-dk/webp-convert/blob/master/docs/v2.0/serving/introduction-for-serving.md).

The old introduction (for 1.3.9) is available here: [docs/v1.3/serving/convert-and-serve.md](https://github.com/rosell-dk/webp-convert/blob/master/docs/v1.3/serving/convert-and-serve.md)


## WebP on demand
The library can be used to create a *WebP On Demand* solution, which automatically serves WebP images instead of jpeg/pngs for browsers that supports WebP. To set this up, follow what's described  [in this tutorial (not updated for 2.0 yet)](https://github.com/rosell-dk/webp-convert/blob/master/docs/v1.3/webp-on-demand/webp-on-demand.md).


## Projects using WebP Convert

There are [many projects using WebP Convert](https://packagist.org/packages/rosell-dk/webp-convert/dependents?order_by=downloads). Here are some of the more notable ones:

### CMS / platform integrations

- WordPress: [WebP Express](https://wordpress.org/plugins/webp-express/)
- Magento 2: [Yireo WebP2](https://github.com/yireo/Yireo_Webp2), [Swissup WebP](https://github.com/swissup/module-webp), [Landofcoder WebP2](https://github.com/landofcoder/module-magento-2-webp2)
- Shopware 6: [Yireo WebP](https://github.com/yireo-shopware6/shopware6-webp)
- Contao: [contao-webp-bundle](https://github.com/postyou/contao-webp-bundle)
- October CMS: [ResponsiveImages](https://github.com/OFFLINE-GmbH/oc-responsive-images-plugin/)
- Kirby: [kirby-webp](https://github.com/MRFD/kirby-webp)
- SilverStripe: [WebP Substitution](https://github.com/Quinn-Interactive/silverstripe-webp-substitution)
- Drupal 10/11: [WebP Image Converter](https://www.drupal.org/project/image_webp_converter)
- Drupal 7: [WebP Drupal 7](https://github.com/HDDen/Webp-Drupal-7)

### Other projects using WebP Convert

- [webp-convert-cloud-service](https://github.com/rosell-dk/webp-convert-cloud-service): A cloud service based on WebPConvert
- [webp-convert-concat](https://github.com/rosell-dk/webp-convert-concat): The webp-convert library and its dependents as a single PHP file (or two)
- [sourcebroker/webp](https://github.com/sourcebroker/webp): WebP conversion scenarios for TYPO3/Deployer workflows

## Supporting WebP Convert

You can support my work on this repo by [buying me a Coffee](https://ko-fi.com/rosell). (I've cut down on my coffeine intake, but still enjoy drinking symbolic coffee!)

## New 2.10.0:
- The Gd converter now supports lossless and automatic lossless/lossy encoding on PHP 8.1+ runtimes with `IMG_WEBP_LOSSLESS` available (#370)
- Added the [auto-limit-headroom](https://github.com/rosell-dk/webp-convert/blob/master/docs/v2.0/converting/options.md#auto-limit-headroom) option, which is a fine-tuning option for auto-limit (#289). It defaults to 0 percent so the strict auto-limit behavior is unchanged; I plan to tune the default in 3.0.0.
- Added `allow-lossy-fallback` option which controls what happens when a runtime that cannot produce lossless is requested to do so. Default is to fall back to lossy. Most relevant for Gd which only has lossless capability in recent builds

## New in 2.9.0:
- When exec() is unavailable, alternatives are now tried (emulations with proc_open(), passthru() etc). Using [this library](https://github.com/rosell-dk/exec-with-fallback) to do it.
- Gd is now marked as not operational when the needed functions for converting palette images to RGB is missing. Rationale: A half-working converter causes more trouble than one that is marked as not operational
- Improved CI tests. It is now tested on Windows, Mac and with deactivated functions (such as when exec() is disabled)
- And more (view closed issues [here](https://github.com/rosell-dk/webp-convert/milestone/25?closed=1))

## New in 2.8.0:
- Converter option definitions are now accessible along with suggested UI and helptexts. This allows one to auto-generate a frontend based on conversion options. The feature is already in use in the [webp-convert file manager](https://github.com/rosell-dk/webp-convert-filemanager), which is used in WebP Express. New method: `WebPConvert::getConverterOptionDefinitions()`
- The part of the log that displays the options are made more readable. It also now warns about deprecated options.
- Bumped image-mime-type guesser library to 0.4. This version is able to dectect more mime types by sniffing the first couple of bytes.
- And more (view closed issues [here](https://github.com/rosell-dk/webp-convert/milestone/23?closed=1))

## New in 2.7.0:
- ImageMagick now supports the "near-lossless" option (provided Imagick >= 7.0.10-54) [#299](https://github.com/rosell-dk/webp-convert/issues/299)
- Added "try-common-system-paths" option for ImageMagick (default: true). So ImageMagick will now peek for "convert" in common system paths [#293](https://github.com/rosell-dk/webp-convert/issues/293)
- Fixed memory leak in Gd on very old versions of PHP [#264](https://github.com/rosell-dk/webp-convert/issues/264)
- And more (view closed issues [here](https://github.com/rosell-dk/webp-convert/milestone/24?closed=1))

## New in 2.6.0:
- Introduced [auto-limit](https://github.com/rosell-dk/webp-convert/blob/master/docs/v2.0/converting/options.md#auto-limit) option which replaces setting "quality" to "auto" [#281](https://github.com/rosell-dk/webp-convert/issues/281)
- Added "sharp-yuv" option and made it default on. [Its great](https://www.ctrl.blog/entry/webp-sharp-yuv.html), use it! Works in most converters (works in cwebp, vips, imagemagick, graphicsmagick, imagick and gmagick) [#267](https://github.com/rosell-dk/webp-convert/issues/267), [#280](https://github.com/rosell-dk/webp-convert/issues/280), [#284](https://github.com/rosell-dk/webp-convert/issues/284)
- Bumped cwebp binaries to 1.2.0 [#273](https://github.com/rosell-dk/webp-convert/issues/273)
- vips now supports "method" option and "preset" option.
- graphicsmagick now supports "auto-filter" potion
- vips, imagick, imagemagick, graphicsmagick and gmagick now supports "preset" option [#275](https://github.com/rosell-dk/webp-convert/issues/275)
- cwebp now only validates hash of supplied precompiled binaries when necessary. This cuts down conversion time. [#287](https://github.com/rosell-dk/webp-convert/issues/287)
- Added [new option](https://github.com/rosell-dk/webp-convert/blob/master/docs/v2.0/converting/options.md#cwebp-skip-these-precompiled-binaries) to cwebp for skipping precompiled binaries that are known not to work on current system. This will cut down on conversion time. [#288](https://github.com/rosell-dk/webp-convert/issues/288)
- And more (view closed issues [here](https://github.com/rosell-dk/webp-convert/milestone/22?closed=1))
