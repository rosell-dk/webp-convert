# Changelog

Releases of webp-convert, newest release first

## Upcoming

- The *graphicsmagick* converter now verifies that a discovered `gm` executable identifies as GraphicsMagick before using it, and caches the selected path. It can also search common system locations with the new `try-common-system-paths` option (enabled by default) (#381).

- The *imagemagick* converter now finds ImageMagick 7 installations: it prefers the `magick` command (invoked with the `convert` subcommand it requires) and verifies that any candidate binary actually identifies as ImageMagick before using it. Previously it only looked for the legacy `convert` command and, on Windows, always found the unrelated filesystem tool `C:\Windows\System32\convert.exe` — so ImageMagick could be reported as not installed even when it was (#377). JPEG quality detection likewise now tries `magick identify` before bare `identify` (#377).

- **GIF support is here!** WebP Convert can now convert GIF images, and animated GIFs become animated WebP files with their animation preserved. GIFs are accepted wherever JPEGs and PNGs are, and there is a `gif` option block (like `jpeg`/`png`, quality defaults to 85) plus GIF-specific options for the *cwebp* converter (`encoding-auto-mixed`, `kmin`/`kmax` keyframe intervals and `gif2webp-command-line-options`, using the now-bundled `gif2webp` binary). Animation is never lost silently: if no available converter can preserve it — for example on systems where only the *gd* converter is operational, as *gd* can only produce a static first frame — the conversion fails by default with a clear message, so your code should handle conversion failures when working with animated GIFs; set the new `allow-animation-loss` option to `true` to accept a static first frame in that case instead (the converter stack still tries every converter for preservation first). Most converters preserve animation (*cwebp* via `gif2webp`, *vips*, *imagick*, *imagemagick*, *ffmpeg* with a suitable build, and *ewww*); *gd*, *gmagick* and *graphicsmagick* are static-only, and the *wpc* converter rejects GIF until the cloud service gains support. See the new [GIF support](https://github.com/rosell-dk/webp-convert/blob/master/docs/v2.0/gif-support.md) document and the support matrix in the README (#73).

## [2.10.4](https://github.com/rosell-dk/webp-convert/releases/tag/2.10.4) (2026-12-23)

- Encoding auto no longer crashes on hosts that disable `getmypid()` (Kinsta does). The function was only used to make the temporary lossy/lossless file names unique, so it is now called only when available, falling back to the uniqueness that `uniqid()` already provides (#375). Thanks to the WebP Express user who reported it on the WordPress support forum (@sergeymirza2md).

## [2.10.3](https://github.com/rosell-dk/webp-convert/releases/tag/2.10.3) (2026-12-23)

- The Wpc and Ewww converters no longer disable TLS certificate verification when sending requests to their APIs. An attacker with an on-path network position could otherwise present any certificate, capture the api key and the images being converted, and return forged conversion results (#374). Reported through VulnCheck by an external security researcher.

## [2.10.2](https://github.com/rosell-dk/webp-convert/releases/tag/2.10.2) (2026-12-23)
Nothing new (mistake release)

## [2.10.1](https://github.com/rosell-dk/webp-convert/releases/tag/2.10.1) (2026-12-20)

- Restored the pre-2.10.0 behavior for Gd when lossless WebP is requested on a runtime without lossless support: it now falls back to lossy and logs a warning by default. Set the new `allow-lossy-fallback` option to `false` to fail with an error instead (#373)
- The conversion log no longer explains iTXt warnings that are not harmless. Only the known libpng compression warnings are explained, so warnings such as `iTXt: CRC error` are not followed by "nothing to worry about" (#372)

## [2.10.0](https://github.com/rosell-dk/webp-convert/releases/tag/2.10.0) (2026-12-17)

- **New option!**: Added the `auto-limit-headroom` option, which keeps JPEG auto-limits between the detected source quality and the requested quality. It defaults to 0 percent, preserving the strict auto-limit behavior (#289)
- **Gd now supports lossless!**: The Gd converter now supports lossless and automatic lossless/lossy encoding on PHP 8.1+ runtimes with `IMG_WEBP_LOSSLESS` available (#370)
- Bugfix: Avoided false alpha-channel loss warnings on PHP 7+ when GD reports a legacy-compatible version string (#238)

## [2.9.9](https://github.com/rosell-dk/webp-convert/releases/tag/2.9.9) (2026-12-16)

**Fixes**
- Fixed jpeg quality detection on Windows systems with imagick binary available (#338). Thanks to @mihail-minkov for reporting
- Better error message when the Gd encoding fails (#342). Thanks to @sunilit42 for reporting
- The Gd converter now handles load failures properly (#343). This especially bit frameworks that turn PHP warnings into exceptions (Magento 2 does). Thanks to @shyopat for reporting
- The conversion log now explains harmless libpng iTXt warnings (#344). Thanks to @Wangmafei for reporting.
- Prevent a PHP fatal in the Gd converter for images exceeding WebP's 16383 x 16383 pixel limit (#369)

## [2.9.8](https://github.com/rosell-dk/webp-convert/releases/tag/2.9.8) (2026-12-14)

This patch release makes the bundled cwebp converter self-healing when the executable bit is lost in distribution.

**Fixes**
- Self-heal non-executable bundled binaries (#368) — before executing a supplied cwebp binary, the converter now checks is_executable() and, if the exec bit was lost (Composer zip extraction, copies made on Windows, FTP uploads), repairs it with a best-effort chmod to 0755. A clear warning is logged if it cannot be repaired. This prevents "Permission denied" (return code 126) failures, which became fatal in 2.9.7 because the older fallback binaries were removed. Regression tests strip the exec bit and verify that conversion still succeeds.

## [2.9.7](https://github.com/rosell-dk/webp-convert/releases/tag/2.9.7) (2026-12-14)

This patch release replaces the bundled cwebp binaries with non-vulnerable 1.6.0 builds, fixes a PHP 5.6 parse error in the WPC converter, hardens the require-public-ip option, and fixes race conditions in destination-folder creation and encoding-auto temp files.

**Note**
The old 0.6–1.2 fallbacks and the FreeBSD/Solaris binaries were removed and are not replaced by 1.6.0 builds. On those platforms the converter falls back to a system cwebp. The skip-these-precompiled-binaries docs were updated to the new filenames.

**Fixes**
- Replaced all bundled binaries with cwebp 1.6.0, removing builds affected by CVE-2023-4863 and CVE-2023-1999 (#367). Thanks to wynot for posting the issue on the webp-express plugin support page
- PHP 5.6 compatibility (#364) — removed scalar parameter/return type declarations from the WPC require-public-ip helpers, which caused a parse error when loading WPC on PHP 5.6. Added a PHP 5.6 syntax regression test.
- Warning logger cleanup (#354, PR #355) — the warning logger is now deactivated in a finally block, so it is restored even when a conversion throws. Thanks @GityaMan.
- Destination folder race condition (#328) — a failed mkdir() is re-checked with is_dir(), so concurrent requests creating the same folder no longer fail. Thanks to @AlexeyKosov
- Encoding-auto temp file race (#351) — temporary lossy/lossless files now get unique names per conversion, so concurrent conversions of the same destination can no longer interfere. Missing/unreadable temp files are handled defensively (falling back to the surviving encoding, with a clear error when both are gone), and temp cleanup is guaranteed. This removes the reported filesize()/rename() warnings and the failed conversions that followed them.

**Security (require-public-ip)**
- Connection is pinned to the checked IP (#362, #365, #366) — the API host is resolved once, its addresses are verified, and curl is pinned to them via CURLOPT_RESOLVE. A second lookup (DNS rebinding) can no longer land on a private IP. Proxy environment variables are bypassed, since a proxy resolves the host itself. Thanks @ShaiMagal.
- Stricter public-IP check — rejects addresses that are not globally routable: CGNAT, benchmarking, documentation, 6to4 and NAT64 ranges, in addition to PHP's private/reserved ranges.
- Fails closed — if the request cannot be pinned (libcurl < 7.21.3, or only IPv6 addresses on a libcurl built without IPv6), WPC reports itself non-operational instead of sending an unpinned request. Multiple IPs are pinned from libcurl 7.59.0; older versions pin one, preferring IPv4. IPv6 literal API URLs are supported.

**Bundled cwebp binaries**
- New binaries: Windows x64, Linux x86-64 (statically linked, so no GLIBC_2.29 dependency — improves #278), macOS x86-64, and macOS arm64 (with Rosetta fallback).

**Tests, CI and docs**
- New/expanded tests: destination-folder race, encoding-auto temp file race and cleanup, require-public-ip pinning and IPv6 literal URLs, PHP 5.6 syntax, and real execution/conversion with each bundled cwebp binary on the release matrix.
- GitHub Actions: updated action versions and runner labels, added a job running the suite with exec, passthru, shell_exec and popen disabled, and removed the obsolete release-old workflow.
- Added issue triage documentation and updated the require-public-ip and development docs.

## [2.9.6 - Stream wrappers sanitization fix](https://github.com/rosell-dk/webp-convert/releases/tag/2.9.6) (2026-12-06)

Pathed the method for removing PHP stream wrappers in file paths - it was not completely bulletproof

## [2.9.5 - Fix deprecated PHP features nicely, preventing warnings, while still using them on older PHP versions](https://github.com/rosell-dk/webp-convert/releases/tag/2.9.5) (2026-06-18)

- Removed deprecated Curl calls for PHP 8.5 / 8.5 - PR provided by @hostep #359
- PHP 7.4 fix warning E_STRICT is deprecated - PR provided by @dmitryuk #353
- Fix: only call imagedestroy() on PHP < 8. - PR provided by @AH72KING #358

## [2.9.4 - Strengthened security for WPC cloud converter](https://github.com/rosell-dk/webp-convert/releases/tag/2.9.4) (2026-06-18)

WPC converter uses curl underneath to make the api call.
However, the curl library out of the box allows protocols that can be unsafe, such as "file:"
This release blocks specifically configures curl only to allow http and https.

Also added "require-public-ip" option to WPC (defaults to false).
Setting it to true can further improve the security of WPC converter, by rejecting api urls on private IP (such as localhost or 127.0.0.1). Only relevant if somehow non-trusted people can gain access to set the api-url

## [2.9.3 - Fixed ewww](https://github.com/rosell-dk/webp-convert/releases/tag/2.9.3) (2024-04-06)

Ewww stopped working because the ewww api changed the content-type in the response. This update works with the changed api (as well as the old, in case ewww should decide to revert the change)

Changes:
https://github.com/rosell-dk/webp-convert/milestone/29?closed=1

## [2.9.2 - Refactor and a bugfix](https://github.com/rosell-dk/webp-convert/releases/tag/2.9.2) (2022-05-19)

- Bumped image-mime-type-guesser to 1.1.1 (fixes a bug in the mime mapper)
- Improved the workflows so testing again works in a big matrix.

Also extracted some code into new repositories:
- [locate-binaries](https://github.com/rosell-dk/locate-binaries)
- [file-util](https://github.com/rosell-dk/file-util)

## [2.9.1 - Setting WEBPCONVERT_CWEBP_PATH environment variable wasn't working](https://github.com/rosell-dk/webp-convert/releases/tag/2.9.1) (2021-12-09)

_No release notes were published for this release._

## [2.9.0 - no exec? - we try proc_open() and other alternatives](https://github.com/rosell-dk/webp-convert/releases/tag/2.9.0) (2021-12-07)

- When exec() is unavailable, alternatives are now tried (emulations with proc_open(), passthru() etc). Using [this library](https://github.com/rosell-dk/exec-with-fallback) to do it.
- Gd is now marked as not operational when the needed functions for converting palette images to RGB is missing. Rationale: A half-working converter causes more trouble than one that is marked as not operational
- Improved CI tests. It is now tested on Windows, Mac and with deactivated functions (such as when exec() is disabled)
- And more (view closed issues [here](https://github.com/rosell-dk/webp-convert/milestone/25?closed=1)

## [2.8.0 - Converter options definitions are now exposed](https://github.com/rosell-dk/webp-convert/releases/tag/2.8.0) (2021-11-24)

- Converter option definitions are now accessible along with suggested UI and helptexts. This allows one to auto-generate a frontend based on conversion options. The feature is already in use in the [webp-convert file manager](https://github.com/rosell-dk/webp-convert-filemanager), which is used in WebP Express. New method: `WebPConvert::getConverterOptionDefinitions()`
- The part of the log that displays the options are made more readable. It also now warns about deprecated options.
- Bumped image-mime-type guesser library to 0.4. This version is able to dectect more mime types by sniffing the first couple of bytes.
- And more (view closed issues [here](https://github.com/rosell-dk/webp-convert/milestone/23?closed=1)

## [2.7.0 - ImageMagick now supports near-lossless (and more)](https://github.com/rosell-dk/webp-convert/releases/tag/2.7.0) (2021-10-25)

- ImageMagick now supports the "near-lossless" option (provided Imagick >= 7.0.10-54) (#299)
- Added "try-common-system-paths" option for ImageMagick (default: true). So ImageMagick will now peek for "convert" in common system paths (#293)
- Fixed memory leak in Gd on very old versions of PHP (#264)

minor:
- ImageMagick and Imagick now logs if options aren't supported due to too low version number (near-lossless and sharp-yuv) (#300)
- Imagick now logs Imagick version (#304)
- Switched from Travis CI to GitHub Workflows (#298)
- Docs update (#297, #294)

https://github.com/rosell-dk/webp-convert/milestone/24?closed=1

## [2.6.0 - New options, updated cwebp binaries, less overhead in cwebp](https://github.com/rosell-dk/webp-convert/releases/tag/2.6.0) (2021-05-20)

- Introduced [auto-limit](https://github.com/rosell-dk/webp-convert/blob/master/docs/v2.0/converting/options.md#auto-limit) option which replaces setting "quality" to "auto" #281.
- Added "sharp-yuv" option and made it default on. [Its great](https://www.ctrl.blog/entry/webp-sharp-yuv.html), use it! Works in most converters (works in cwebp, vips, imagemagick, graphicsmagick, imagick and gmagick) #267, #280, #284
- Bumped cwebp binaries to 1.2.0 #273
- vips now supports "method" option and "preset" option. 
- graphicsmagick now supports "auto-filter" potion
- vips, imagick, imagemagick, graphicsmagick and gmagick now supports "preset" option #275
- cwebp now only validates hash of supplied precompiled binaries when necessary. This cuts down conversion time. #287
- Added [new option](https://github.com/rosell-dk/webp-convert/blob/master/docs/v2.0/converting/options.md#cwebp-skip-these-precompiled-binaries) to cwebp for skipping precompiled binaries that are known not to work on current system. This will cut down on conversion time. #288
- And more (view closed issues [here](https://github.com/rosell-dk/webp-convert/milestone/22?closed=1))

## [2.5.0 - PHP 8](https://github.com/rosell-dk/webp-convert/releases/tag/2.5.0) (2021-05-06)

You can now use webp-convert with PHP 8.

Note: In order to have the unit tests working in PHP 8, an update to a newer version of PHPUnit was required (minimum 9.3 for PHP8 support). As PHPUnit 9.3 requires at least PHP 7.3, the requirements for dev is now PHP 7.3. But just dev - the library still works in PHP 7.2, 7.1, 7.0 and 5.6. The travis configuration has been tweaked a bit in order to still have unit tests run on those older PHP versions (PHP 8.0, PHP 7.4, PHP 7.2 and PHP 5.6 are currently tested on travis-ci)

Other:
- Vips now supports the "method" option

## [2.4.0 - ffmpeg](https://github.com/rosell-dk/webp-convert/releases/tag/2.4.0) (2020-11-11)

A new conversion method is available: ffmpeg. It works by executes ffmpeg binary if available on host. It is no match for cwebp, vips and imagick, as it only have a few options. But it seems to be generally more available than these. It however supports encoding (specifying lossless / lossy), "method" and "preset", which makes it a better choice than Gd.

Also, the cwebp binaries have been bumped to 1.1.0 (from 1.0.3), and there have been some minor bug fixes.

Check out the milestone for all changes:
https://github.com/rosell-dk/webp-convert/milestone/20?closed=1

## [2.3.2 - Minor fixes. File permissions etc](https://github.com/rosell-dk/webp-convert/releases/tag/2.3.2) (2020-04-18)

- The cwebp converter used the file permissions of the destination folder for the new converted file. It now takes the file permissions of the file that is converted instead.
- Added error redirection to places where exec() command is used to prevent pollution of log files and CLI output (thanks, @raivisdejus)

## [2.3.1 - Fixed PHP Fatal in PHP 7.4](https://github.com/rosell-dk/webp-convert/releases/tag/2.3.1) (2020-02-02)

See #243

## [2.3.0 - CwebP improvements](https://github.com/rosell-dk/webp-convert/releases/tag/2.3.0) (2019-10-05)

- Bugfix: Dots and permissions of binaries can cause trouble
- Bugfix: Avoid entries in error logs due the search for cwebps in common system paths
- Added new "try-discovering-cwebp" option for cwebp which tries "which -a cwebp" and "whereis -b cwebp" to discover cwebp binaries enhancement
- Added option to serve 302 redirect to self enhancement
- Separated the discovering phase from the version-testing phase in Cwebp

## [2.2.2 - Fixed failure in error message](https://github.com/rosell-dk/webp-convert/releases/tag/2.2.2) (2019-09-27)

_No release notes were published for this release._

## [2.2.1 - Improved Cwebp availability](https://github.com/rosell-dk/webp-convert/releases/tag/2.2.1) (2019-09-27)

These fixes makes Cwebp work on more systems.

- The pure `cwebp` command wasn't tried (due to a bug)
- Added 'try-cwebp' option for trying the pure "cwebp" command ("pure" is in contrast to ie "/usr/bin/cwebp)
- Stopped using file_exists to see if a binary exists as it can trigger open_basedir restriction uneccessarily

As always, check out the [corresponding milestone](https://github.com/rosell-dk/webp-convert/milestone/15?closed=1) for more details

## [2.2.0 - Destination is now required to end with ".webp" and misc](https://github.com/rosell-dk/webp-convert/releases/tag/2.2.0) (2019-09-26)

- Destination is now required to end with ".webp"
- Added [option](https://github.com/rosell-dk/webp-convert/blob/master/docs/v2.0/converting/options.md#ewww-check-key-status-before-converting) for bypassing the extra api-key check for ewww and mechanism for collecting non-functional api-keys.
- Updated the precompiled cwebp binaries to 1.0.3
- Directory traversal is allowed in paths again
- and more (minor)

See all changes [here](https://github.com/rosell-dk/webp-convert/issues?q=is%3Aclosed+milestone%3A2.2.0)

## [2.1.6 - Moved the single file PHPs to a new repo](https://github.com/rosell-dk/webp-convert/releases/tag/2.1.6) (2019-08-12)

_No release notes were published for this release._

## [2.1.5](https://github.com/rosell-dk/webp-convert/releases/tag/2.1.5) (2019-08-03)

Fixed some bugs:
- Quality detection could sometimes return 0
- graphicsmagick seems to always return 75 when detecting quality. So we are from now on counting that result as a failure to detect quality
- The warning handler could end up in endless recursion.

## [2.1.4 - minor bug fix](https://github.com/rosell-dk/webp-convert/releases/tag/2.1.4) (2019-06-28)

_No release notes were published for this release._

## [2.1.3 - A validation against non printable characters misfired](https://github.com/rosell-dk/webp-convert/releases/tag/2.1.3) (2019-06-22)

_No release notes were published for this release._

## [2.1.2 - minor fix (in the serve report)](https://github.com/rosell-dk/webp-convert/releases/tag/2.1.2) (2019-06-22)

_No release notes were published for this release._

## [2.1.1 - more hardening](https://github.com/rosell-dk/webp-convert/releases/tag/2.1.1) (2019-06-21)

_No release notes were published for this release._

## [2.1.0 - Security hardening](https://github.com/rosell-dk/webp-convert/releases/tag/2.1.0) (2019-06-20)

*Note: Paths containing directory traversing ("../") are now rejected*

## [2.0.5 - The new cwebp 1.0.2 for linux did not work for all. Now falling back to 0.6.1](https://github.com/rosell-dk/webp-convert/releases/tag/2.0.5) (2019-06-18)

_No release notes were published for this release._

## [2.0.4 - Fixed filename for supplied cwebp for linux](https://github.com/rosell-dk/webp-convert/releases/tag/2.0.4) (2019-06-18)

_No release notes were published for this release._

## [2.0.3 - NOTE: API breaking change! (although minor)](https://github.com/rosell-dk/webp-convert/releases/tag/2.0.3) (2019-06-17)

NOTE: This release actually contains an api-breaking change!
- Environment variables are now now prefixed with "WEBPCONVERT_"

I decided not increasing major version because probably only few has started using this feature and I wish not increase major version this soon after 2.0.

The release also contains these fixes:
- Fixed CwebP Error: Unknown option '-near_lossless' for older versions…
- Update the precompiled cwebp for linux (0.6.1 -> 1.0.2).

And this feature:
- Besides using environment variables for sensitive information (ie WEBPCONVERT_CWEBP_PATH), you can now also use constants (with same name)

## [2.0.2 - minor fix, also debatable if it is a bug](https://github.com/rosell-dk/webp-convert/releases/tag/2.0.2) (2019-06-15)

_No release notes were published for this release._

## [2.0.1 - minor fix, debatable if it is a bug](https://github.com/rosell-dk/webp-convert/releases/tag/2.0.1) (2019-06-15)

_No release notes were published for this release._

## [2.0.0 - Better conversions, more options, better code](https://github.com/rosell-dk/webp-convert/releases/tag/2.0.0) (2019-06-14)

This major release started out with the simple wish to have a common base class for the converters. As one should hold back on major releases, I ended up going critically through the whole library, resulting in a lot of internal code changes and some API changes. As many changes increases risk of new bugs, I have also written a lot of test cases, I have doc-commented the entire library, and I have started using Scrutinizer and phpstan to help find problems.

Highlights of this release:
- A new "encoding" option, which can be set to auto. This can in some cases dramatically reduce the size of the webp. It is supported by all converters except ewww and gd.
- "near-lossless" option (only for cwebp and vips). Using this is a good idea for reducing size of lossless webps with an acceptable loss of quality
- "alpha-quality" option (all converters, except ewww and gd). Using this is a good idea when images with transparency are converted to lossy webp - it has the potential to reduce the size up to 50% (depending on the source material) while keeping an acceptable level of quality
- Vips is now supported
- Imagick conversion method now supports webp options (finally cracked it!)
- MimeType detection instead of relying on file extensions

For a better introduction to the new features, I suggest that you read the [new conversion introduction](https://github.com/rosell-dk/webp-convert/blob/master/docs/v2.0/converting/introduction-for-converting.md).

If you are migrating from version 1.3.9, I suggest you [read this](https://github.com/rosell-dk/webp-convert/blob/master/docs/v2.0/migrating-to-2.0.md)

## [2.0.0-beta - Better conversions, more options, better code](https://github.com/rosell-dk/webp-convert/releases/tag/2.0.0-beta) (2019-06-13)

This major release started out with the simple wish to have a common base class for the converters. As one should hold back on major releases, I ended up going critically through the whole library, resulting in a lot of internal code changes and some API changes. As many changes increases risk of new bugs, I have also written a lot of test cases, I have doc-commented the entire library, and I have started using Scrutinizer and phpstan to help find problems.

Highlights of this release:
- A new "encoding" option, which can be set to auto. This can in some cases dramatically reduce the size of the webp. It is supported by all converters except ewww and gd.
- "near-lossless" option (only for cwebp and vips). Using this is a good idea for reducing size of lossless webps with an acceptable loss of quality
- "alpha-quality" option (all converters, except ewww and gd). Using this is a good idea when images with transparency are converted to lossy webp - it has the potential to reduce the size up to 50% (depending on the source material) while keeping an acceptable level of quality
- Vips is now supported
- Imagick conversion method now supports webp options (finally cracked it!)
- MimeType detection instead of relying on file extensions

For a better introduction to the new features, I suggest that you read the [new conversion introduction](https://github.com/rosell-dk/webp-convert/blob/master/docs/v2.0/converting/introduction-for-converting.md).

If you are migrating from version 1.3.9, I suggest you [read this](https://github.com/rosell-dk/webp-convert/blob/master/docs/v2.0/migrating-to-2.0.md)

## [1.3.9 - Cwebp under some circumstances creates an empty file.](https://github.com/rosell-dk/webp-convert/releases/tag/1.3.9) (2019-03-21)

Cwebp under some circumstances creates an empty file. This is now handled as an error.

## [1.3.7 - Forgot to rebuild webp-convert.inc in last two bugfix releases](https://github.com/rosell-dk/webp-convert/releases/tag/1.3.7) (2019-03-20)

_No release notes were published for this release._

## [1.3.6 - Fixed Gd again (the fix in 1.3.4 was lost in 1.3.5)](https://github.com/rosell-dk/webp-convert/releases/tag/1.3.6) (2019-03-20)

_No release notes were published for this release._

## [1.3.5 - escapeshellarg](https://github.com/rosell-dk/webp-convert/releases/tag/1.3.5) (2019-03-19)

- Uses escapeshellarg for source and destination arguments for binary converters (instead of custom function) and quality detection
- Now handles quality detecting files with spaces in

## [1.3.4 - Fixed issues with the Gd converter](https://github.com/rosell-dk/webp-convert/releases/tag/1.3.4) (2019-03-13)

Gd failed converting images that was not true color.
And it had issues with transparency.

See issue #42

## [1.3.3 - A bunch of minor adjustments and a little bug fix](https://github.com/rosell-dk/webp-convert/releases/tag/1.3.3) (2019-02-04)

_No release notes were published for this release._

## [1.3.2 - Fixed a little bug in Imagick converter](https://github.com/rosell-dk/webp-convert/releases/tag/1.3.2) (2018-12-20)

Fixed #100

## [1.3.1 - two bugs](https://github.com/rosell-dk/webp-convert/releases/tag/1.3.1) (2018-12-14)

Fixed two bugs:
1: An uncaught ImagickException could happen when detecting quality of jpeg, and Imagick was compiled without jpeg support
2: cwebp converter could not handle spaces in filenames.

Actually, there is also a new feature in this release: a new converter "imagickbinary". But it is not official, because it has not been tested thoroughly. Schhh!

## [1.3.0 - wpc converter can now talk to new api](https://github.com/rosell-dk/webp-convert/releases/tag/1.3.0) (2018-11-10)

_No release notes were published for this release._

## [1.2.1 - Fixed bug in report - some converters "lost" their options](https://github.com/rosell-dk/webp-convert/releases/tag/1.2.1) (2018-10-04)

_No release notes were published for this release._

## [1.2.0 - Merged two libraries into this library plus many improvements](https://github.com/rosell-dk/webp-convert/releases/tag/1.2.0) (2018-10-03)

The major new addition in this release is that two libraries that was based on webp-convert is now part of webp-convert.

The addition of the "webp-convert-and-serve" library means that webp-convert now is able to <i>serve</i> the images it converts as well as handle errors in customized ways.

The addition of webp-on-demand mostly means the addition of documentation on how to set up a solution for serving autogenerated webp-images to browsers that supports the webp format. But additional effort has been taken to make the task of serving already existing converted images as quick as possible.

One could argue that these additions should trigger a 2.0.0 version. However, care has been taken to maintain compatibility. The good old API still works, it has however been extended.

Besides these additions, there are good news regarding Imagick. It wasn't generating impressive webp images. But now, the conversions are on par with the other converters.

Also, say welcome to a new converter in our family: gmagick - which depends on the gmagick extension being available. Actually it is quite straight-forward to get the gmagick extension working with webp support in Ubuntu 18.04 (see the wiki)

I have also added new options for cwebp. Noteably "command-line-options", which allows you to set any command line option that cwebp supports. "size-in-percentage" is also interesting. It sets the file size cwebp should aim for - in percentage of the original. Its a good alternative to quality:auto, when quality detection on the system isn't working (detecting jpeg quality requires imagick or gmagick)

Finally, ewww and wpc now examines upload limits before trying to send big files to the cloud

## [1.1.1 - Fixed bug on PECL Imagick < 2.2.2](https://github.com/rosell-dk/webp-convert/releases/tag/1.1.1) (2018-07-28)

Fixes #52.

## [1.1.0 - quality: 'auto' and more](https://github.com/rosell-dk/webp-convert/releases/tag/1.1.0) (2018-07-08)

The main new feature of this release is that quality now can be set to "auto". This avoids the pitfall of converting an image with low quality (say 40) into a webp of good quality (say 85), and thereby generating a webp file, which is larger than the original. As that pitfall defeats the whole purpose of generating webp files, it is quite important feature. For this reason also, the new default of "quality" is "auto".
Along with this change, a new "max-quality" option is introduced. This is in order to avoid generating images with excessive quality, due to the jpeg being of excessive quality. Generally 85 is more than enough for web, and file size increases radically on higher qualities. For this reason, `max-quality` is defaulted to 85

Another significant addition is the WPC converter. WPC is a cloud converter based on WebPConvert. It thus accepts all the options that WebPConvert has. If set up to run cwebp, it produces the best possible quality. 

Another significant addition is the new `$logger` parameter, which enables insights into the conversion process.

Also, the individual converters now exposes metadata about the extra options.
For example, Cwebp defines its options like this:

```
    public static $extraOptions = [
        [
            'name' => 'use-nice',
            'type' => 'boolean',
            'sensitive' => false,
            'default' => false,
            'required' => false
        ],
    ];
```

This allows creating UI for configuring the converters in a generic manner. (#44).

Other changes:
- Changed default order of converters, after discovering that Imagick has quality problems
- Added ConverterHelper::runConverter method, which enables running a single converter by ID

There are other minor changes as well. Check the commit history, if you are curious.

## [1.1.0-beta - quality: 'auto', insight into conversion process, new converter (wpc) and exposed information about converters extra options](https://github.com/rosell-dk/webp-convert/releases/tag/1.1.0-beta) (2018-07-05)

The main new feature of this release is that quality now can be set to "auto". This avoids the pitfall of converting an image with low quality (say 40) into a webp of good quality (say 85), and thereby generating a webp file, which is larger than the original. As that pitfall defeats the whole purpose of generating webp files, it is quite important feature. For this reason also, the new default of "quality" is "auto".
Along with this change, a new "max-quality" option is introduced. This is in order to avoid generating images with excessive quality, due to the jpeg being of excessive quality. Generally 85 is more than enough for web, and file size increases radically on higher qualities. For this reason, `max-quality` is defaulted to 85

Another significant addition is the WPC converter. WPC is a cloud converter based on WebPConvert. It thus accepts all the options that WebPConvert has. If set up to run cwebp, it produces the best possible quality. 

Another significant addition is the new `$logger` parameter, which enables insights into the conversion process.

Also, the individual converters now exposes metadata about the extra options.
For example, Cwebp defines its options like this:

```
    public static $extraOptions = [
        [
            'name' => 'use-nice',
            'type' => 'boolean',
            'sensitive' => false,
            'default' => false,
            'required' => false
        ],
    ];
```

This allows creating UI for configuring the converters in a generic manner. (#44).

Other changes:
- Changed default order of converters, after discovering that Imagick has quality problems
- Added ConverterHelper::runConverter method, which enables running a single converter by ID

There are other minor changes as well. Check the commit history, if you are curious.

## [1.0.0 - Quite a make-over](https://github.com/rosell-dk/webp-convert/releases/tag/1.0.0) (2018-04-20)

This is quite a make-over of the 0.1.0 release

Most importantly, 1.0.0 does not create any output. It just converts - if possible. If you want to serve the created image, take a look at [webp-convert-and-serve](https://github.com/rosell-dk/webp-convert-and-serve).

Secondly, the API has changed slightly. Firstly, the convert signature has changed from `convert($source, $destination, $quality, $stripMetadata)` to `convert($source, $destination, $options)`. Quality is now one optional option among many, which are set in $options. Gone are also all public properties and methods, but the convert method. This makes usage clean. And you don't risk that a configuration done in another place affects your current conversion. Reordering the converters is now done with the `converters` option in the $options 

Lastly, but not least, the repository has matured a great deal. We have now unit tests, Travis CI integration and PSR-2 code compliance. These steps ensures stability and quality.

## [1.0.0-beta - Quite a make-over](https://github.com/rosell-dk/webp-convert/releases/tag/1.0.0-beta) (2018-04-13)

This is quite a make-over of the 0.1.0 release

Most importantly, 1.0.0 does not create any output. It just converts - if possible. If you want to serve the created image, you will have to do that last piece of implementation yourself.

Secondly, the API has changed slightly. Firstly, the convert signature has changed from `convert($source, $destination, $quality, $stripMetadata)` to `convert($source, $destination, $options)`. Quality is now one optional option among many, which are set in $options. Gone are also all public properties and methods, but the convert method. This makes usage clean. And you don't risk that a configuration done in another place affects your current conversion. Reordering the converters is now done with the `converters` option in the $options 

Lastly, but not least, the repository has matured a great deal. We have now unit tests, Travis CI integration and PSR-2 code compliance. These steps ensures stability and quality.

## [0.1.0 - Initial release](https://github.com/rosell-dk/webp-convert/releases/tag/0.1.0) (2018-03-02)

_No release notes were published for this release._

