# Architecture

The released 0.5.0 architecture uses protocol-7 restricted transport, verified process ownership and native pre-start recovery/live fencing. Display inventory is cached without changing operational safety checks. Live disk/RAM payload uses a packaged native connector; typed paired control and exact libvirt RPC validation remain separate.

## Components

- `UnMotion.page` and `UnMotionSettings.page`: Unraid web-GUI pages.
- `api.php`: CSRF-protected web API dispatcher.
- `include/lib.php`: discovery, pairing, inventory, preflight, mapping and migration orchestration.
- `include/inventory-cache.php` and `unmotion-inventory`: 0.4.5 display-only, root-private RAM observations under `/run/unmotion/inventory`, shared by local pages and optional peer reads. A nonblocking worker lock limits collection to one process; atomic publication exposes basic rows before expensive details. Definition fingerprints, lifecycle invalidation and a 30-second observation expiry trigger refreshes, with launch/error backoff. No synchronous libvirt hook calls the collector.
- `unmotion.js` / `unmotion.css`: client UI and status rendering.
- `rc.unmotion`: service setup, Avahi `_unmotion._tcp` advertisement and restart recovery.
- `unmotion-agent`: restricted remote operations used over paired SSH.
- `unmotion-ssh-gate`, `unmotion-transport` and `include/transport.php`: forced-command key identity, typed requests, exact destination reservations and confined storage/VM operations.
- `unmotion-process` and process-identity helpers: process-lifetime verification before signalling, including upgrade/removal guards.
- `unmotion-live-worker`, `include/live-engine.php` and the reviewed libvirt control guard: live preparation, transfer, successful-finish proof, durable ownership and paired reconciliation.
- `unmotion-live-key-gate`, `include/live-data-keys.php` and `include/live-native-stream.php`: disposable per-job SSH credentials, exact endpoint admission, supervision and receiver-owned session revocation. Permanent pairing keys authorize control, not a payload bypass.
- `unmotion-live-stream`: static Linux/amd64 connector for approved inherited data descriptors, fresh job/authority/key checks on every I/O loop, bounded buffers, parent lifeline and separate telemetry. It opens no supplied data path, listens on no port and grants no VM ownership. See [source](../native/live-stream/README.md) and [qualification](NATIVE-TRANSPORT-QUALIFICATION.md).
- `unmotion-worker`: cold migration and Warm Move cutover worker.
- `unmotion-seed-worker`: prepare/update/resume/remove lifecycle for Warm Move seeds.
- `unmotion-replication-scheduler`: UTC-slot scheduler and interrupted-policy retry coordinator.
- `unmotion-replication-worker`: dedicated-ZFS snapshot, resume, verification and recovery-point commit worker.
- `unmotion-replication-state`: runtime progress writer that avoids high-frequency USB-boot writes.
- `unmotion-replication-lifecycle`: persistent libvirt event/reconciliation daemon for opportunistic host-state capture, managed starts and local fencing.
- `unmotion-replication-start-gate`: fail-closed validator and one-shot permit issuer for recovery-managed source starts.
- `qemu.d/50-unmotion-recovery`, `include/native-fence.php` and `unmotion-native-fence`: synchronous local pre-start admission, process-bound runtime records and proof that libvirt invokes the hook. The hook never calls libvirt or contacts peers.
- `unmotion-recovery-worker`: serialized coordinated evidence, activation, checkpoint-retry, stop and removal worker.
- `unmotion-notify-critical`: retried Unraid critical-notification helper used by recovery fencing.
- state/inspect/transform/cleanup helpers: job state, diagnostics, XML transformation and cleanup.

## Persistent and runtime state

Persistent configuration lives beneath `/boot/config/plugins/unmotion/`, including settings, peers, jobs, ownership, prepared-copy seed records, replication policies, journal locators and durable recovery authority. The changing replication checkpoints and receiver manifests live in the private [appdata store](APPDATA.md). Flash retains the records needed for start fencing before user shares are mounted. Back up both locations as a consistent set.

Progress and scratch data use RAM under `/run/unmotion/`, `/var/run/unmotion/` and `/var/lib/unmotion/`. New worker logs live under `/var/log/unmotion/`. Installed web and command files live under `/usr/local`, with the service script under `/etc/rc.d`.

Pairing uses a host ID as the durable identity and exchanges authorized SSH material reciprocally. Migration preflight builds a transfer plan, validates the destination, then launches a background worker whose JSON state and log are polled by the UI.

