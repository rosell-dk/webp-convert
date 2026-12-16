# AGENT.md

Guidance for AI agents working in the **webp-convert** repository.

## Project at a glance

`rosell-dk/webp-convert` is a Composer library that converts **JPEG and PNG to WebP** with PHP. It also contains helpers for serving converted images with correct headers and fallback behaviour.

- Package: `rosell-dk/webp-convert`
- Namespace: `WebPConvert\` (PSR-4, maps to `src/`)
- Tests namespace: `WebPConvert\Tests\` (PSR-4, maps to `tests/`)
- License: MIT
- PHP constraint: `^5.6 | ^7.0 | ^8.0`

The package is still installed on PHP 5.6-era systems. Keep `src/` syntax compatible with PHP 5.6 (no scalar parameter/return types, null coalescing, arrow functions, typed properties, etc.) unless the maintainer explicitly relaxes that requirement. Current CI primarily exercises modern PHP versions.

## Important: image-convert is a parallel fork

A newer, work-in-progress repository called **image-convert** generalises this codebase to convert between arbitrary image formats (WebP, PNG, JPEG, AVIF, ...):

- Upstream: <https://github.com/rosell-dk/image-convert>
- Local checkout in this workspace: `C:\code\php-libraries\image-convert`
- Namespace/package: `ImageConvert\` / `rosell-dk/image-convert`

Because image-convert was forked from webp-convert, **most bugs found in shared webp-convert code also exist in image-convert**. When fixing a bug here, check whether the same fix belongs in the fork and port it there as a separate change.

Shared areas that usually need mirroring:

- `src/Convert/Converters/AbstractConverter.php`
- `src/Convert/Converters/BaseTraits/`
- `src/Convert/Converters/ConverterTraits/`
- Most individual converters and `ConverterFactory`
- `src/Convert/Exceptions/`
- `src/Helpers/` (`MimeType`, `PathChecker`, `Sanitize`, `JpegQualityDetector`, ...)
- `src/Options/`
- `src/Loggers/`
- Relevant parts of `src/Serve/`
- Corresponding tests

When porting between the repositories:

- Rename `WebPConvert\` ↔ `ImageConvert\`, `WebPConvert` ↔ `ImageConvert`, and `WebPConvertException` ↔ `ImageConvertException`.
- Environment/constant prefixes differ: `WEBPCONVERT_*` here vs `IMAGECONVERT_*` in image-convert.
- Do not blindly copy webp-specific restrictions. image-convert intentionally supports more source/target formats and has different input/output validation.
- Bugs in genuinely webp-only behaviour (`.webp` destination enforcement, WebP encoding options, WebP serving) may not apply to image-convert at all.
- Run the relevant tests in **both** repositories after porting.

Key differences to respect in image-convert (do not accidentally copy these webp-only constraints there):

- `InputValidator` allows more mime types than webp-convert's JPEG/PNG-only list.
- `PathChecker` does not require a `.webp` destination; it accepts several recognised output extensions.
- `AbstractConverter` tracks `$sourceType` / `$destinationType` and passes them to `checkConvertability($sourceType, $destinationType)`.
- `Convert/QuickCheck.php` rejects converter/format combinations that are unsupported in the fork.
- `StandardOptions/` replaces webp-convert's single general option set with format-specific option groups.
- image-convert tests include AVIF fixtures and extra generated image files.

## Common commands

Install dependencies first (`vendor/` is not committed):

```bash
composer install
```

Run the test suite:

```bash
composer test          # PHPUnit with coverage; writes to build/
composer test-no-cov   # faster, no coverage
```

Run a single test file:

```bash
vendor/bin/phpunit tests/Convert/Converters/GdTest.php
# or, using the Composer script:
composer phpunit tests/Convert/Converters/GdTest.php
```

Static analysis and style:

```bash
composer phpstan       # PHPStan level 4
composer phpcs-all     # PSR-2 check of src/
composer phpcbf src    # auto-fix where possible
composer ci            # test + phpcs + composer validate + phpstan
```

Note: on this machine PHPStan crashes with the default 128M memory limit — run it as
`vendor/bin/phpstan analyse src --level=4 --memory-limit=1G`. Judge phpcs/phpstan by their
own summary output (phpcs prints nothing on success, phpstan prints `[OK] No errors`);
the surrounding shell can report non-zero exit codes and red text even on success.

Docker alternative:

```bash
docker build -t webp-convert-dev .
docker run --rm -it -v ${PWD}:/app -w /app webp-convert-dev composer install
docker run --rm -it -v ${PWD}:/app -w /app webp-convert-dev composer test
```

Before finishing a change, at minimum run the focused test file plus `composer phpcs-all`. Run `composer ci` for larger or riskier changes.

## Working in this Windows checkout

- Committed blobs mostly use LF line endings, but files in this working tree are
  CRLF (`core.autocrlf=false`). Untouched files still count as clean, but as soon as a
  file is edited, git flags every line as changed. Before staging, check
  `git ls-files --eol <file>`: for files whose blob is LF (`i/lf`) normalise the file
  back to LF (for example with a small PHP script doing `str_replace("\r\n", "\n", ...)`),
  but leave files whose blob is CRLF (`i/crlf`, for example
  `tests/Convert/Converters/GdTest.php`) as CRLF - normalising those would mark every
  line changed. Finish with `git diff --numstat` to confirm only real changes remain.
- Inline `php -r "..."` one-liners get mangled by PowerShell quoting on this machine.
  Write probe scripts to a file and run that instead (mounting it into docker works well).
- `git status` may carry staged work that is not yours (for example a pending
  `changelog.md` edit). Commit with an explicit pathspec
  (`git commit -- <your files> ...`) so it is not swept in.

## Working on issues

Work is issue-driven for changes that matter to users and belong in a release message; minor internal changes do not need an issue. If there is no GitHub issue for such a change, create one first — it gives people a place to comment and makes the change easy to link from release notes.

Use this workflow for bug reports and compatibility issues. Only do one step at the time

1. **Analyse first.** Read the issue and any linked issues. Locate the failing code using the description or stack trace, check when it was introduced (`git log` / `git blame`), and verify the problem with the relevant PHP version. Determine the blast radius and whether the same bug exists in `image-convert`.
2. **Comment the findings on the issue.** Post a concise analysis covering the root cause, relevant files and lines, verification performed, user-facing impact, and proposed fix direction.
3. **Add or update a regression test first if appropriate.** Run it and confirm it fails for the right reason (red) before fixing. If the bug cannot be reproduced on the test runtime, for example a PHP 5.6 parse error while tests run on PHP 8, add a source-level guard such as `tests/Php56CompatibilityTest.php`.
4. **Fix the code.** Make the smallest change that addresses the root cause, preserve existing behaviour, keep `src/` PHP 5.6-compatible, and follow the surrounding style.
5. **Verify.** Run the focused test file and `composer phpcs-all`. For compatibility fixes also lint `src/` with PHP 5.6; for broader changes run `composer ci`.
6. **Record user-facing changes in the changelog.** Add an entry under `## Upcoming` in `changelog.md` (repository root), in the style of the previous release entries: issue reference, a plain-language explanation of the bug and the fix, and credit to the reporter. The `Upcoming` entries become the next release's notes. Minor internal changes (tests, CI, docs, refactors) do not need a changelog entry.
7. **Stage, do not commit.** Stage only the relevant files and propose a compact commit message. Do not create the commit unless explicitly asked. Exception: minor documentation and maintenance changes — to `AGENTS.md`, `changelog.md`, `docs/development/triage.md` and similar — may be committed right away without approval.
8. **Mirror when needed.** If the affected code is shared with `image-convert`, apply the corresponding fix there as a separate change, referencing this issue rather than creating a duplicate issue in that repository.
9. **Comment the result on the issue when it is closed.** When the fix is committed with a `Closes #N` reference and the commit has been pushed (GitHub then closes the issue), post a comment describing what was made: the fix in plain language, the regression tests, the verification performed, a workaround to use until the fix is released, and whether the change was mirrored to `image-convert`. This complements the analysis comment from step 2 and gives the reporter a closure summary that is easy to link from release notes.

