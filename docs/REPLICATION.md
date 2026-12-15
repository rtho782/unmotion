# Scheduled replication transport

## Scope

Scheduled replication maintains verified ZFS recovery points for a VM on a paired Unraid host. The source remains authoritative. The destination stores inert replica objects and metadata, but does not define, mount, expose or start the VM.

A separately capability-gated manual recovery control plane can activate an eligible point; retained replica objects remain inert and read-only, and activation uses exact activation-owned clones rather than modifying them. See [RECOVERY.md](RECOVERY.md).

## Storage boundary

A replication policy is accepted only when every writable VM disk is one of:

- a dedicated ZFS zvol; or
- a raw or qcow2 image in a ZFS filesystem dataset proven to contain only that VM's referenced disk files and no child datasets.

Shared datasets, ambiguous `/mnt/user` paths, non-ZFS images, native ZFS encryption and qcow2 backing chains are hard blockers. Migration can continue to use its sparse file-copy fallback; scheduled replication cannot. unMotion deliberately contains no dataset conversion tool and directs users to the ZFS Master plugin or another purpose-built storage tool.

Destination objects use stable policy/object identifiers rather than source basenames. Filesystem replicas remain `readonly=on`, `mountpoint=none` and `canmount=off`; zvol replicas remain `readonly=on`, `volmode=none` and `snapdev=hidden`. A receive always uses `-u`. The destination does not call `virsh define` during replication. Reservation and recovery-point publication also fail if libvirt already defines any running or stopped VM with the replica UUID; retained definitions from an earlier migration must be moved or explicitly unregistered first.

## Compatibility

Both peers require protocol 7 and the scheduled-replication capability, with replication protocol version 1. A peer without these capabilities is rejected before any source snapshot is created. There is no protocol-5/6 fallback. Upgrade both hosts together using the [security and upgrade guidance](SECURITY-042.md); local cloning does not require a peer.

## Policy and schedule

The allowed RPO values are 5, 15 and 30 minutes, then 1, 2, 4, 6, 8, 12 and 24 hours. The maximum retention count is:

```text
min(24, floor(24 hours / RPO))
```

The scheduler uses integer UTC epochs. It advances to the newest due slot after downtime and performs one run instead of creating a catch-up burst. A pending generation is always resumed before a new generation can be created. Lock contention is a delay, not a failed recovery point.

Policy configuration stays under `/boot/config/plugins/unmotion/replications/`. The source checkpoint and incoming replica manifest live in [appdata/unmotion](APPDATA.md) on their respective hosts, with fixed locators on flash. The first write converts an existing checkpoint. Pause replication and back up both locations together. Progress lives in RAM. Source snapshot properties and GUIDs provide another durable record of the acknowledged base and any interrupted generation.

## Crash-safe generation transaction

Each generation follows this order:

1. Revalidate host identities, peer capability and the recorded storage layout.
2. Record the pending generation and exact source/destination object map.
3. Quiesce through QEMU Guest Agent when supported.
4. Create exact, non-recursive source snapshots and apply policy-specific holds.
5. Thaw the guest on every normal, error and signal path.
6. Transfer each object using full or incremental `zfs send` and resumable `zfs receive -s -u`.
7. Verify every destination snapshot GUID against its source snapshot GUID.
8. Atomically publish the complete destination recovery-point manifest.
9. Atomically commit the new source base and clear the pending generation.
10. Release and destroy only the exact previous source-base snapshots.
11. Prune only exact, owned destination snapshots not selected by retention.

No partially transferred multi-disk point is published. Receive tokens, pending snapshots and holds survive interruption. unMotion never abandons a receive token automatically, never uses recursive snapshot/send operations for an individual VM, and never prunes by wildcard or prefix. A cleanup failure leaves a verified point available and reports the retained object instead of claiming deletion.

## Retention

Historical points live on the destination; the source normally retains only the latest acknowledged incremental base and any pending generation.

Retention divides each UTC day into `N` equal buckets, where `N` is the selected retention count. It keeps the newest verified point in each bucket intersecting the latest 24 hours and always keeps the newest verified point, even if replication has been failing for more than a day. Empty buckets are not backfilled. Transfer completion time does not affect selection; the disk capture epoch does.

When recovery is armed, the destination evaluates recovery eligibility before the source constructs a prune request. If the normal retention set contains no eligible point, unMotion safety-pins the newest eligible point as one additional point. If exact eligibility validation is temporarily unavailable, it conservatively pins the newest published non-replication-only candidate instead. This exception is limited to one extra point and disappears automatically once the configured retention set again contains an eligible point; unarmed policies continue to enforce the selected count exactly.

Failed, partial, GUID-unverified, deleting or cleanup-failed points are not recovery points. Materially future-dated timestamps suppress destructive retention cleanup until the clock is trustworthy again. Foreign ZFS holds are never released.

## Guest consistency and recovery eligibility

A reachable Guest Agent is not assumed to support filesystem freeze. unMotion checks `guest-info` for enabled ping, interface, freeze-status, freeze and thaw commands. A freeze must report that it froze at least one filesystem; thaw is bounded and guarded by exit/signal traps.