unMotion 0.4.2 advertises protocol `7` only. Older 0.4.1 peers used protocol `5` with recovery negotiation through `6` and are incompatible with the current wire protocol. Current pairing keys are restricted to typed, peer/VM/storage-bound operations, without a legacy remote-shell fallback. Both hosts must upgrade together; see [security and upgrade guidance](SECURITY-042.md).

From 0.4.5, `inventoryViewVersion: 1` advertises the optional `unmotion-agent inventory-view` request on that same authenticated transport. Its `inventory` metadata reports availability, completeness, age, staleness, refresh/error status and `displayOnly: true`; `vms` may initially contain basic rows with `detailsPending: true`. Consumers must check this capability before requesting the new view from older peers. The existing `inventory` request is unchanged and uncached; no action may use the display view as authority to start, move or delete anything. No HTTPS peer API is introduced.

Scheduled replication requires a separate replication capability. Its destination ZFS objects remain read-only and inert, separate from the libvirt VM inventory. Authenticated recovery messages bind both host identities, the exact VM/policy, boot IDs and a durable authority term. Coordinated activation creates separately owned ZFS clones. Protocol-7 recovery envelopes retain the existing schema-1 durable authority record; its historical `protocolVersion: 6` is not a wire-protocol negotiation. See [REPLICATION.md](REPLICATION.md) and [RECOVERY.md](RECOVERY.md).

Native recovery admission records live in `/run/unmotion/lifecycle/`, not on the boot device. The hook and authority-grant path coordinate through the recovery policy lock: an accepted but incomplete VM start blocks a destination grant. A small durable `native-managed` identity record ensures missing authority is not mistaken for an unmanaged VM. Source starts obtain a fresh peer authorization; recovered starts obtain a fresh source-fence grant. Runtime permits are single-use and never replace durable authority.

0.5.0-beta2 adds optional `cpuCompatibilityVersion: 2` within protocol 7. A local, single-instance background collector expands and validates CPU masks once per effective CPU/hypervisor/machine context. Atomic observations persist under `/boot/config/plugins/unmotion/cpu-compatibility/`, with private runtime locks under `/run/unmotion/cpu-compatibility/`. Cheap CPU/software fingerprints invalidate changed contexts without repeating successful checks on ordinary reads, restarts or plugin updates. The paired `cpu-compatibility` operation accepts only a machine selector and reads this cache, without writes or collector launches. The normal web view automatically combines cached `q35` and `pc` references, retaining only identical validated definitions as supported. Its derived `overviewVersion: 1` view is display-only; different reference versions can share CPU definitions without proving any VM's exact machine version is migratable. One capability proof and two existing cached RPCs read a peer overview, including from older cached-report implementations. No new wire operation or protocol change is needed. CSRF-protected local requests can queue first-time reference collection; paired comparisons cannot. A local scope route reads bounded saved VM XML to mark other machine families or non-x86_64/non-KVM guests outside the planned live feature, without altering existing cold/warm move support. Browser ordering, collapsed families and suggestions use a current pairing snapshot and exact definition intersections. Optional update guidance compares cached definitions, not live software probes. See [CPU compatibility](CPU-COMPATIBILITY.md).

Local-only `cpuConfigPreview`/`cpuConfigApply` resolve mode/hash/cache identity server-side, acquire the existing global migration and per-VM locks, and freshly validate the selected CPU against each actual machine version. Installed RNG validation gates persistent `virsh define --validate`; no active CPU or VM lifecycle operation is issued. The review digest binds host/boot/cache and the exact fleet XML hashes/eligibility, not client-supplied XML. Original XMLs are persisted before the first define, with a batch journal and explicit partial outcomes. Topology/NUMA and all non-CPU XML are preserved. Recovery/policy/prepared-work interlocks and saved-memory checks skip VMs requiring reconciliation. This local configuration action adds no paired mutation or migration authority, and does not implement live migration.

## Storage paths

- Dedicated ZFS zvol/dataset: snapshot plus compressed, resumable send/receive.
- Shared/encrypted/non-ZFS image: sparse `rsync` path.
- Warm Move: online seed, optional updates, then powered-off final delta/cutover.
- VM definition/state: transformed libvirt XML plus NVRAM/TPM data where present.
- Scheduled replication: dedicated ZFS storage only; exact non-recursive snapshots, resumable incrementals, destination-only historical retention and content-addressed host-state checkpoints.
