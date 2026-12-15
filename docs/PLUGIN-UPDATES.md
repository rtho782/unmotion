# Unraid plugin updates

Author: Richard Skinner

## Storage change in 0.5.5

Enable user shares on each host. Leave `/mnt/user/appdata/unmotion` free for automatic setup. If the folder already exists, only a verified match to this host's flash configuration is accepted. The installer will not merge files or offer a path picker. If the array is stopped, setup waits for the array. Keep the folder on one local volume and back it up together with flash. The first write converts each existing checkpoint without reseeding. Export logs before a reboot. Read [the backup and recovery instructions](APPDATA.md) before upgrading or restoring. Do not downgrade after converting a journal.

## Current upgrade/removal checks

Community Apps and both feeds offer **stable 0.5.5** (`2026.12.15.01-0.5.5`). Beta installations keep their opt-in URL for future prereleases. Wire protocol 7 is unchanged. Live migration needs matching 0.5.5, live capability4, native-data1, native1, `liveOptionsVersion: 1` and explicit administrator-equivalent trust on both hosts. Normal completion/ordinary return needs `liveNormalVersion: 1`; otherwise-supported ordinary operations retain their separate capability gates. Update both peers before a live move. The installer checks retained preparations/partial records before incompatible boundaries; legacy data is never adopted as current mutation authority.

Finish/reconcile operations, wait for cleanup workers and pause replication before updating. A normal completed owner needs no shutdown solely for an update. For still-managed owners, the installer must verify the original admission and a compatible fence. If it refuses, read the reason and arrange a safe power-off if necessary. No process is adopted. Active recovery-managed guests still require shutdown. Uninstall refuses unresolved recovery/live ownership, retained replicas or incomplete retirement/seed/live cleanup. Use the paired removal workflows rather than deleting records. Separating uninstall from explicit settings purge remains future work.

## Discovery advertisement permissions (0.4.4 onward)

The startup script atomically publishes the complete public `/etc/avahi/services/unmotion.service` advertisement with mode `0644`, then uses Avahi's own reload command. This repairs an existing root-only advertisement and also covers fresh creation after a boot or package installation, without a window where Avahi reads an incomplete or unreadable file. The private startup umask remains `077`; pairing keys, configuration and runtime state are not made public. No host or VM reboot is needed to apply this update. Protocol 7 remains compatible with 0.4.2 and 0.4.3; normal upgrade safety checks still apply.

## Installer housekeeping (0.4.3 onward)

unMotion 0.4.3 requires Unraid 7.3.2 or later. Historical 0.4.2 descriptors are not rewritten.

The package installs `post-hooks/unmotion-package-cache` alongside (without changing) Unraid's existing plugin-manager hooks. Only successful `install` or `update` events for `unmotion.plg` trigger pruning, after descriptor registration and the installer's successful service restart. Check, download, remove, failed and other-plugin events do nothing.

The hook reads the registered descriptor, verifies that its SHA-256-protected cache package matches the installed application version, and removes only recognized older unMotion TXZ files directly inside `/boot/config/plugins/unmotion/packages/`. It keeps the current archive for offline boots, newer or equal-version archives, unknown names, symlinks, hardlinks and directories. It does not touch settings, logs, credentials or VM/replica storage. A missing/corrupt package, redirected cache, concurrent cleanup or descriptor change retains remaining downloads and reports a skipped cleanup without failing the installed plugin. Removed downloads can be retrieved again from their original GitHub releases. An offline cached boot can run the same idempotent cleanup.

Cleanup takes effect when 0.4.3 is installed; publishing a release does not itself modify hosts.

Validation on 2026-10-04: 62 cleanup assertions and the complete Linux `scripts/verify.sh` suite passed, including PHP, Bash, Node and privileged isolated tests. Both disposable Unraid 7.3.2 hosts passed native 0.4.2-to-0.4.3 upgrades, with cache pruning, current-package preservation, unchanged settings/keys, protocol-7 pairing and native-fence readiness verified. Native FILE-processor fixtures cover fresh/cached/offline/error paths without rebooting hosts. The real installer test caught and corrected Unraid's omitted empty error argument; both omitted and explicitly empty arguments have regression coverage. See [verification details](../VERIFICATION.md).

## Stable channel (0.4.0 onward)

Stable releases use https://raw.githubusercontent.com/rtho782/unmotion/plugin-stable/unmotion.plg. Application 0.5.2 uses descriptor `2026.11.14.03-0.5.2` and package token `0.5.2_stable`. Unraid compares PLG versions lexically, so a fixed committed UTC date/sequence leads the semantic version. `RELEASE_ID` binds that identifier; rebuilds never read the clock. The application UI/Git tag/release title keep 0.5.2. Both feeds may serve this stable package, differing only in their own `pluginURL` to retain the chosen channel.

