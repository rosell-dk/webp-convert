# Options

This is a list of all options available for converting.

Note that as the *stack* and *wpc* converters delegates the options to their containing converters, the options that they supports depend upon the converters they have been configured to use (and which of them that are operational)<br><br>

## General options

### `alpha-quality`
```
Type:         integer (0-100)
Default:      85
Supported by: cwebp, vips, imagick, gmagick, imagemagick and graphicsmagick
```
Quality of alpha channel. Often, there is no need for high quality transparency layer and in some cases you can tweak this all the way down to 10 and save a lot in file size. The option only has effect with lossy encoding, and of course only on images with transparency (so it is irrelevant when converting jpegs). Read more about tweaking the option [here](https://github.com/rosell-dk/webp-convert/blob/master/docs/v2.0/converting/introduction-for-converting.md#alpha-quality)<br><br>

### `auto-filter`
```
Type:         boolean
Default:      false
Supported by: cwebp, vips, imagick, gmagick, imagemagick and graphicsmagick
```
Turns auto-filter on. This algorithm will spend additional time optimizing the filtering strength to reach a well-balanced quality. Unfortunately, it is extremely expensive in terms of computation. It takes about 5-10 times longer to do a conversion. A 1MB picture which perhaps typically takes about 2 seconds to convert, will takes about 15 seconds to convert with auto-filter. So in most cases, you will want to leave this at its default, which is off.<br><br>

### `auto-limit`
```
Type:         boolean
Default:      true
Supported by: all
```
Limits the quality to be no more than that of the jpeg. The option is only relevant when converting jpegs to lossy webp. To be functional, webp-convert needs to be able to detect the quality of the jpeg, which requires ImageMagick or GraphicsMagick. Use `auto-limit-headroom` to adjust how closely the result follows the detected quality. Read about the option in the [introduction](https://github.com/rosell-dk/webp-convert/blob/master/docs/v2.0/converting/introduction-for-converting.md#preventing-unnecessarily-high-quality-setting-for-low-quality-jpegs).

### `auto-limit-headroom`
```
Type:         integer (0-100)
Default:      0
Supported by: all
```
An extra knob that softens the auto-limit. For example, if you request quality 80 and the source JPEG is detected as quality 40, pure auto-limit converts at quality 40. Set `auto-limit-headroom` to 0 if you want that result, or add a percentage of the gap between 40 and 80:

- 25 percent gives quality 50.
- 50 percent gives quality 60.
- 100 percent gives quality 80, effectively disabling the lowering effect.

The result is still capped by the requested quality and the deprecated `max-quality` option. The option has no effect unless `auto-limit` is enabled, the source is a JPEG and the JPEG quality can be detected.<br><br>

### `converter` (new in 2.8.0)
```
Type:         string
Default:      null
Supported by: WebPConvert::convert method
```
Simplifies using a specific converter. Before this option, you would either need to call the converter class (ie `Ewww::convert`) (not very flexible), or set the stack to contain just one converter (unnecessary overhead). If you do not use this option, `WebPConvert::convert` works as normal (it calls `Stack::convert`), if you do use it, it hands over the converting to the converter specified (specified by id, ie. "cwebp").

### `default-quality` (DEPRECATED)
```
Type:          integer (0-100)
Default:       75 for jpegs and 85 for pngs and gifs
Supported by:  all (cwebp, ewww, gd, ffmpeg, gmagick, graphicsmagick, imagick, imagemagick, vips)
```
This option has been deprecated. See why [here](https://github.com/rosell-dk/webp-convert/issues/281). It was used to determine the quality in case auto limiting was not available.<br><br>

### `encoding`
```
Type:          string  ("lossy" | "lossless" | "auto")
Default:       "auto"
Supported by:  cwebp, vips, ffmpeg, imagick, gmagick, imagemagick, graphicsmagick and gd  (gd supports lossless/auto only on PHP 8.1+ with `IMG_WEBP_LOSSLESS` available; on other GD builds, `auto` falls back to lossy; ewww uses lossless for pngs and lossy for jpegs)
```
Set encoding for the webp. If you choose "auto", webp-convert will convert to both lossy and lossless and pick the smallest result. Read more about this option in the ["lossy/lossless" section in the introduction](https://github.com/rosell-dk/webp-convert/blob/master/docs/v2.0/converting/introduction-for-converting.md#auto-selecting-between-losslesslossy-encoding). For GD builds that cannot encode lossless WebP, an explicit `encoding: "lossless"` request falls back to lossy by default (to preserve pre-2.10.0 behavior) and logs a warning; set `allow-lossy-fallback: false` to fail instead. When converting GIFs with the *cwebp* converter, the *gif2webp* binary is used instead of *cwebp*, and the same values apply (lossless is gif2webp's default, so only *lossy* sets a flag), For GIFs converted with encoding `auto`, see the *encoding-auto-mixed* option below, which by default makes gif2webp pick lossy/lossless per frame in a single conversion.<br><br>

### `allow-lossy-fallback`
```
Type:          boolean
Default:       true
Supported by:  all (only has effect where lossless encoding may be unavailable at runtime, currently gd)
```
Controls what happens when `encoding` is set to `lossless` but the converter/runtime cannot produce lossless WebP. When `true` (default), conversion falls back to lossy encoding and logs a warning. When `false`, conversion fails with an error.<br><br>

### `allow-animation-loss`
```
Type:          boolean
Default:       false
Supported by:  all (only has effect when animation cannot be preserved, see below)
```
Controls what happens when an animated GIF is converted and the animation cannot be preserved — for example with a converter that only supports static images (ie the *gd* converter, which only loads the first frame), or when a particular build ends up writing a static WebP anyway. Converters always try to preserve the animation first; this option only accepts the loss when preservation is not possible. When `false` (the default), the conversion fails for that converter with an error, so another converter can be tried (ie the *cwebp* converter, which preserves animation via *gif2webp*). When `true`, the conversion continues and produces a static WebP containing only the first frame, and a warning is logged. Only relevant when the source is an animated GIF.<br><br>

### `encoding-auto-mixed`
```
Type:          boolean
Default:       true
Supported by:  cwebp, vips (GIF sources only; vips requires libvips >= 8.13)
```
Controls how `encoding: "auto"` is interpreted when converting a GIF. By default (`true`), the converter picks lossy or lossless compression for each frame heuristically in a single conversion (gif2webp's `-mixed` flag, libvips webpsave's `mixed` option), instead of the usual `auto` behaviour of converting to both lossy and lossless and picking the smallest result. Set it to `false` to get the two-pass comparison for GIFs instead. This option only has an effect when `encoding` is `"auto"` — explicit `"lossy"` and `"lossless"` encodings are never affected. Only relevant when the source is a GIF. Read more about the flag in [the gif2webp docs](https://developers.google.com/speed/webp/docs/gif2webp).<br><br>

### `kmin`
```
Type:          integer (or null)
Default:       null (webp-convert's encoding-dependent default: 9 for lossless, 3 otherwise)
Supported by:  cwebp, vips (animated images only; vips requires libvips >= 8.13)
```
Minimum number of frames between keyframes (independently decodable frames) in an animated WebP. Lower values insert keyframes more often, improving decoding/seeking performance at the cost of file size. Maps to gif2webp's `-kmin` flag and libvips webpsave's `kmin` option. `0` means no minimum spacing (the encoder may insert a keyframe at any frame when warranted); it is ignored when `kmax` is 0 or 1. When unset, webp-convert supplies its own default (9 for lossless encoding, 3 for lossy/mixed — mirroring libwebp's policy), so the keyframe policy is consistent across converters; note this deliberately differs from libvips' native default (keyframes disabled). Only relevant for animated images.<br><br>

### `kmax`
```
Type:          integer (or null)
Default:       null (webp-convert's encoding-dependent default: 17 for lossless, 5 otherwise)
Supported by:  cwebp, vips (animated images only; vips requires libvips >= 8.13)
```
Maximum number of frames between keyframes in an animated WebP: a new keyframe is forced at least every `kmax` frames. Lower values improve decoding/seeking performance and limit prediction drift, at the cost of file size. Maps to gif2webp's `-kmax` flag and libvips webpsave's `kmax` option. Special values have the same meaning in all converters (they all end up in libwebp's animation encoder): `0` disables keyframe insertion (only the first frame is a keyframe) and `1` makes every frame a keyframe (`kmin` is then ignored). Note that gif2webp additionally enforces its restrictions (`kmin < kmax`, `kmin >= kmax/2 + 1`, `kmax - kmin <= 30`) automatically; libvips' own documentation describes `0` differently, but libvips passes the value verbatim to libwebp, where the semantics above apply. When unset, webp-convert supplies its own default (17 for lossless encoding, 5 for lossy/mixed), consistent across converters. Only relevant for animated images.<br><br>

### `ewww-api-key`
```
Type:         string
Default:      ''
Supported by: ewww
```
Api key for the ewww converter. The option is actually called *api-key*, however, any option can be prefixed with a converter id to only apply to that converter. As this option is only for the ewww converter, it is natural to use the "ewww-" prefix.

Note: This option can alternatively be set through the *EWWW_API_KEY* environment variable.<br><br>

### `ewww-check-key-status-before-converting`
```
Type:         boolean
Default:      true
Supported by: ewww
```
Decides whether or not the ewww service should be invoked in order to check if the api key is valid. Doing this for every conversion is not optimal. However, it would be worse if the service was contacted repeatedly to do conversions with an invalid api key - as conversion requests carries a big upload with them. As this library cannot prevent such repeated failures (it is stateless), it per default does the additional check. However, your application can prevent it from happening by picking up invalid / exceeded api keys discovered during conversion. Such failures are stored in `Ewww::$nonFunctionalApiKeysDiscoveredDuringConversion` (this is also set even though a converter later in the stack succeeds. Do not only read this value off in a catch clauses).

You should only set this option to *false* if you handle when the converter discovers invalid api keys during conversion.

### `gif`
```
Type:          array
Default:       []
Supported by:  all
```
Override selected options when the source is a gif. The options provided here are simply merged into the other options when the source is a gif.<br><br>

### `jpeg`
```
Type:          array
Default:       []
Supported by:  all
```
Override selected options when the source is a jpeg. The options provided here are simply merged into the other options when the source is a jpeg.
Read about this option in the [introduction](https://github.com/rosell-dk/webp-convert/blob/master/docs/v2.0/converting/introduction-for-converting.md#png-og-jpeg-specific-options).<br><br>

### `log-call-arguments`
```
Type:          boolean
Default:       false
Supported by:  all
```
Enabling this simply puts some more in the log - namely the arguments that was supplied to the call. Sensitive information is starred out.

### `low-memory`
```
Type:          boolean
Default:       false
Supported by:  cwebp, imagick, imagemagick and graphicsmagick
```
Reduce memory usage of lossy encoding at the cost of ~30% longer encoding time and marginally larger output size. Only effective when the *method* option is 3 or more. Read more in [the docs](https://developers.google.com/speed/webp/docs/cwebp).<br><br>

### `max-quality` (DEPRECATED)
```
Type:          integer (0-100)
Default:       85
Supported by:  all (cwebp, ewww, ffmpeg, gd, gmagick, graphicsmagick, imagick, imagemagick, vips)
```
This option has been deprecated. See why [here](https://github.com/rosell-dk/webp-convert/issues/281)<br><br>

### `metadata`
```
Type:          string ("all" | "none" | "exif" | "icc" | "xmp" | "exif,icc" | "exif,xmp" | "icc,xmp")
Default:       'none'
Supported by:  Only *cwebp* supports "exif", "icc" and "xmp". *gd* cannot copy metadata. *ffmpeg* always copies metadata. The rest supports "all" and "none" (ewww, gmagick, graphicsmagick, imagick, imagemagick, vips)
```
Determines which metadata that should be copied over to the webp. Setting it to "all" preserves all metadata, setting it to "none" strips all metadata. *cwebp* can take a comma-separated list of which kinds of metadata that should be copied (ie "exif,icc"). *gd* will always remove all metadata and *ffmpeg* will always keep all metadata. The rest can either strip all or keep all (they will keep all, unless the option is set to *none*). When converting GIFs with the *cwebp* converter, *gif2webp* is used, which does not support "exif" - exif is then ignored (with a log line) and the remaining kinds are passed on.<br><br>

### `method`
```
Type:          integer (0-6)
Default:       6
Supported by:  cwebp, vips, imagick, gmagick, imagemagick, graphicsmagick and ffmpeg
```
This parameter controls the trade off between encoding speed and the compressed file size and quality. Possible values range from 0 to 6. 0 is fastest. 6 results in best quality. PS: "method" is not a very descriptive name, but this is what its called in libwebp, which is why we also choose it for webpconvert. In ffmpeg, they renamed it "compression_level", in vips, they call it "reduction_effort". Both better names, but as said, use "method" with webpconvert<br><br>

### `near-lossless`
```
Type:          integer (0-100)
Default:       60
Supported by:  cwebp, vips
```
This option allows you to get impressively better compression for lossless encoding, with minimal impact on visual quality. The result is still lossless (lossless encoding). What libwebp does is that it preprocesses the image before encoding it, in order to make it better suited for compression. The range is 0 (maximum preprocessing) to 100 (no preprocessing). A good compromise would be around 60. The option is ignored when encoding is set to lossy. Read more [here](https://github.com/rosell-dk/webp-convert/blob/master/docs/v2.0/converting/introduction-for-converting.md#near-lossless).<br><br>

### `png`
```
Type:          array
Default:       []
Supported by:  all
```
Override selected options when the source is a png. The options provided here are simply merged into the other options when the source is a png.
Read about this option in the [introduction](https://github.com/rosell-dk/webp-convert/blob/master/docs/v2.0/converting/introduction-for-converting.md#png-og-jpeg-specific-options).<br><br>

### `preset`
```
Type:          string ('none', 'default', 'photo', 'picture', 'drawing', 'icon' or 'text')
Default:       "none"
Supported by:  cwebp, vips, gmagick, graphicsmagick, imagick, imagemagick, ffmpeg
```
Using a preset will set many of the other options to suit a particular type of source material. It even overrides them. It does however not override the quality option. "none" means that no preset will be set. PS: The imagemagick family only partly supports this setting, as they have grouped three of the options ("drawing", "icon" and "text") into "graph". So if you for example set "preset" to "icon" with the imagemagick converter, imagemagick will be executed like this: "-define webp:image-hint='graph'".<br><br>

### `quality`
```
Type:          integer (0-100) | "auto"  ("auto" is now deprecated - use the "auto-limit" option instead)
Default:       75 for jpegs and 85 for pngs and gifs
Supported by:  all (cwebp, ewww, gd, gmagick, graphicsmagick, imagick, imagemagick, vips, ffmpeg)
```
Quality for lossy encoding.<br><br>

### `sharp-yuv`
```
Type:          boolean
Default:       true
Supported by:  cwebp, vips, gmagick, graphicsmagick, imagick, imagemagick
```
Better RGB->YUV color conversion (sharper and more accurate) at the expense of a little extra conversion time. Read more [here](https://www.ctrl.blog/entry/webp-sharp-yuv.html).

### `size-in-percentage`
```
Type:          integer (0-100) | null
Default:       null
Supported by:  cwebp
```
This option sets the file size, *cwebp* should aim for, in percentage of the original. If you for example set it to *45*, and the source file is 100 kb, *cwebp* will try to create a file with size 45 kb (we use the `-size` option). This is an excellent alternative to the "quality:auto" option. If the quality detection isn't working on your system (and you do not have the rights to install imagick or gmagick), you should consider using this options instead. *Cwebp* is generally able to create webp files with the same quality at about 45% the size. So *45* would be a good choice. The option overrides the quality option. And note that it slows down the conversion - it takes about 2.5 times longer to do a conversion this way, than when quality is specified. Default is *off* (null).<br><br>

### `skip`
```
Type:          boolean
Default:       false
Supported by:  all
```
Simply skips conversion. For example this can be used to skip png conversion for a specific converter like this:
```php
$options = [
    'png' => [
        'gd-skip' => true,
    ]
];
```

Or it can be used to skip unwanted converters from the default stack, like this:
```php
$options = [
    'ewww-skip' => true,
    'wpc-skip' => true,
    'gd-skip' => true,
    'imagick-skip' => true,
    'gmagick-skip' => true,
];
```
<br>

### `use-nice`
```
Type:          boolean
Default:       false
Supported by:  cwebp, graphicsmagick, imagemagick, ffmpeg
```
This option only applies to converters which are using exec() to execute a binary directly on the host. If *use-nice* is set, it will be examined if the [`nice`]( https://en.wikipedia.org/wiki/Nice_(Unix)) command is available on the host. If it is, the binary is executed using *nice*. This assigns low priority to the process and will save system resources - but result in slower conversion.<br><br>


# Options unique for individual converters

## cwebp options
Options unique to the "cwebp" converter

Note: The *cwebp* converter also handles GIFs, by calling the *gif2webp* binary instead of *cwebp* (the bundled/discovered binary options below therefore apply to both binaries - see the individual options). This includes animated GIFs, which are converted to animated WebPs.

If you want different options when converting GIFs than when converting jpegs and pngs, you can scope options to GIF sources with the *gif* option (see the *gif* option above). Options set in the *gif* block are merged over the top-level options, but only when the source is a GIF:

```php
$options = [
    'quality' => 80,
    'gif' => [
        'quality' => 70,
        'encoding-auto-mixed' => false,
        'gif2webp-command-line-options' => '-min_size',
    ],
];
```

In this example, jpegs and pngs are converted with quality 80, while GIFs are converted with quality 70 (with the usual two-pass lossy/lossless comparison when encoding is `auto`, since *encoding-auto-mixed* is disabled here), with the extra gif2webp flag `-min_size`.

### `command-line-options`
```
Type:         string
Default:      ''
Supported by: cwebp
```
This allows you to set any parameter available for cwebp in the same way as you would do when executing *cwebp*. You could ie set it to "-sharpness 5 -mt -crop 10 10 40 40". Read more about all the available parameters in [the docs](https://developers.google.com/speed/webp/docs/cwebp). Parameters passed here are appended after the parameters derived from the other options. Note: This option is only passed to *cwebp* (ie when converting jpegs and pngs). When converting GIFs, *gif2webp* is executed instead, and extra parameters for it are passed with the separate *gif2webp-command-line-options* option (see below) - *gif2webp* exits with an error on parameters it does not know, so cwebp parameters must not be passed to it.<br><br>

### `gif2webp-command-line-options`
```
Type:         string
Default:      ''
Supported by: cwebp (GIF sources only)
```
This allows you to set any parameter available for gif2webp in the same way as you would do when executing *gif2webp*. You could ie set it to "-min_size -f 30 -mt". Read more about all the available parameters in [the gif2webp docs](https://developers.google.com/speed/webp/docs/gif2webp). Parameters passed here are appended after the parameters derived from the other options. This option is separate from *command-line-options* (which is only passed to *cwebp*), because the two binaries accept different parameters: *gif2webp* exits with an error on cwebp parameters it does not know (and vice versa), and some parameters with the same name do not mean the same in the two binaries (ie `-q` also affects lossless encoding speed and size in *gif2webp*).<br><br>

### `rel-path-to-precompiled-binaries`
```
Type:         string
Default:      './Binaries'
Supported by: cwebp
```
Allows you to change where to look for the precompiled binaries. While this may look as a risk, it is completely safe, as the binaries are hash-checked before being executed. The option is needed when you are using two-file version of webp-on-demand. It applies to both the cwebp and gif2webp binaries (they are shipped in the same folder).

### `try-cwebp`
```
Type:         boolean
Default:      true
Supported by: cwebp
```
If set, the converter will try executing "cwebp -version". In case it succeeds, and the version is higher than those working binaries found using other methods, the conversion will be done by executing this binary. This option applies to gif2webp as well: when converting a GIF, a plain "gif2webp" call is tried instead of "cwebp".

### `try-common-system-paths`
```
Type:         boolean
Default:      true
Supported by: cwebp
```
If set, the converter will look for cwebp binaries residing in common system locations such as `/usr/bin/cwebp`. If such exist, it is assumed that they are valid binaries. A version check will be run on the binaries found (they are executed with the "-version" flag. The binary with the highest version found using this method and the other enabled methods will be used for the actual conversion.

This method might find a binary something that isn't found using `try-discovering-cwebp` if these common paths are not within PATH or neither `which` or `whereis` are available.

Note: All methods for discovering binaries are per default enabled. You can save a few microseconds by disabling all, but the one that discovers the binary with the highest version (check the conversion log to find out). However, it is probably not worth it, as your setup will then become less resilient to system changes.

This option applies to gif2webp as well: when converting a GIF, common system locations are searched for a gif2webp binary (such as `/usr/bin/gif2webp`) instead of a cwebp binary.

### `try-discovering-cwebp`
```
Type:         boolean
Default:      true
Supported by: cwebp
```
If set, the converter will try to discover installed cwebp binaries using the `which -a cwebp` command, or in case that fails, the `whereis -b cwebp` command. These commands will find cwebp binaries residing in PATH. This option applies to gif2webp as well: when converting a GIF, installed gif2webp binaries are discovered instead (using `which -a gif2webp` and `whereis -b gif2webp`).

### `try-supplied-binary-for-os`
```
Type:         boolean
Default:      true
Supported by: cwebp
```
If set, the converter will try use a precompiled cwebp binary that comes with webp-convert. But only if it has a higher version that those found by other methods. As the library knows the versions of its bundled binaries, no additional time is spent executing them with the "-version" parameter. The binaries are hash-checked before executed. The library btw. comes with several versions of precompiled binaries because they have different dependencies - some works on some systems and others on others. This option applies to gif2webp as well: when converting a GIF, the precompiled gif2webp binaries shipped with the library are used instead of the cwebp ones.

### `skip-these-precompiled-binaries`
```
Type:         string
Default:      ''
Supported by: cwebp
```
The precompiled binaries from google have dependencies, and they are different. This means that some of them works  on some systems, others on others. For this reason, several precompiled binaries are shipped with the library (for different platforms and architectures) - we want it to simply work on as many systems as possible. Of course, the binary with the highest version number is tried first. But if it doesn't work, time has been wasted running an executable that doesn't work, and validating the hash before running it. To avoid this, use this option to bypass precompiled binaries that you know doesn't work on your current system. You pass in the filenames (comma separated), ie "cwebp-160-mac-x86-64,cwebp-160-mac-arm64" (the gif2webp binaries used for GIF conversions follow the same naming, ie "gif2webp-160-linux-x86-64" - listing a gif2webp filename skips that gif2webp binary when converting GIFs). In order to see if time is wasted on a supplied binary, that doesn't work, check the conversion log. You can also get info about the filenames of the binaries in the conversion log. Instructions on viewing the conversion log are available [here](https://github.com/rosell-dk/webp-convert/blob/master/docs/v2.0/converting/introduction-for-converting.md#insights-to-the-process).
Btw: If minimizing the overhead is a priority, there are alternatives to this option that speeds up conversion time more. It is the hash-check that is costly. Hash-checking is only done on the cwebps shipped with the library.

Alternative 1: Disabling the "cwebp-try-supplied-binary-for-os" option thus avoids the rather expensive job of hash-checking the binary each time it is run. The cost of this is that you don't get the newest cwebp available (the ones shipped with the library will only be used when you don't have a newer one available).

Alternative 2: If you set an environment variable called "WEBPCONVERT_CWEBP_PATH" (or define a "WEBPCONVERT_CWEBP_PATH" variable in PHP), cwebp will simply execute the binary found at that path and not examine other alternatives. Also, there will be no hash check either. Doing so however makes your system a little bit less secure - exactly because it bypasses the hash-checking. If some security whole allows an attacker to upload a binary, replacing the one set like this, an attacker would then have a way to have that binary executed. Here is how you define the variable in PHP: `define("WEBPCONVERT_CWEBP_PATH", "/path/to/working/cwebp/for/example/one/in/src/Convert/Converters/Binaries/dir");`. Also beware that by doing this, you will need to update your code in order to take advantage of future cwebp releases. For GIF conversions, the same applies to gif2webp with the "WEBPCONVERT_GIF2WEBP_PATH" variable.

## imagemagick options
Options unique to the "imagemagick" converter

### `try-common-system-paths`
```
Type:         boolean
Default:      true
Supported by: imagemagick
```
If set, the converter will search common system paths for ImageMagick binaries such as `magick` and `convert`. A candidate is used only when its `-version` command exits successfully and identifies itself as ImageMagick.

## graphicsmagick options
Options unique to the "graphicsmagick" converter

### `try-common-system-paths`
```
Type:         boolean
Default:      true
Supported by: graphicsmagick
```
If set, the converter will search common system paths for `gm`. A candidate is used only when its `-version` command exits successfully and identifies itself as GraphicsMagick.

## stack options
Options unique to the "stack" converter

### `stack-converters`
```
Type:         array
Default:      ['cwebp', 'vips', 'imagick', 'gmagick', 'imagemagick', 'graphicsmagick', 'wpc', 'ewww', 'gd']
Supported by: stack
```

Specify the converters to try and their order.

Beware that if you use this option, you will miss out when more converters are added in future updates. If the purpose of setting this option is to remove converters that you do not want to use, you can use the *skip* option instead. Ie, to skip ewww, set *ewww-skip* to true. On the other hand, if what you actually want is to change the order, you can use the *stack-preferred-converters* option, ie setting *stack-preferred-converters* to `['vips', 'wpc']` will move vips and wpc in front of the others. Should they start to fail, you will still have the others as backup.

The array specifies the converters to try and their order. Each item can be:

- An id (ie "cwebp")
- A fully qualified class name (in case you have programmed your own custom converter)
- An array with two keys: "converter" and "options".

`
Alternatively, converter options can be set using the *converter-options* option.

Read more about the stack converter in the [introduction](https://github.com/rosell-dk/webp-convert/blob/master/docs/v2.0/converting/introduction-for-converting.md#the-stack-converter).<br><br>

### `stack-converter-options`
```
Type:         array
Default:      []
Supported by: stack
```
Extra options for specific converters. Example:

```php
$options = [
    'converter-options' => [
        'vips' => [
            'quality' => 72
        ],
    ]    
]
```
<br>

### `stack-extra-converters`
```
Type:         array
Default:      []
Supported by: stack
```
Add extra converters to the bottom of the stack. The items are similar to those in the `stack-converters` option.<br><br>

### `stack-preferred-converters`
```
Type:         array
Default:      []
Supported by: stack
```
With this option you can move specified converters to the top of the stack. The converters are specified by id. For example, setting this option to ['vips', 'wpc'] ensures that *vips* will be tried first and - in case that fails - *wpc* will be tried. The rest of the converters keeps their relative order.<br><br>

### `stack-shuffle`
```
Type:          boolean
Default:       false
Supported by:  stack
```
Shuffle the converters in the stack. This can for example be used to balance load between several wpc instances in a substack, as illustrated [here](https://github.com/rosell-dk/webp-convert/blob/master/docs/v2.0/converting/converters/stack.md)<br><br>

## vips options

### `vips-smart-subsample` (DEPRECATED)
```
Type:          boolean
Default:       false
Supported by:  vips
```
This feature seemed not to be part of *libwebp* but intrinsic to vips. However, we were wrong - the feature is the same as 'sharp-yuv'. Use that instead.<br><br>


## wcp options

### `wpc-api-key`
```
Type:          string
Default:       ''
Supported by:  wpc
```
Api key for the wpc converter. The option is actually called *api-key*, however, any option can be prefixed with a converter id to only apply to that converter. As this option is only for the wpc converter, it is natural to use the "wpc-" prefix. Same goes for the other "wpc-" options.

Note: You can alternatively set the api key through the *WPC_API_KEY* environment variable.<br><br>

### `wpc-api-url`
```
Type:          string
Default:       ''
Supported by:  wpc
```
Note: You can alternatively set the api url through the *WPC_API_URL* environment variable.<br><br>

### `wpc-api-version`
```
Type:          integer (0 - 1 - 2)
Default:       2
Supported by:  wpc
```
PS: In many releases, you had to set this to 1 even though you were running on 2. This will be fixed in 2.9.0
<br>

### `wpc-crypt-api-key-in-transfer`
```
Type:          boolean
Default:       false
Supported by:  wpc
```
<br>

### `wpc-secret`
```
Type:          string
Default:       ''
Supported by:  wpc
```
Note: This option is only relevant for api version 0.

### `require-public-ip`
```
Type:          boolean
Default:       false
Supported by:  wpc
```
If enabled, addresses that are not globally routable will be rejected. That includes private
addresses (such as 127.0.0.1 or localhost), link-local, CGNAT (100.64.0.0/10), 6to4 and NAT64,
and the benchmarking and documentation ranges.
A DNS lookup is performed to get the IP, in order to settle if it is globally routable. So enabling
this option brings some overhead, although it is small compared to an image conversion.
You should enable if non-trusted people can set wpc-api-url
The IPs from that lookup are also pinned for the request, so it cannot end up on a private IP that a
second lookup returns. That pinning needs libcurl 7.21.3, and below that, the converter reports itself
as not operational, rather than sending the request unpinned. libcurl 7.21.3 - 7.58.x can only pin one
IP, so on those, only one of the found IPs is pinned, preferring an IPv4 address. From libcurl 7.59.0,
all of them are. If none of the checked IPs can be pinned on the current setup (for example when the
host only has AAAA records and libcurl was built without IPv6), the converter reports itself as not
operational instead of sending the request unpinned. IPv6 literal API URLs are supported.
Note that the request bypasses any proxy set in the environment (*http_proxy* and friends). A proxy
resolves the host itself and connects on our behalf, so with a proxy in between, the request would not
go to a checked IP at all. Where a proxy is the only route out, the conversion therefore fails, rather
than the request being sent past the check.
