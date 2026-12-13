# Issue triage

Last updated: 2026-12-13

This page records the current triage of the open issue queue and the release
plan. GitHub is the source of truth for labels and milestones; this document
explains the reasoning and should be kept in sync with the queue.

## How we triage

Every open issue gets:

- an **issue type**: `Bug`, `Feature` or `Task`
- a **priority label**: `priority: high`, `priority: medium`,
  `priority: low` or `priority: backlog`
- topic labels where useful: `bug`, `enhancement`, `question`, `idea`,
  `help wanted`, `needs review`

A milestone is only set when an issue is actively planned for that release.
Patch releases are kept small and safe; new features and refactors do not go
into patch releases.

### Priority definitions

| Priority | Label | Meaning |
| --- | --- | --- |
| P1 | `priority: high` | Release blocker, security issue, data loss or a confirmed regression. Fix next. |
| P2 | `priority: medium` | Confirmed bug or important support problem. Schedule a fix; needs reproduction or a small scoped change. |
| P3 | `priority: low` | Useful improvement or lower-impact bug. Do when there is room. |
| P4 | `priority: backlog` | Parked idea, large design change or refactor. Revisit periodically. |

### Type and topic label mapping

| Issue type | Typical labels | Used for |
| --- | --- | --- |
| `Bug` | `bug`, sometimes `needs review` | Defects, regressions, broken conversions, warnings that affect users. |
| `Feature` | `enhancement`, `idea` | New options, converters, formats and other capabilities. |
| `Task` | `question`, `enhancement` | Support/docs follow-ups, refactors, maintenance and meta work. |
| - | `help wanted` | Maintainer would welcome an external contribution. |
| - | `needs review` | Needs reproduction, a design decision or maintainer review. |

## Current release: 2.9.7

Goal: publish the PHP 5.6 compatibility fix and a small set of safe fixes.
Do not add new features to this release.

Status: implementation complete in the working tree. #328 needs to be committed
and released, then the issue can be closed.