Publish and verify the appropriate GitHub release and assets before advancing a feed. Each feed must match its advertised release's descriptor and SHA-256-pinned TXZ. The current beta package differs from stable; advancing beta must not change the stable feed or Community Apps installation channel. When both channels deliberately offer the same stable package, the beta descriptor may differ only in its embedded `pluginURL` to preserve the user's opt-in track; validate that exact one-field difference in that case. To deliberately change tracks, install the chosen feed through Plugins. Never edit an installed version to simulate an upgrade.

VMs using the supported numeric OVMF `X-PciMmio64Mb` setting require 0.4.9 or later on both peers. It is an optional protocol-7 capability; ordinary VM compatibility is unchanged. An unsupported destination is rejected during fresh preflight/worker validation before transfer. See [firmware syntax and limitations](OVMF-FIRMWARE.md).

New pairings require 0.4.7 or later on both hosts. An initiating 0.4.8 host displays the Ed25519 fingerprint for explicit acceptance, with optional manual comparison. Existing protocol-7 pairings remain usable. See the [pairing guide](PAIRING.md) and [storage safety guidance](SECURITY-047.md).

## Initial feed-branch rename

Before CA submission, the owner requested removal of the development prefix from both feed branches. This is a deliberate metadata-only exception to descriptor byte identity: the initial 0.4.0 feed descriptor changes only its pluginURL, retaining the exact released payload and version. Original GitHub release assets and tags are not rewritten. The CA template initially pinned the corrected feed descriptor, not the historical asset; this pinning was superseded by the URL-identity correction below. New packages use the clean URLs from the builder.

Existing owner installations receive a backed-up, URL-only edit of their installed descriptor; no package installation, service restart or VM operation is required. Users of historical release assets must similarly update the feed URL. Do not rename or delete feeds with external installations without a compatibility migration.

The following beta-channel notes remain relevant for explicit prerelease installations.

Explicit beta installations use this pluginURL after the branch rename:

https://raw.githubusercontent.com/rtho782/unmotion/plugin-beta/unmotion.plg

Unraid reads the installed descriptor's pluginURL when checking for updates, downloads the candidate to /tmp/plugins/unmotion.plg and compares version strings. Its normal Plugins-tab update then runs the candidate installer. The stable installed name remains unmotion.plg; settings, pairings and job state are preserved by the upgrade.

The dedicated plugin-beta branch contains the released installer, not unfinished package source. Apart from the explicit initial URL-only migration above, publish the tagged GitHub prerelease and its PLG/TXZ assets first, then advance that branch to the byte-identical PLG. Do not replace published release assets to deliver later code changes; increment the release version.

One owner-authorized exception was made for 0.4.1-beta2 before reported external adoption: its Plugins-tab heading was reduced from H1 to H4 without changing application behavior. The source tag, PLG/TXZ assets, checksum file and beta feed were refreshed together; the original source commit and local artifact backups were retained. This does not establish a general same-version update mechanism: an existing beta2 installation will not discover the cosmetic refresh as a newer version, and caches can briefly serve the original descriptor.

## Running migrated VMs during an update

**Stable 0.5.5:** normal completed owners do not require shutdown solely for update. An older owner that is still managed cannot use the historical beta5-to-beta6 transition into a different target fence graph. Settle work and read the exact Plugins-console refusal; do not delete fences or rewrite admissions. See [the 0.5.5 upgrade tests and limits](QUALIFICATION-0.5.5.md).

**Stable 0.5.2:** preserves beta6's pinned complete-graph transition and normal-completion logic unchanged. After normal completion a VM has no active live-owner marker/admission or former-peer native-start dependency. Still-managed owners need their original admission and current libvirt/QEMU lifetime; unknown fencing changes remain blocked. Recovery deliberately armed later uses separate rules. Both peers must be upgraded before older owners can normalize. See [workflow/qualification](NORMAL-LIVE-COMPLETION-BETA6.md) and [stable promotion scope](RELEASE-0.5.2.md).

**Beta 0.5.2-beta5:** a settled live-migration owner may remain running when the target installer proves its native fencing code is unchanged and its existing QEMU admission is still exact. No new owner/admission is created. Retired source copies remain fenced. Finish/reconcile active work and pause replication first; update both peers before attempting another live migration. See [behaviour, actual upgrade tests and limits](RUNNING-OWNER-UPGRADE-BETA5.md).

