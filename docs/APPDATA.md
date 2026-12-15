# unMotion storage and backups

Author: Richard Skinner

**Applies to [unMotion 0.5.5](https://github.com/rtho782/unmotion/releases/tag/0.5.5) and later.** The plugin creates this folder for you. After conversion, restoring flash without the corresponding appdata journals is not sufficient.

## Install or update

1. Keep a verified backup. Pause scheduled replication and let workers and cleanup finish before upgrading. Install matching builds on both hosts.
2. Enable user shares and provide local space for the appdata share. Use a single always-available local volume for `appdata/unmotion`. A pool without a Mover transfer to secondary storage is a good fit. Each host needs its **own** folder. Do not share it between paired hosts.
3. Leave `/mnt/user/appdata/unmotion` **absent** on first installation. unMotion creates it when the array is started. For a cached plugin install at boot, setup waits for the array and retries automatically. No temporary substitute is created under an unmounted share.
4. Before resuming replication, confirm that the existing policies and incoming replicas are visible on each host. The first successful update of a legacy checkpoint also converts it to the new format. No new seed or VM restart is required for this conversion.

There is no interactive folder selector. With the array online, a file, redirected folder, split folder or unrelated directory (even empty) stops the installer **before** it stops the old services or replaces the package. If detected after an offline install, unMotion sends an Unraid alert and defers replication. Check the path before doing anything. Move an unrelated folder aside yourself only after establishing what owns it. For a previous unMotion installation, restore the matching backups instead. Do not create an empty replacement or edit the ownership marker.

The folder is private. Upgrades reuse it only when its marker matches the local host's flash binding, owner, permissions and volume. Both ordinary user shares and Unraid's exclusive-share link to a local volume are supported. Initial creation uses the user share's placement policy. Writes then use the selected physical filesystem. Do not split, redirect, relocate or run a recursive permissions reset on this folder. A moved or missing journal is not an invitation to initialise a new replication chain.

## What lives where

| Location | Contents |
| --- | --- |
| `/boot/config/plugins/unmotion/` | Plugin package and settings, host identity, pairing material, replication policies, appdata binding and journal locators. Also durable job phases, reservations, cleanup receipts, ownership, recovery and boot-time start controls. |
| `/mnt/user/appdata/unmotion/` | Private ownership marker, changing source checkpoints and incoming replica manifests under `journals/<id>/`. These include pending transfers, snapshot identities, inventory, retention and cleanup work. |
| RAM | Progress and percentage samples, new worker logs, temporary source-side host-state archive, transfer scratch files and validation timer observations. Export logs before restarting the host. Existing flash logs are not bulk-deleted. |
| VM / replica storage | VM disks, ZFS snapshots and the existing replica host-state archives. This change does not relocate the VMs. |

unMotion keeps the small flash record needed to find each journal and identify the VM for native fencing. A new or converted journal is written, synced and checked before the flash locator is published. A pre-conversion checkpoint is retained in the journal directory for investigation only. Routine generation updates replace only the appdata journal. A missing or invalid journal blocks use, even if an older copy or RAM progress still exists. The synchronous libvirt hook does not need the array to read its start controls.

## Back up and restore

Pause work and take consistent backups of **both** the flash configuration and this host's entire `appdata/unmotion` tree, including hidden files. Preserve ownership and permissions. Keep backups private: they contain keys and VM metadata. Flash backups alone no longer contain the current replication chain. Back up VM data separately.

Restore matching sets on the original host and volume with operations stopped. Before resuming, reconcile them with actual storage, snapshot GUIDs, peer ownership and any pending cleanup. Integrity checks detect missing or changed files, not a rollback of a whole valid backup. Never restore a single old manifest as the latest state. Do not downgrade to a release that cannot read the locators.

Uninstall does not erase appdata. A clean reinstall without the matching flash binding refuses that folder. Preserve it for review or recovery; only move it aside after confirming there is no outstanding work or ownership to recover.

## Measuring flash writes

Compare like-for-like scheduled runs **after** first use on each host. Check the boot device's block counters before and after a run and an equal idle interval. Count replacements separately for the policy checkpoint and receiver manifest. Include a retention/pruning run. A logical file replacement is not a physical write count. A one-time conversion, new policy, configuration change, installation, or durable ownership decision can still write to flash.