For every point, unMotion records Guest-Agent-observed interfaces, MAC addresses, usable IP addresses, observation time and the selected future liveness-probe address. If the agent or required commands are unavailable, storage replication may continue as crash-consistent replication-only data, but the point is marked ineligible for future recovery activation.

## TPM and UEFI NVRAM

TPM and NVRAM state is checkpointed separately from disk snapshots, hashed deterministically, transferred as content-addressed artifacts and never extracted into live destination libvirt paths during replication. unMotion also accepts an ownership-proven custom NVRAM file beside the VM image, archiving it at a canonical UUID-scoped libvirt path for recovery. TPM discovery is shared with migration and rejects multiple distinct UUID stores.

Checkpoint quality is recorded as:

- `safe`: the VM remained powered off and hashes were stable;
- `best-effort`: a running VM was briefly suspended and staged hashes were stable;
- `unstable`: state or hashes changed during capture; or
- `missing`: expected state could not be located.

A running pause is not treated as a safe TPM copy. The latest verified safe TPM checkpoint is retained until a newer safe checkpoint is verified, even when retention removes the disk point that first referenced it. Scheduled and manual runs capture or promote a safe checkpoint when they observe the VM powered off. A persistent libvirt lifecycle monitor also wakes the replication worker on shutdown; publication and source-base commit must still complete before the event request is acknowledged.

## Recovery boundary

Recovery requires a Guest-Agent-eligible point, places source-side autostart under unMotion control, and requires an authenticated coordinated grant from the reachable, stopped and fenced source before manual activation. Retained recovery objects stay read-only and inert; activation uses exact, separately owned clones. Host shutdown/reboot prepares a durable destination hold before the local service stops, and startup remains fenced until the peer reconciles authority.

These controls use recovery protocol 1 over protocol 7. Native pre-start fencing requires verified libvirt hook invocation and exact one-use source/recovered start permits. Automatic failover, network-silence claims and witnesses are not supported.

## Ending replication

Both hosts need optional `retirementVersion: 1` on protocol 7. An older/offline peer blocks retirement without authorizing storage cleanup. In 0.5.3, a provably ended cycle no longer blocks live migration or its source cleanup; active, merely paused or unresolved cycles still do. The earlier `#ending-replication-beta` anchor is retained below for existing links.

<a id="ending-replication-beta"></a>

Use **Disable** for a reversible pause. Use **End replication** when permanently ending the policy, then choose:

- **Keep replicas read-only:** stop scheduling/pruning and retain destination points, state artifacts and ownership inventory. These are inert inventory, not ordinary VMs; they cannot be recovery-armed after retirement. **Delete retained replicas** can remove them later.
- **Delete replica data:** remove only exact owned replica objects, their snapshots and verified state artifacts. Logs and receipts remain. An unfinished resumable receive is retained unless you explicitly select **Also discard any partial receive**. Keeping a partial receive retains its source bases as well.

The source VM and its writable disks are never deleted by this workflow. New scheduler/manual/lifecycle runs stop when intent is saved; already admitted work must settle. Safe source-authoritative standby recovery is disarmed through the paired transaction. A recovered activation, unresolved grant, missing authority, foreign hold/clone/child/snapshot, another VM reference or uncertain storage identity blocks completion and preserves applicable fences/data. Resolve the reported blocker, then use **Retry retirement**; a blocked deletion can explicitly authorize partial discard before destination cleanup has begun. Do not remove records or holds by hand to bypass a blocker.

`ENDING` means a worker is settling work or contacting the peer. `BLOCKED` means retirement is incomplete and scheduling remains stopped. `ENDED_KEEP` and `ENDED_DELETE` complete that cycle; they do not reactivate its old chain. After interruption/reboot, a stopped worker is shown with a retry action; reading inventory never resumes deletion. Destination receipts make retries safe after a lost reply or partial progress. Source snapshots are released only after the corresponding acknowledgement is saved locally.

### Replicating again to the same destination

After ending completes, select that destination and choose **Replicate** beside the VM to configure a **new cycle**. Both peers need `replicationIncarnationVersion: 1`; unsupported peers are rejected before creating the policy or a source snapshot. An unfinished/uncertain retirement cannot be bypassed, and only one current cycle may exist for a VM/destination pair. A paused current cycle should be configured/re-enabled, not duplicated.

The new cycle starts a full copy with a fresh identity and separate destination objects, snapshot names and state directory. It does not reuse old recovery points or resumable receives. Old histories and kept replicas remain separately visible; **Delete retained replicas** acts only on the selected old cycle, even if a new one is running. Old partial receives retain their source bases until explicitly removed. Budget space for both retained data and the new full copy. Use **Disable** instead when you want to resume the same chain later.

Retained or unfinished retirement/cleanup blocks plugin uninstall, because current uninstall would otherwise remove its ownership records. See [Beta6 qualification](TESTING-RETIREMENT-BETA6.md).
