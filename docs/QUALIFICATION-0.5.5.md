# 0.5.5 lab qualification — 15 December 2026

Author: Richard Skinner

The [0.5.5 stable release](https://github.com/rtho782/unmotion/releases/tag/0.5.5) uses the same package and stable installer as this lab test. Installer ID: `2026.12.15.01`. See [storage and backup instructions](APPDATA.md) before upgrading.

## Boot writes

Two virtual Unraid hosts (7.3.4 source, 7.4.0 receiver) use standard user shares, local ZFS pools and internal ZFS boot volumes. Each has a separate licensing USB device. The sample was an offline VM with a dedicated sparse 128 MiB zvol, a 15-minute policy, retention of one recovery point and a fresh 2 MiB change per generation.

| Run | Source: boot state replacements | Receiver: boot manifest replacements | Source / receiver boot partition writes |
| --- | ---: | ---: | ---: |
| 0.5.4 incremental with pruning | 13 | 4 | 199 / 136 |
| First 0.5.5 resume and conversion | 1 | 1 | 76 / 57 |
| 0.5.5 incremental with pruning, twice | 0 each | 0 each | 0 / 0 each |
| 0.5.5 incremental on a newly created policy | 0 | 0 | 0 / 0 |

The one-time conversion also included a source policy change. The three routine 0.5.5 runs each replaced the source checkpoint 11 times and the receiver manifest 3 times **in appdata**. The 30-second idle samples on both versions showed zero writes. File observations used close/write and rename events; block observations used partition counters with a boot-filesystem sync at both ends. Block totals cover all activity on the partition, including filesystem overhead. Neither licensing device carried the boot filesystem. These are not physical USB wear measurements or an annual projection.

## Coverage

- Ran the verification suite on both Unraid versions. Installed the identical pre-cached package on both through Unraid's normal installer. Checked 127 installed files, the descriptor, cached archive, both daemons and native start controls on each host.
- The packaged preinstall guard rejected a real unowned empty directory before stopping services. The alert was captured locally, not delivered to external recipients. Automatic creation and ownership checks passed on standard user shares. The installed helper deferred in an isolated stopped-array view and reused its binding online. Exclusive-share behavior was covered by fixtures only.
- Established a full copy and an incremental on 0.5.4, upgraded the receiver and then the source, and resumed through the scheduler without a reseed. Inspected both converted journals and their preserved pre-upgrade records. Isolated readers rejected both a redirected subdirectory and a missing journal. No old generation was substituted.
- Interrupted a dedicated worker after a new snapshot was recorded. A service restart resumed the same pending point and snapshot GUID, committed it and completed pruning. Ended replication with exact replica deletion, then recreated the same pair and ran a full and incremental copy. Compared the whole disk's SHA-256 against temporary read-only snapshot clones for all eight completed generations. Both cycles ended cleanly.
- The scheduler ran conversion, pending recovery and the fresh full copy. Timed comparisons used the same installed scheduled worker with explicit slots, not a multi-day RPO soak. No host reboot, power cut, physical USB boot, production workload, live VM migration or public download was tested in this campaign.