Missing/corrupt admission, incompatible fencing-code changes, pending hand-back and unresolved live work still block this exception. Active recovery-managed guests retain their shutdown requirement; uninstall rules are unchanged. Read the specific reason now printed in the Plugins console rather than bypassing the guard. Stable 0.5.0 does not include this running-owner upgrade exception.

## Release procedure

1. Run verification and the disposable Unraid lab tests.
2. Build the release, publish the tag and GitHub release (prerelease for beta), upload the TXZ, and verify its downloadable SHA-256 before publishing the PLG. The PLG references `/releases/download/<public-version>/<package-name>` and Unraid checks its `<SHA256>` before running `upgradepkg`. It reuses a matching cached package at boot; an unavailable or mismatched download must block installation, not trigger a fallback.
3. In a separate clean checkout of the feed branch, copy that release's descriptor to unmotion.plg. Keep author metadata exactly Richard Skinner.
4. Run `php scripts/check-release-feed.php candidate.plg current-feed.plg` for each feed. It requires increasing installer IDs and application versions, or an exact-byte idempotent retry. A later date must never move a newer beta feed backwards to an older application. Commit and push without force-pushing; never regenerate a different package just for the feed.
5. Check the raw feed hash against the published PLG. Run plugin check unmotion.plg on a lab host and exercise plugin update unmotion.plg from an older version.
6. Fetch the public Community Apps `unmotion.xml` and stable PLG. Parse both and verify that the template's `PluginURL` exactly equals the PLG's `pluginURL` and the raw stable feed URL. Confirm HTTP success, XML validity, minimum Unraid version and exact author. Do not replace the template URL with a commit/tag pin or GitHub blob page.

The beta feed is opt-in through installation of the beta descriptor. It does not follow GitHub's latest-release redirect, which is unsuitable for selecting this prerelease channel.

## Community Apps packaging adjustment (0.4.1)

Following the Community Apps review, the owner authorized a descriptor-only refresh of both feeds and the CA stable pin. It replaces the base64 payload with a normal HTTPS release-asset download and SHA-256 check. The existing `0.4.1` tag, release assets, application version, archive bytes and installed package cache name remain unchanged. The TXZ SHA-256 is `b204544872403925e1c2ab64daf15851f44a2ddcd0817fe0dddc67e209322a0b`.

This is an explicit packaging-only exception to descriptor byte identity, not a same-version software update. The original release PLG remains a historical artifact; use the stable feed or current CA template for the reviewed download-based installer. At the time of that packaging-only adjustment, installed 0.4.1 hosts saw no newer version and needed no reinstall. Subsequent releases use the download-based builder and normal publish-assets-before-feeds procedure above.

## Community Apps URL identity correction — 2026-10-07

The Community Apps maintainer reported that the template URL must exactly match the PLG's own `pluginURL`. The commit-pinned raw URL served the correct installer but did not match that identity. The template now uses `https://raw.githubusercontent.com/rtho782/unmotion/plugin-stable/unmotion.plg`, matching the stable descriptor. This is a catalogue-metadata correction, not a new application release: 0.4.3, both installer feeds, TXZ/PLG assets and installed hosts remain unchanged. The maintainer advised allowing up to four hours after the XML change for catalogue inclusion; this is not confirmation that the app is already visible.

## Existing installations

Historical 0.4.0-beta2 and earlier descriptors have no pluginURL. They cannot discover an update until bootstrapped. Install the current chosen channel once manually, preserving the installed name `unmotion.plg`. Historical 0.4.1 beta descriptors already contain the beta feed URL; installing the current stable descriptor graduates them to stable updates.

For a 0.4.1-to-0.4.2 upgrade, follow the [protocol-7 maintenance prerequisites](SECURITY-042.md): complete or remove old preparations while both peers still run the old version, pause replication, wait for active jobs/cleanup, shut down recovery-managed VMs and upgrade both hosts together. Preserve unresolved authority and partial data. The installer refuses an unsafe upgrade rather than bypassing these checks.

Never edit the installed version string to simulate an upgrade. Tests should use the real older package. Unraid's package manager may skip a same-version test build even when the plugin descriptor is forcibly reinstalled; in the disposable lab, explicitly reinstall the exact candidate TXZ and verify installed source hashes when testing successive candidates.

Allocate a unique `YYYY.MM.DD.NN` ID for every release, incrementing the two-digit sequence for same-day releases and never reusing an ID. Keep beta-to-stable IDs increasing and test double-digit public versions independently of date ordering. Historical `0.x` descriptors sort before the 0.4.3 date-prefixed installer; package upgrades still use their existing version ordering.
