# Concurrent Warm Move preparation

Author: Richard Skinner

unMotion permits independent preparations from one source host to transfer concurrently. The compatibility lock is shared by these workers, but still excludes an older worker holding an exclusive lock.

This covers prepare, update and resume workers. With matching protocol-7 peers, independent Warm Move cutovers can also run concurrently; cold moves, destination overwrite, copying attached ISOs and peers without parallel-cutover capability wait cancellably for exclusive access. See [cutover reservations and resource checks](WARNINGS-AND-PREFLIGHT.md#concurrent-cutovers). Simultaneous operations on one VM or overlapping storage remain blocked. Preparation bandwidth limits apply **per worker**, not to the combined traffic or final cutover. Concurrent transfers compete for disk/network throughput and capacity; free-space preflight is not a reservation of pool bytes against other writers.

## Guardrails

- A source-side admission transaction checks requests and records storage claims before launch. Simultaneous requests wait up to 60 seconds for this check, then ask for a retry if it remains busy, without failing an existing transfer. The lock is not held for transfer duration.
- The existing per-VM lock remains shared with migration, clone and replication workers. A per-seed worker lock rejects duplicate processes without writing FAILED into the active seed record.
- Queued/active prepare, update, resume and remove requests cannot overwrite the same seed's request/state. The worker records its PID; the launcher no longer writes a stale STARTING record over worker progress.
- Source-side seed records reserve dataset identities, mount paths and individual image paths. Shared datasets remain supported for different files; overlapping disks, directory descendants, known FUSE aliases and hard-linked files are detected. A retained or partial destination remains reserved until its prepared copy is removed.
- Destination claims compare the peer's durable host ID as well as its local pairing-record ID. Worker mappings are checked against admission claims before new snapshots/transfers, detecting intervening VM/storage-setting changes.
- Both peers require protocol 7. Finish or explicitly remove old prepared/partial transfers before upgrading from 0.4.1; legacy unowned destination state is preserved and blocked from implicit adoption. Existing legacy record metadata can still be used for collision checks, not as permission to mutate the remote storage.

These reservations coordinate seeds admitted by the **same source host**, not independent administrators or unrelated source hosts. They do not create a distributed storage lock, expand support for shared writable guest disks, or make out-of-band XML/storage edits safe. Existing destination conflict checks, readonly prepared storage, UUID checks, shutdown/final-delta cutover and resumable-receive preservation remain in force.

## File image verification (beta)

The beta permits raw/qcow2 images to grow during online Prepare and Update. The destination length must match rsync's single-file transfer statistics; malformed statistics, truncated destinations and transfer errors still fail. A powered-off seed also requires an unchanged source length.

Online image seeds are provisional, not independently bootable backups. Cutover powers off the source and forces the final mutable-image delta even when size/timestamps match. It verifies the stable source and destination lengths before proceeding to VM definition/start. This can read the whole image even when few blocks changed; the delta transfer still avoids sending matching blocks. ZFS snapshots, holds and resume-token handling are unchanged.

## Tests

`tests/seed-concurrency-regressions.php` covers independent admissions, same-VM conflicts, source/destination path overlaps, peer aliases, retained/partial reservations, legacy records, hardlinks, FUSE aliases, worker mapping changes, duplicate-worker guards and explicit POST gates. See `VERIFICATION.md` for the live lab results and their limits.

## Removing a preparation that never started

**Archive failed record** handles verified never-started FAILED records without requiring storage to exist. It archives the exact record directory under `/boot/config/plugins/unmotion/archived-seeds/`, retaining the metadata and any legacy logs in that directory. Export new worker logs from RAM before a reboot. It does not contact a peer or remove any VM, disk, snapshot or receive state in this record-only path. The archive-only request is revalidated under locks and cannot fall through to prepared-storage removal if the page is stale. Other preparations retain the separately confirmed Remove action.

New preparations record a pre-storage flag and boot identity. Before taking a snapshot or beginning a copy, the worker must persist the storage-started flag. A pre-storage flag from another boot is not accepted as proof. Legacy lock-rejected records are recognised only by a restricted set of pre-transfer files, with no generation, pending snapshot, storage manifest contents or capability/inventory artifacts. Unexpected files, links, evidence of partial transfers, non-FAILED states and active worker/VM locks exclude record-only archival. Empty manifests alone do not authorise it; other cases retain normal cleanup safeguards.

Archives are local recovery/audit evidence, not anonymised reports. They are kept outside the active seed listing and are not automatically pruned. Retrieve their logs manually if needed; do not restore a seed into the active directory without checking current VM/storage ownership first.

## Prepared-storage cleanup (beta)

The current beta requires protocol 7 and `seedCleanupVersion: 1` on both peers for normal prepared-copy removal. **Remove** explicitly removes that preparation, including its partial receive state, not the source VM or writable disks. The destination first verifies the original authenticated reservation, VM absence/references and all exact storage identities. Foreign snapshots/holds/clones/children or changed files block cleanup before deletion. Successful destination cleanup is journaled and acknowledged before any source seed base is released; lost replies and interrupted partial cleanup can be retried.

An error becomes **CLEANUP_BLOCKED**, retaining the original preparation outcome (for example READY) separately from the failed cleanup. Fix the displayed blocker and retry Remove. Successful cleanup archives the source record/logs outside the active list. Legacy protocol-5 or unproven ownership is reported without contacting the peer for deletion; matching names/paths are not ownership and there is no automatic adoption tool. The verified never-started archive-only path above remains separate.
