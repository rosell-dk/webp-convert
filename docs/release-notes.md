# 2.9.8 (upcoming)
This patch release makes the bundled cwebp converter self-healing when the executable bit is lost in distribution.

**Fixes**
- Self-heal non-executable bundled binaries (#368) — before executing a supplied cwebp binary, the converter now checks is_executable() and, if the exec bit was lost (Composer zip extraction, copies made on Windows, FTP uploads), repairs it with a best-effort chmod to 0755. A clear warning is logged if it cannot be repaired. This prevents "Permission denied" (return code 126) failures, which became fatal in 2.9.7 because the older fallback binaries were removed. Regression tests strip the exec bit and verify that conversion still succeeds.

# 2.9.7
This patch release replaces the bundled cwebp binaries with non-vulnerable 1.6.0 builds, fixes a PHP 5.6 parse error in the WPC converter, hardens the require-public-ip option, and fixes race conditions in destination-folder creation and encoding-auto temp files.

**Note**
The old 0.6–1.2 fallbacks and the FreeBSD/Solaris binaries were removed and are not replaced by 1.6.0 builds. On those platforms the converter falls back to a system cwebp. The skip-these-precompiled-binaries docs were updated to the new filenames.

**Fixes**
- Replaced all bundled binaries with cwebp 1.6.0, removing builds affected by CVE-2023-4863 and CVE-2023-1999 (#367).
- PHP 5.6 compatibility (#364) — removed scalar parameter/return type declarations from the WPC require-public-ip helpers, which caused a parse error when loading WPC on PHP 5.6. Added a PHP 5.6 syntax regression test.
- Warning logger cleanup (#354, PR #355) — the warning logger is now deactivated in a finally block, so it is restored even when a conversion throws. Thanks @GityaMan.
- Destination folder race condition (#328) — a failed mkdir() is re-checked with is_dir(), so concurrent requests creating the same folder no longer fail.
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