| Issue | State | Notes |
| --- | --- | --- |
| [#364](https://github.com/rosell-dk/webp-convert/issues/364) PHP 5.6 compatibility | Closed | The main reason for the release. |
| [#354](https://github.com/rosell-dk/webp-convert/issues/354) warning logger not guaranteed to be deactivated | Closed | Fixed via PR #355; warning logger is now restored in a `finally` block. |
| [#362](https://github.com/rosell-dk/webp-convert/issues/362) `require-public-ip` checks host but not connection | Closed | Fixed by pinning the connection to the checked IP. |
| [#365](https://github.com/rosell-dk/webp-convert/issues/365) `require-public-ip` accepts non-global addresses | Closed | Additional hardening. |
| [#366](https://github.com/rosell-dk/webp-convert/issues/366) harden `require-public-ip` | Closed | Additional hardening. |
| [#328](https://github.com/rosell-dk/webp-convert/issues/328) `mkdir` race condition | Fix implemented | Regression test added; close after release. See resolution below. |

### Resolution for #328

`DestinationPreparationTrait::createWritableDestinationFolder()` previously used
a check-then-create pattern:

```php
if (!file_exists($folder)) {
    if (!mkdir($folder, 0777, true)) {
        throw new CreateDestinationFolderException(...);
    }
}
```

If two concurrent requests reached this code and the folder did not exist, one
request could create the folder after the other request had passed
`file_exists()` but before it called `mkdir()`. The second `mkdir()` then failed
and the conversion was rejected even though the destination was usable.

The implemented fix treats the folder as created if it exists after a failed
`mkdir()`, and uses `is_dir()` instead of `file_exists()`:

```php
if (!is_dir($folder)) {
    // ...
    if (!mkdir($folder, 0777, true) && !is_dir($folder)) {
        throw new CreateDestinationFolderException(...);
    }
}
```

The regression test is
`tests/Convert/Converters/BaseTraits/DestinationPreparationTraitTest.php`. It
uses a stream wrapper to simulate another request creating the folder between
the `is_dir()` check and the `mkdir()` call. The test fails with the old code
and passes with the fix. Remaining steps: review/commit, run `composer ci`,
release 2.9.7, and close #328.

## Open queue by priority

### P1 - high

None open. #328 has a fix in the working tree and is waiting for the 2.9.7
release; see [Current release](#current-release-297).

### P2 - medium

| Issue | Type | Labels | Milestone | Notes |
| --- | --- | --- | --- | --- |
| [#338](https://github.com/rosell-dk/webp-convert/issues/338) Very low quality of resulting images on Windows | Bug | `bug`, `needs review`, `priority: medium` | - | Reproduce with Gd on Windows; compare quality handling with the same code on Linux. |
| [#351](https://github.com/rosell-dk/webp-convert/issues/351) `filesize()`/`rename()` warnings in encoding-auto | Bug | `bug`, `priority: medium` | - | Confirmed reports. `EncodingAutoTrait::convertTwoAndSelectSmallest()` still calls `filesize()`, `unlink()` and `rename()` without guarding for a missing/failed intermediate file. |

### P3 - low

| Issue | Type | Labels | Milestone | Notes |
| --- | --- | --- | --- | --- |
| [#56](https://github.com/rosell-dk/webp-convert/issues/56) `max-filesize` | Feature | `enhancement`, `help wanted`, `priority: low` | - | Useful guard against out-of-memory and oversized uploads. |
| [#73](https://github.com/rosell-dk/webp-convert/issues/73) Add support for GIF | Feature | `enhancement`, `priority: low` | - | `gif2webp` exists; decide whether it belongs in this library. |
| [#240](https://github.com/rosell-dk/webp-convert/issues/240) Stream wrappers in destination path | Feature | `enhancement`, `priority: low` | - | S3/stream-wrapper support. The restriction is intentional for security; needs a careful design. |
| [#278](https://github.com/rosell-dk/webp-convert/issues/278) cwebp 1.2.0 GLIBC_2.29 error | Bug | `bug`, `help wanted`, `priority: low` | - | Fallback to an older cwebp already works. Static binary/packaging investigation. |
| [#289](https://github.com/rosell-dk/webp-convert/issues/289) New option for adjusting auto-limit | Feature | `enhancement`, `help wanted`, `priority: low` | 2.10.0 | Planned feature; keep out of patch releases. |
| [#342](https://github.com/rosell-dk/webp-convert/issues/342) `gd-webp encoding failed` | Bug | `bug`, `needs review`, `priority: low` | - | Needs a sample image and converter log. |
| [#343](https://github.com/rosell-dk/webp-convert/issues/343) GD empty input / JPEG library error | Bug | `bug`, `needs review`, `priority: low` | - | Needs reproduction; likely invalid/empty source file. |
| [#344](https://github.com/rosell-dk/webp-convert/issues/344) libpng iTXt warning | Bug | `bug`, `priority: low` | - | Likely a libpng/GD issue; handle or document if it becomes noisy. |
| [#347](https://github.com/rosell-dk/webp-convert/issues/347) None of the converters are operational (PHP 5.6) | Bug | `question`, `needs review`, `priority: low` | - | Support issue; needs converter checks/logs. Only tangentially PHP 5.6-related. |
| [#352](https://github.com/rosell-dk/webp-convert/issues/352) Use `X-Accel-Redirect` instead of `readfile` | Feature | `enhancement`, `idea`, `priority: low` | - | Performance improvement for serving originals. |
| [#356](https://github.com/rosell-dk/webp-convert/issues/356) WebP to WebP support | Feature | `enhancement`, `priority: low` | - | Needs an API/format decision. |
| [#363](https://github.com/rosell-dk/webp-convert/issues/363) Ignore images in `node_modules` | Feature | `enhancement`, `question`, `priority: low` | - | Belongs to WebP Express (the `wp webp-express convert` scanner), not this library. A comment was left on the issue. |

### P4 - backlog

| Issue | Type | Labels | Milestone | Notes |
| --- | --- | --- | --- | --- |
| [#99](https://github.com/rosell-dk/webp-convert/issues/99) Pure PHP converter | Feature | `idea`, `priority: backlog` | - | Availability idea; no maintainable pure-PHP implementation yet. |
| [#187](https://github.com/rosell-dk/webp-convert/issues/187) Low priority issues (meta) | Task | `idea`, `priority: backlog` | - | Meta tracker; keep as a reference or close when no longer useful. |
| [#188](https://github.com/rosell-dk/webp-convert/issues/188) Prevent WPC from retrying the same failure | Feature | `enhancement`, `idea`, `priority: backlog` | - | Pairs with #189; needs persistent failure tracking. |
| [#189](https://github.com/rosell-dk/webp-convert/issues/189) Timeouts | Feature | `enhancement`, `idea`, `priority: backlog` | - | Broad design work; see #188. |
| [#212](https://github.com/rosell-dk/webp-convert/issues/212) Dummy file for larger WebPs | Feature | `enhancement`, `idea`, `priority: backlog` | - | Niche serving workaround. |
| [#235](https://github.com/rosell-dk/webp-convert/issues/235) Imagick/blob/GD object input and output | Feature | `enhancement`, `idea`, `priority: backlog` | - | API expansion; needs a concrete design. |
| [#239](https://github.com/rosell-dk/webp-convert/issues/239) How to resize WebP | Feature | `enhancement`, `priority: backlog` | - | Current answer: use `cwebp-command-line-options`. A general resize option is a larger feature. |
| [#256](https://github.com/rosell-dk/webp-convert/issues/256) AVIF | Feature | `enhancement`, `idea`, `priority: backlog` | - | Separate project (`avif-convert`/`image-convert`), not this library. |
| [#292](https://github.com/rosell-dk/webp-convert/issues/292) WebP on demand with Varnish | Task | `question`, `priority: backlog` | - | Integration/support question. |
| [#296](https://github.com/rosell-dk/webp-convert/issues/296) Redirects on NGINX | Task | `question`, `priority: backlog` | - | Documentation/support request. |
| [#331](https://github.com/rosell-dk/webp-convert/issues/331) JSON schema validator for options | Task | `enhancement`, `priority: backlog` | - | Refactor/dependency decision. |
| [#332](https://github.com/rosell-dk/webp-convert/issues/332) Extract JpegQualityDetector | Task | `enhancement`, `priority: backlog` | - | Refactor tied to image-convert/AVIF work. |
| [#333](https://github.com/rosell-dk/webp-convert/issues/333) Extract file handling | Task | `enhancement`, `priority: backlog` | - | Refactor. |
| [#334](https://github.com/rosell-dk/webp-convert/issues/334) Extract abstract converter | Task | `enhancement`, `priority: backlog` | - | Large refactor; overlaps with the image-convert fork. |
| [#341](https://github.com/rosell-dk/webp-convert/issues/341) Advantage over `imagewebp()` | Task | `question`, `priority: backlog` | - | Usage question; can be answered from the docs. |
| [#348](https://github.com/rosell-dk/webp-convert/issues/348) Convert JPEG/PNG to WebP with PHP | Task | `question`, `priority: backlog` | - | Usage/support question. |

## Recently resolved

| Issue | Resolution |
| --- | --- |
| [#329](https://github.com/rosell-dk/webp-convert/issues/329) `WarningLoggerTrait::logLn()` access level | Fixed by commit `fefdb3c` and included since 2.3.1. Closed on 2026-12-13. |
| [#354](https://github.com/rosell-dk/webp-convert/issues/354) warning logger cleanup | Fixed via PR #355; closed for 2.9.7. |
| [#362](https://github.com/rosell-dk/webp-convert/issues/362) `require-public-ip` connection pinning | Fixed and closed; added to milestone 2.9.7. |
| [#364](https://github.com/rosell-dk/webp-convert/issues/364) PHP 5.6 compatibility | Fixed and closed for 2.9.7. |
| [#365](https://github.com/rosell-dk/webp-convert/issues/365), [#366](https://github.com/rosell-dk/webp-convert/issues/366) `require-public-ip` hardening | Fixed and closed for 2.9.7. |

## Applying the triage

Issue types and labels can be set with the GitHub CLI:

```bash
gh issue edit 328 --repo rosell-dk/webp-convert \
  --type Bug --add-label "bug,priority: high" --milestone 2.9.7
```

The priority labels are repository labels:

- `priority: high`
- `priority: medium`
- `priority: low`
- `priority: backlog`

When closing an issue that was fixed in a release, leave a short comment with
the version or commit that contains the fix.

## Maintenance

- Review this page after each release and whenever a batch of issues is
  triaged.
- Keep the tables here aligned with the labels and milestones on GitHub.
- Keep patch-release milestones limited to small, low-risk fixes.
- Move issues out of a milestone rather than delaying a release for
  non-essential work.
