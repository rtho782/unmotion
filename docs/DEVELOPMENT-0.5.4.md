# unMotion 0.5.4 — clipboard and verified user-share disks

Author: Richard Skinner. Targeted lab qualification for **[stable 0.5.4](https://github.com/rtho782/unmotion/releases/tag/0.5.4)**. Both feeds use the exact qualified TXZ; the beta descriptor keeps its opt-in update URL. No production access or installation formed part of qualification or publication.

## Clipboard channel

QXL is the virtual video model. VNC is the console connection. The separate internal QEMU `qemu-vdagent` device carries clipboard messages over the guest virtio port `com.redhat.spice.0`, even without a SPICE graphics server. unMotion admits the normal clipboard/mouse settings only; arbitrary endpoints or additional channel options are not admitted. The supported guest clipboard settings are bound to the incoming native-start permit.

QEMU disables native vdagent migration for virtual machine types **older than 10.1**, even under a newer installed QEMU binary. Update the virtual machine type and fully stop/start before live migration with this channel, or use a supported Cold/Warm Move. The plugin does not change a running guest's virtual machine type or silently strip its clipboard. Ordinary transfers of the channel require a destination advertising clipboard capability. See [QEMU's 10.0 compatibility rule](https://github.com/qemu/qemu/blob/v10.2.3/hw/core/machine.c#L46-L53).

## Verified source aliases

An ordinary Unraid shfs `/mnt/user/<share>/…` source disk can pass live preflight if all evidence agrees: exactly one canonical local file with the same share-relative path, Unraid's backing location, no links or competing VM references, and the same regular file open for writing by the exact running QEMU process. The job keeps the original configuration hash and its independently verified direct file/identity. It rechecks before source authority, in the paired callback, and before launching native transfer. This is not support for a QEMU writing through an unresolved FUSE path, `/mnt/user0`, arbitrary network mounts, links, duplicate share contents or shared writable disks.

Only the in-memory source contract is normalized. The source VM definition and existing disk I/O are not rewritten. The receiver provisions fresh **direct pool** paths and uses them in both active and saved destination XML. Cleanup still requires exact admitted physical identities, owner proof and current local reference checks. It never deletes via a user-share path. Changes in backing or ownership fail closed. A cancellation restores ordinary source control only once the exact source is proven and release of its temporary fence is safe.

Wire protocol 7 and the native live ABI remain unchanged. Live transfers require matching 0.5.4 peers; this build changes native fencing code and offers no unreviewed hot-upgrade transition for older still-managed owners. Physical passthrough, read-only cloud-init data disks, pool-resident NVRAM and other follow-up work are out of scope.

## Qualification

- Both full regression suites passed, including 31 new clipboard/source-alias cases, on DEV01 (Unraid 7.3.4) and DEV02 (7.4.0). Both installed the same private package through the normal guarded installer. All 123 runtime files and the complete nine-file fencing dependency graph were verified; neither host was rebooted.
- A disposable guest with QXL/VNC and the clipboard device was rejected on i440fx 9.2 before any migration job. On i440fx 10.2 it was separately rejected when bare QEMU actually opened two disk files through shfs. The same two `/mnt/user` XML paths passed fresh proof when the stock Unraid wrapper opened the exact physical backing files.
- **DEV02 → DEV01:** migrated a writable raw disk and qcow2 disk with both source paths declared under `/mnt/user`. Destination running and saved XML used direct pool paths. The guest retained its boot ID, live writer and canary. VNC-to-guest and guest-to-VNC text were verified by exchanging unique tokens through the real VNC and virtio protocols before the move and after reconnecting on DEV01. The exact two obsolete physical source files were automatically cleaned.
- **DEV01 → DEV02:** repeated with direct-pool source disks. The guest kept its original boot and writer, clipboard exchange worked again after reconnecting, and normal completion and exact two-file cleanup passed. Both jobs revoked and closed their disposable credentials. The fixture is now off as a normal VM on DEV02; the non-owner is undefined and fenced. The final audit found 20/19 unrelated VM definitions unchanged.

This was a fresh text clipboard exchange after console reconnect, not a guarantee that a connected console or prior clipboard contents survive a move. The lab exercised i440fx 10.2 for the positive move and 9.2 for denial, with full isolated tests for the other XML rules. No fresh TPM/BitLocker, physical-host, live cancellation, or host-loss campaign was performed.

Qualified installer ID: `2026.12.08.01`. TXZ SHA-256 `4967e1532cefb7a50fa36097deafd2ca65b8a4bc5940e772ea57f97764079f73`; stable PLG SHA-256 `2bd0f98f6763b0bbc619dac564a38ae73b41353ff343b11a25bbbb2726bea7fd`. The stable release uses those exact bytes without rebuilding.
