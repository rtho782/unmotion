# unMotion 0.5.3 live migration changes

Author: Richard Skinner. Released in **[stable 0.5.3](https://github.com/rtho782/unmotion/releases/tag/0.5.3)**. Testing used backed-up disposable guests on DEV01 (Unraid 7.3.4) and DEV02 (7.4.0). See [results and evidence limits](QUALIFICATION-0.5.3.md).

## New live-move choices

- **Disk cache:** explicit `none`, `directsync` and `writeback` are eligible for native full-copy migration. Writable disks are still all copied; `--unsafe`, flush suppression, shared writable storage and partial-copy exceptions are not enabled. No cache mode is changed on the source.
- **CPU placement:** the review defaults to no destination pinning. Choose a destination CPU set, for example `0-3,8-11`, to replace individual source vCPU/emulator/IO-thread pins with a common destination set. Ordinary shares and quotas are preserved. Destination CPU availability is checked freshly; guest CPU model/features, topology, identity and vCPU count do not change. Per-vCPU destination pin maps, NUMA, realtime/cache tuning and huge pages are not added.
- **Read-only ISO:** choose matching existing destination files, map each drive to a different matching file, copy to a new job-specific destination ISO directory, or explicitly eject. Matching/copying verifies SHA-256 and size; read-only media is never treated as a writable guest disk. Up to sixteen canonical independent ISO files of at most 64 GiB each are supported. Network media, symlinks and backing chains remain excluded.
- **OVMF:** the same literal numeric `X-PciMmio64Mb` exception already supported by Cold/Warm Move is admitted and bound for live moves. Exact two-argument validation and 0..16777216 MiB bounds are shared; arbitrary QEMU command-line/environment overrides remain blocked.
- **Deadline:** Settings provides a 5..1440-minute default, initially 30 minutes, with a per-job override. The chosen value is saved in the job; changing Settings does not alter existing work. ISO staging has a separate bounded window. Live credential expiry and display-observer windows follow the selected transfer duration plus bounded completion grace. Cancellation remains libvirt-driven; this is not permission for a long guest pause or an indefinitely stalled transfer.

Changing review options disables Start until the user rechecks. Start and the worker repeat fresh checks; a preview is not execution authority.

## ISO details

Destination matching paths must be within that host's configured ISO directory. Copy requires that directory to be a direct physical pool path rather than `/mnt/user/isos`, so ISO and writable-disk capacity can be combined correctly on shared pools with quota checks and headroom. Matching existing read-only media may use the configured user-share path.

Source ISO identity is checked against the running QEMU's open file descriptors. Copy writes use the existing restricted paired rsync transport, with only this receiver job's unsealed ISO destinations admitted. Upload and media sealing hold the same incoming-VM lock. A receiver with unverified media cannot consume a native start permit. After verification, upload authority is withdrawn before the native migration client is launched. No existing ISO is overwritten.

Copied ISOs are retained as library files for the destination VM's future boots. They are not automatically deleted by writable-disk/TPM/NVRAM source cleanup. Interrupted copies remain in the job-specific ISO directory for explicit operator review; do not infer deletion authority from a filename. The job's media plan records the exact paths. A dedicated ISO-library cleanup UI is not introduced.

**Eject is an explicit source mutation.** Starting with that choice ejects from both running and persistent source definitions before migration admission. If another step fails or the operator cancels afterward, the ISO stays ejected; no automatic reinsertion occurs and source ISO files are not deleted. A partial multi-drive ejection failure must be reviewed before retrying.

## Compatibility and unchanged restrictions

Wire protocol 7 and native live ABI4 remain. New live work requires exact matching 0.5.3 peers advertising `liveOptionsVersion: 1`; earlier ordinary protocol-7 capability gates remain unchanged. Old job options are not fabricated: missing deadline fields retain the old 30-minute interpretation. Legacy guarded jobs are not upgraded into the new native worker.

The pure local native hook binds admitted media, firmware setting and CPU placement without invoking libvirt/SSH/HTTP. Ownership, exact disk identity, destination UUID/name conflict, original process/boot evidence, authenticated completion/reconciliation and old-copy fences are preserved. The fencing helper graph changes, so this build does **not** claim a qualified hot-upgrade transition for still-managed older running owners. Normal completed owners retain their existing normal workflow.

Libvirt 12.2.0, matching QEMU/machine/active custom CPU, one live job per host, physical networking equivalence, passthrough exclusion, AMD nested exclusion and recovery/replication interlocks remain. Bridge mapping, concurrency, TPM replication redesign and automatic failover are not implemented here.

## Qualification result

Both full isolated verification suites passed on the final candidate, with no missing-tool skips. Actual lab coverage includes writeback file/zvol moves, CPU unpinning and selected destination sets, verified ISO mapping/copy/ejection, deadline expiry and a transfer lasting more than 30 minutes, Windows TPM/active-BitLocker live roundtrips and protected cold boot, Cold/Warm Move, full/incremental replication and ending its cycle, obsolete-source cleanup, native non-owner start denial and running-normal-owner updates. Browser review confirmed visible validation and recheck behaviour.

Testing found and corrected CPU XML whitespace hashing, running-QEMU media identity validation, stale ended-replication interlocks, modal validation visibility and package mode/transition metadata. Exact package, unchanged-component evidence and the distinction between actual host tests and isolated fault tests are documented in [qualification](QUALIFICATION-0.5.3.md).

DEV01 remained on 7.3.4 without reboot. DEV02 completed a clean 7.4.0 reboot with the exact package restored from cache. Both final audits passed: unrelated guests, protected settings, pairing identities/keys and historical policy files were preserved; disposable guests are off and no transfer credentials, workers or private observer hooks remain active. Backups, historical fences/receipts and separately retained ISO library files remain.

Release publication uses the exact qualified package. No production application/guest testing or installation was performed; the documented remaining restrictions still apply.