When writing in forums or on GitHub (issue comments, PR descriptions, discussions, release notes, etc.), end the message with a brief disclosure that it was written with AI and name the model used. Normally place this as the last line of the message. Example:

`_Written with AI assistance (model: Big Pickle, provider: opencode)._`

Commit messages are deliberately compact: a short imperative subject, a brief body only when it adds context, and an issue reference such as `Closes #123`. The issue reference also links the change to the release notes entry. Also end commit messages with stating that it was written with AI assistance and the model used.

Useful commands:

```bash
# Create an issue when none exists, and comment findings on it (requires auth)
gh issue create --repo rosell-dk/webp-convert --title "..." --body-file <file>
gh issue comment <number> --repo rosell-dk/webp-convert --body-file <file>

# Lint all production code with PHP 5.6
docker run --rm -v "${PWD}:/app" -w /app php:5.6-cli sh -c 'find src -name "*.php" -print0 | xargs -0 -n1 php -l'
```

## Repository layout

```text
src/
  WebPConvert.php                 Public convenience API: convert() and serveConverted()
  Convert/
    ConverterFactory.php          Converts converter ids/class names into instances
    Converters/
      AbstractConverter.php       Lifecycle, validation, logging, error wrapping
      Stack.php                   Tries converters in order until one succeeds
      Cwebp.php, Vips.php, ...    Concrete conversion strategies
      BaseTraits/                 Shared option, logger, warning, destination logic
      ConverterTraits/            Exec, cURL/cloud, encoding-auto behaviour
      Binaries/                   Bundled cwebp executables
    Exceptions/                   Conversion-specific exception hierarchy
    Helpers/                      JPEG quality detection, PHP ini sizes
  Exceptions/                     Top-level exception hierarchy
  Helpers/                        Mime type, input/path validation, sanitising
  Loggers/                        BaseLogger, BufferLogger, EchoLogger
  Options/                        Declarative option objects, validation, definitions
  Serve/                          Serving converted files, headers, reports
docs/                             User and developer documentation (v1.3 and v2.0)
tests/                            PHPUnit tests, fixtures, exposers, fake converters
```

