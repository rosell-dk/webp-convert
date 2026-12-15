# Issue triage

Last updated: 2026-12-15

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

## Next release

Nothing planned yet. The next milestone on GitHub is 2.10.0, a feature
release; #289 in the open queue is the first issue in it. Patch releases are
only cut when a small, safe fix is needed.

## Last release: 2.9.8 (2026-12-14)

A small patch released hours after 2.9.7: the bundled-binary self-heal
fix. Released as tag `2.9.8` (commit `fba1c58`); the fix was closed with
milestone 2.9.8.

| Issue | Resolution |
| --- | --- |
| [#368](https://github.com/rosell-dk/webp-convert/issues/368) Self-heal non-executable bundled binaries | Follow-up to #367: with the old fallback binaries removed in 2.9.7, a lost exec bit (Composer zip extraction, Windows copies, FTP uploads) became fatal. Fixed by commit `6662fd7`: the converter checks `is_executable()` and repairs with a best-effort `chmod` 0755, logging a clear warning when it cannot. Regression tests strip the exec bit and verify conversion still succeeds. |

## Previous release: 2.9.7 (2026-12-14)

Goal was to publish the PHP 5.6 compatibility fix and a small set of safe
fixes. Released as tag `2.9.7` (commit `b0e0bd4`); all issues below were
closed with milestone 2.9.7.

| Issue | Resolution |
| --- | --- |
| [#364](https://github.com/rosell-dk/webp-convert/issues/364) PHP 5.6 compatibility | The main reason for the release. |
| [#354](https://github.com/rosell-dk/webp-convert/issues/354) warning logger not guaranteed to be deactivated | Fixed via PR #355; warning logger is now restored in a `finally` block. |
| [#362](https://github.com/rosell-dk/webp-convert/issues/362) `require-public-ip` checks host but not connection | Fixed by pinning the connection to the checked IP. |
| [#365](https://github.com/rosell-dk/webp-convert/issues/365) `require-public-ip` accepts non-global addresses | Additional hardening. |
| [#366](https://github.com/rosell-dk/webp-convert/issues/366) harden `require-public-ip` | Additional hardening. |
| [#328](https://github.com/rosell-dk/webp-convert/issues/328) `mkdir` race condition | Fixed by commit `c4bc526`; a failed `mkdir()` is re-checked with `is_dir()`. |
| [#351](https://github.com/rosell-dk/webp-convert/issues/351) `filesize()`/`rename()` warnings in encoding-auto | Fixed by commit `a66c9e9`; unique temp names per conversion, defensive temp-file selection and guaranteed cleanup. |
| [#367](https://github.com/rosell-dk/webp-convert/issues/367) Avoid cwebp binaries with known vulnerabilities | Added during release preparation: bundled binaries replaced with cwebp 1.6.0 (commit `aacd44b`); the old 0.6-1.2 fallbacks and the FreeBSD/Solaris binaries were removed. |


## Open queue by priority

### P1 - high

None open.

### P2 - medium

| Issue | Type | Labels | Milestone | Notes |
| --- | --- | --- | --- | --- |
| [#338](https://github.com/rosell-dk/webp-convert/issues/338) Very low quality of resulting images on Windows | Bug | `bug`, `needs review`, `priority: medium` | - | Reproduce with Gd on Windows; compare quality handling with the same code on Linux. |

### P3 - low

| Issue | Type | Labels | Milestone | Notes |
| --- | --- | --- | --- | --- |
| [#56](https://github.com/rosell-dk/webp-convert/issues/56) `max-filesize` | Feature | `enhancement`, `help wanted`, `priority: low` | - | Useful guard against out-of-memory and oversized uploads. |
| [#73](https://github.com/rosell-dk/webp-convert/issues/73) Add support for GIF | Feature | `enhancement`, `priority: low` | - | `gif2webp` exists; decide whether it belongs in this library. |
| [#240](https://github.com/rosell-dk/webp-convert/issues/240) Stream wrappers in destination path | Feature | `enhancement`, `priority: low` | - | S3/stream-wrapper support. The restriction is intentional for security; needs a careful design. |
| [#289](https://github.com/rosell-dk/webp-convert/issues/289) New option for adjusting auto-limit | Feature | `enhancement`, `help wanted`, `priority: low` | 2.10.0 | Planned feature; keep out of patch releases. |
| [#342](https://github.com/rosell-dk/webp-convert/issues/342) `gd-webp encoding failed` | Bug | `bug`, `needs review`, `priority: low` | - | Needs a sample image and converter log. |
| [#343](https://github.com/rosell-dk/webp-convert/issues/343) GD empty input / JPEG library error | Bug | `bug`, `needs review`, `priority: low` | - | Needs reproduction; likely invalid/empty source file. |
| [#344](https://github.com/rosell-dk/webp-convert/issues/344) libpng iTXt warning | Bug | `bug`, `priority: low` | - | Likely a libpng/GD issue; handle or document if it becomes noisy. |
| [#347](https://github.com/rosell-dk/webp-convert/issues/347) None of the converters are operational (PHP 5.6) | Bug | `question`, `needs review`, `priority: low` | - | Support issue; needs converter checks/logs. Only tangentially PHP 5.6-related. |
| [#352](https://github.com/rosell-dk/webp-convert/issues/352) Use `X-Accel-Redirect` instead of `readfile` | Feature | `enhancement`, `idea`, `priority: low` | - | Performance improvement for serving originals. |
| [#356](https://github.com/rosell-dk/webp-convert/issues/356) WebP to WebP support | Feature | `enhancement`, `priority: low` | - | Needs an API/format decision. |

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
| [#328](https://github.com/rosell-dk/webp-convert/issues/328) `mkdir` race condition | Fixed by commit `c4bc526`; included in 2.9.7. Closed on 2026-12-13. |
| [#351](https://github.com/rosell-dk/webp-convert/issues/351) `filesize()`/`rename()` warnings in encoding-auto | Fixed by commit `a66c9e9`; included in 2.9.7. Closed on 2026-12-14. |
| [#363](https://github.com/rosell-dk/webp-convert/issues/363) Ignore images in `node_modules` | Closed on 2026-12-14 as out of scope: the scanner behaviour belongs to WebP Express, not this library. |
| [#367](https://github.com/rosell-dk/webp-convert/issues/367) Avoid cwebp binaries with known vulnerabilities | Bundled binaries replaced with cwebp 1.6.0 (commit `aacd44b`); included in 2.9.7. Closed on 2026-12-14. |
| [#368](https://github.com/rosell-dk/webp-convert/issues/368) Self-heal non-executable bundled binaries | Fixed by commit `6662fd7`; included in 2.9.8. Closed on 2026-12-14. |

## Applying the triage

Issue types and labels can be set with the GitHub CLI:

```bash
gh issue edit 289 --repo rosell-dk/webp-convert \
  --type Feature --add-label "enhancement,priority: low" --milestone 2.10.0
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
