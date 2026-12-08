# unMotion 0.5.3 qualification

Author: Richard Skinner. Targeted lab qualification for **[stable 0.5.3](https://github.com/rtho782/unmotion/releases/tag/0.5.3)**. Publication uses the exact qualified TXZ and stable PLG; the opt-in beta feed uses the same TXZ with only its descriptor URL changed.

## Scope and final package

Tests used backed-up disposable Linux file/zvol and Windows TPM/BitLocker guests on DEV01 (Unraid 7.3.4) and DEV02 (7.4.0). DEV01 was not rebooted or upgraded. No production guest/application was changed. Starting DEV02 required only its exact outer VM startup and correction of its licensing-USB saved port; this was not a production migration test.

The final candidate is C12, application 0.5.3, installer ID `2026.12.07.01`:

| Artifact | SHA-256 |
| --- | --- |
| `unmotion-0.5.3_stable-noarch-1.txz` | `1d7ccc6e76040ebcd2f5efde48bf7b35f01ba2ef8a05d39ee571e8c79fc194a4` |
| `unmotion-0.5.3.plg` | `fff0b6267868cc348dcf36a74321594a0861b007485dcb9041353683df040b35` |

Package inspection verified all 119 source package files, 123 regular archive entries, intended Linux permissions, the Linux amd64 native connector and all eight pinned native-fence dependency hashes. The Go 1.27.4 Linux build reproduced the connector cross-build byte-for-byte. Both hosts' 121 installed runtime files matched the candidate; canonical installer descriptors and cached TXZ matched these exact hashes. The installer downloads an external SHA-256-pinned package rather than embedding it.

## Results

| Area | Evidence and result |
| --- | --- |
| Isolated regressions | Both full final-candidate suites passed, including package, PHP/JavaScript, native admission, options, media, ejection, lifecycle, replication, migration and UI checks. No missing-tool skips. New options/media/ejection cases total 47/35/14; replication-incarnation cases total 62. |
| Writeback file disks | Actual mixed raw/qcow2 roundtrip with a manual live writer. Guest boot, writer identity and canaries survived; writeback stayed unchanged and destinations became NORMAL without reboot. No `--unsafe`. |
| CPU placement | Actual unpin and destination CPU-set moves, including observed QEMU-thread affinity. Shares/period/quota were preserved. Invalid destination CPU selection was rejected; isolated checks cover binding changes and equivalent range formatting. |
| Zvols | Actual writeback roundtrip with live writer/canary continuity, selected CPU set then unpinning, normal completion and exact automatic source cleanup. Final-candidate return and cleanup passed after fixing the ended-cycle interlock. |
| ISO mapping/copy | Actual matching destination-media mapping and restricted paired-rsync copy, SHA-256 verification, native start and normal cleanup passed. Copied ISOs remained as independent library files. Isolated checks cover path/identity/replacement, source file descriptors, links, quota/capacity, upload/seal replay and denial of general VM ownership through media-only reservations. |
| Explicit ejection | Two actual two-CDROM moves ejected active and persistent source media and recorded both outcomes. Source ISO files remained. Exact-worker-loop isolated fault tests cover cancellation and partial second-drive refusal without reinserting an already ejected first drive. |
| Cancellation | Actual native disk-copy cancellation after staging a large ISO preserved the original source boot/writer/canaries and NORMAL state. Disposable credentials were revoked and reviewed receiver VM-storage cleanup completed; copied library media remained. |
| Deadlines | A deliberately throttled job stayed authorised with its original credential/observer at 33 minutes and completed at about 2025 seconds. Changing defaults to 5/1440 minutes after admission did not change its 3600-second job limit. A separate 300-second job was aborted by libvirt at its deadline, preserving source continuity; keys and partial receiver cleanup settled. The 24-hour endpoint was checked in isolated bounds tests, not a 24-hour transfer. |
| OVMF and Windows | Actual Windows writeback/TPM/active-BitLocker live roundtrip with numeric OVMF setting 65536. Original guest kernel boot/manual writer, TPM EK, protector identities and OS/data canaries survived. Protected cold boot required no recovery key. Isolated tests reject malformed, extra or unbound firmware overrides. |
| Ordinary workflows | Final-candidate Cold Move, online Warm preparation and powered-off cutover return passed with canaries and normal ownership. Existing historical target directories were not overwritten. |
| Replication lifecycle | Final-candidate full and incremental ZFS points passed. Active and merely paused policies blocked live admission. End/delete removed the exact replica/source bases, retained history and allowed a fresh live preview without disturbing the running source. |
| Start fencing | A retired non-owner with a temporary definition and independent empty disks was denied by the public hook before QEMU started. Its fence was unchanged and the temporary definition was removed. |
| Updates and boot | Normal migrated owners kept original QEMU/guest continuity through guarded candidate updates. DEV02 cleanly rebooted on 7.4.0, restored the exact candidate from cache and passed runtime/service/fence audits. DEV01 remained on its original 7.3.4 boot. |
| Browser | Visible in-dialog invalid-deadline error, disabled Start after edits, fresh recheck and explicit source-ejection wording were verified. No migration was launched from this visual review. |

## Corrections made during testing

- Normalize blank CPU XML text before hashing admitted tuning, so libvirt's indentation does not cause a false native-start refusal. Values and changed tuning remain checked.
- Compare media-source identity using the native QEMU identity format, with fresh process/start evidence rather than an incompatible service-process adapter.
- Replace blanket ended-replication blockers in live admission, cleanup and legacy hand-back with the existing strict completed-cycle proof. A disabled policy alone or an `ENDED` label is insufficient: exact identities, paired acknowledgement/token/storage hash, idle recovery and absent retirement worker are required. Historical records are not deleted to bypass the interlock.
- Put option errors inside the visible migration dialog, and keep new controls left-aligned.
- Normalize package permissions and include only complete reviewed fence transitions targeting the actual package. No transition for changed fencing code was invented.

## Evidence boundaries

Final C12 differs from C10 in only `live-engine.php`, `live-cleanup.php` and `live-ordinary.php`, for strict proven-ended-cycle guards. The other 120 regular archive entries, including native transport, TPM, media, deadlines, UI and the full fence graph, have identical bytes and modes. Windows/media/deadline/browser results above are inherited unchanged-component tests from C10 or its identical predecessors, not fresh C12 Windows live runs. Both full isolated suites, zvol return/cleanup, ordinary migration, replication lifecycle, native start denial and cached boot were exercised on C12.

The attempted real guest CDROM lock and worker-PATH fault injection did not cause an ejection refusal; those moves completed normally. Partial-ejection failure coverage is isolated exact-worker-loop evidence. The large-ISO watcher missed the upload window: cancellation was tested after sealing during native disk copy, not during an in-flight ISO upload. Do not infer those unperformed tests passed.

This campaign does not certify physical power cuts, every handover failure window, a NIC-offline boot, 24-hour wall-clock transfers or production performance. The extended transfer was deliberately throttled for lifetime testing, not benchmarked. Cached reboot kept networking connected; the unpublished package was nevertheless restored byte-exactly from its local cache. After VM Manager startup, native-fence readiness can lag until the automatic lifecycle probe/retry succeeds; operations remain fail-closed meanwhile, with no manual proof or libvirt restart used.

## Final state and release decision

Both arrays are licensed/started, two plugin daemons per host are healthy and no migration workers remain. All disposable guests are off: file and Windows owners on DEV02, zvol owner on DEV01; non-owner definitions are absent and fences/history remain. Nineteen/17 unrelated VM definitions/states, 15 protected file hashes per host, pairing identities/key files and 29/12 pre-existing policy/retirement/recovery files passed final comparison. Temporary settings were restored and exact private observer hooks removed. All 15 distinct migration credential records per host were revoked/quiesced before reboot; no disposable SSH authorizations remain. DEV02's reboot naturally cleared its transient run records, with preboot revocation evidence retained.

Backups, historical journals/fences and separately retained ISO libraries remain in the lab. Publication did not rebuild the package or install it on production. The [0.5.3 changes](DEVELOPMENT-0.5.3.md) and [update guidance](PLUGIN-UPDATES.md) state compatibility and unchanged limitations.