## Conversion flow

1. `WebPConvert::convert($source, $destination, $options, $logger)` is the public entry point.
2. If `$options['converter']` is set, it instantiates that converter directly via `ConverterFactory`.
3. Otherwise it calls `Stack::convert()`, which tries the configured converter stack in priority order.
4. `Stack` passes explicitly set options down and catches converter-specific failures so the next converter can be tried.
5. `AbstractConverter::__construct()` validates source/destination, sets up logging and merges options.
6. `AbstractConverter::doConvert()` calls `doConvertImplementation()`, which:
   - activates the warning logger;
   - validates options;
   - creates/checks the destination folder;
   - runs `checkOperationality()` and `checkConvertability()`;
   - calls `runActualConvert()`;
   - verifies the destination exists and is non-empty.
7. Concrete converters implement `doActualConvert()`.
8. `EncodingAutoTrait` overrides `runActualConvert()` for converters that support lossless output: when `encoding = auto`, it performs both lossy and lossless conversions and keeps the smaller file.

Errors are wrapped in `ConversionFailedException` subclasses. `Stack` only throws at the end, after all converters have failed. Preserve this behaviour unless intentionally changing the API.

## Option system

- Options are declared with `OptionFactory::createOptions([...])`, not as ad-hoc arrays in converters.
- General options live in `src/Convert/Converters/BaseTraits/OptionsTrait.php`.
- Converter-specific options are returned by `getUniqueOptions($imageType)`.
- `Options` performs type/value validation and supplies defaults.
- `setProvidedOptions()` merges:
  - defaults;
  - `jpeg` / `png` sub-arrays, depending on source mime type;
  - converter-prefixed options such as `cwebp-quality`;
  - unknown keys, which become `GhostOption` instances and are still passed through the stack.
- Declare options with `title`, `description`, `default`, validation constraints and `ui` metadata. GUI consumers rely on `WebPConvert::getConverterOptionDefinitions()`.
- Mark secrets with `sensitive => true`.
- When adding an option, update docs under `docs/v2.0/converting/options.md` and add tests where behaviour is non-trivial.

## Input and filesystem invariants

- Sources must be JPEG or PNG; `InputValidator` rejects other mime types.
- Paths must be absolute, non-empty, and must not contain stream wrappers (`phar://`, `php://`, ...) or control characters.
- The source must exist and must not be a directory.
- The destination must not be a directory and **must end in `.webp`** (`PathChecker::checkDestinationPath()`).
- Existing destinations are removed before conversion.
- Destination folders are created recursively when missing.
- Keep the security checks in `PathChecker` intact. Tests deliberately cover stream wrappers, `.htaccess` protection and path handling.

## Coding conventions

- Follow PSR-2 as enforced by `phpcs-ruleset.xml`; `composer phpcs-all` is authoritative.
- Use PSR-4 and keep namespaces/directories aligned.
- Short array syntax, 4-space indentation, one class per file.
- Do not add `declare(strict_types=1)` or PHP 7+ syntax to `src/` while PHP 5.6 support remains advertised.
- Keep exception types and messages consistent with existing patterns.
- When building shell commands for `exec()`, quote literal arguments with double quotes,
  never single quotes: on Windows the command runs through cmd.exe, which does not strip
  single quotes (#338). `JpegQualityDetectorTest::testIdentifyCommandsUseDoubleQuotesAroundFormatArgument`
  guards against a regression.
- Prefer small, surgical changes over broad refactors; this is a mature library with many downstream users (WordPress/WebP Express, Drupal, etc.).
- Do not commit `vendor/`, `composer.lock`, `build/`, coverage output, or generated `.webp` fixtures (see `.gitignore`).
- The library version is announced in `AbstractConverter::__construct()` (`WebP Convert 2.9.0 ignited`). Update it as part of the release process.

## Testing notes

- Tests extend `PHPUnit\Framework\TestCase` directly, or `WebPConvert\Tests\CompatibleTestCase` when cross-PHPUnit compatibility helpers are needed.
- `tests/BaseExposer.php` exposes private/protected members for focused unit tests.
- `tests/Convert/Converters/ConverterTestHelper.php` contains shared scenarios (successful conversion, invalid destination, missing target, etc.).
- `tests/Convert/TestConverters/` contains fake converters such as `SuccessGuaranteedConverter` and `FailureGuaranteedConverter`; use them to test stack behaviour without external binaries.
- `tests/Convert/Converters/pretend.inc` simulates missing functions/extensions. It is included at the bottom of relevant test files and must be reset with `reset_pretending()`.
- Real converter tests skip or adapt when an extension/binary is unavailable; keep that graceful behaviour.
- The Gd converter tests need GD with webp support, which neither the local PHP nor the
  `webp-convert-dev` image has (`imagewebp()` is missing). Run them with an image that has
  it - on this machine `webp-express-wordpress:php8.3-fpm` works:

  ```bash
  docker run --rm -v ${PWD}:/app -w /app webp-express-wordpress:php8.3-fpm php vendor/bin/phpunit tests/Convert/Converters/GdTest.php
  ```

  The Windows-host `vendor/` works fine inside the Linux container.
- To guard that a converter takes care of GD warnings itself instead of letting them escape
  (see #342 and #343), register a recording `set_error_handler` around the call and assert
  that it received nothing. Making the handler throw instead simulates frameworks such as
  Magento 2, which turn PHP warnings into exceptions.
- Beware when running the image-convert test suite: its tests overwrite *tracked* fixtures
  in `tests/images/` (for example `test.jpg.avif` and `test.jpg.png` are regenerated by
  GdTest). Restore them with `git checkout -- tests/images/...` before staging anything
  in that repository.
- The phpunit CLI accepts only one test path argument; extra paths are silently ignored
  (`vendor/bin/phpunit tests/A.php tests/B.php` runs only A). Run one file at a time, or
  point phpunit at a directory.
- External-service tests use environment variables:
  - `WEBPCONVERT_EWWW_API_KEY`
  - `WEBPCONVERT_WPC_API_URL`, `WEBPCONVERT_WPC_API_KEY` (and `..._API0` variants)
- Fixtures live in `tests/images/`; generated outputs use the source filename plus an extension (for example `test.jpg.webp`).
- Clean up generated files or rely on the ignored patterns; do not add binary artefacts to commits.

## Documentation and release

- Developer setup: `docs/development.md`
- Converting guide: `docs/v2.0/converting/introduction-for-converting.md`
- Full option reference: `docs/v2.0/converting/options.md`
- Serving guide: `docs/v2.0/serving/introduction-for-serving.md`
- Older v1.3 docs are historical; prefer v2.0 where it exists.
- CI workflows live in `.github/workflows/`. Many are manually triggered or scheduled; a green local `composer ci` is the best signal before pushing.
- When releasing, update the version string in `AbstractConverter.php`, make sure CI is green, and consider follow-up updates in dependent libraries (`webp-express`, `webp-convert-cloud-service`, `webp-convert-concat`).
