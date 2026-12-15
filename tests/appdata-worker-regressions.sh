#!/bin/bash
# SPDX-License-Identifier: GPL-3.0-only
# Copyright (C) 2026 Richard Skinner
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SB="$ROOT/src/rootfs/usr/local/sbin"
FIXTURE="$(mktemp -d /tmp/unmotion-journal.XXXXXXXX)"
trap 'case "$FIXTURE" in /tmp/unmotion-journal.????????) rm -rf -- "$FIXTURE";; esac' EXIT
cd "$FIXTURE"
cp -a "$ROOT/src/rootfs/usr/local/emhttp/plugins/unmotion/include" .
mkdir -p boot mnt/user mnt/cache/appdata runtime
ln -s "$FIXTURE/mnt/cache/appdata" mnt/user/appdata
printf '1 2 0:3 / %s/mnt/user rw - fuse.shfs shfs rw\n2 3 0:4 / %s/mnt/cache rw - zfs cache rw\n' "$FIXTURE" "$FIXTURE" > mountinfo
printf '%s\n' 'fdcafcad-79fe-4510-82b8-203b42341721' > boot/host_id
# Only the fixture copy has alternative filesystem roots. No product setting,
# environment override, network connection, ZFS or libvirt command is used.
sed -i "s|/boot/config/plugins/unmotion|$FIXTURE/boot|g" include/lib.php include/appdata-location.php
sed -i "s|'/mnt'|'$FIXTURE/mnt'|;s|/var/local/emhttp/var.ini|$FIXTURE/var.ini|;s|/proc/self/mountinfo|$FIXTURE/mountinfo|" include/appdata-location.php
sed -i "s|/run/unmotion/progress|$FIXTURE/runtime/progress|" include/task-runtime.php
for tool in appdata state seed-state; do
    sed "s|/usr/local/emhttp/plugins/unmotion/include/lib.php|$FIXTURE/include/lib.php|;s|/run/unmotion|$FIXTURE/runtime|;s|/usr/local/sbin/unmotion-notify-critical|$FIXTURE/notify|" "$SB/unmotion-$tool" > "$tool"
done
printf '#!/bin/bash\necho notified >> "%s/notifications"\n' "$FIXTURE" > notify
chmod 0700 notify
printf 'mdState=STOPPED\n' > var.ini
status=0; php appdata --install || status=$?
[[ $status == 75 && ! -e boot/appdata.json ]]
mkdir mnt/cache/appdata/unmotion
printf 'mdState=STARTED\n' > var.ini
for _n in 1 2; do
    status=0; php appdata || status=$?
    [[ $status == 1 && ! -e boot/appdata.json && -e runtime/appdata-error ]]
done
[[ $(wc -l < notifications) == 1 ]]
rmdir mnt/cache/appdata/unmotion
php appdata
[[ ! -e runtime/appdata-error && -f boot/appdata.json ]]
POLICY_ID="$(php -r 'require "include/lib.php"; echo unmReplicationId(trim(file_get_contents("boot/host_id")), "destination-host");')"
POLICIES=$FIXTURE/boot/replications
DURABLE_STATE=$FIXTURE/runtime/checkpoint-view.json
policy_dir="$POLICIES/$POLICY_ID"
mkdir -p "$policy_dir"
php -r 'require "include/lib.php";$id=$argv[1];unmAtomicJson(unmReplicationPath($id)."/policy.json",["id"=>$id,"vmUuid"=>unmHostId(),"peerHostId"=>"destination-host","enabled"=>true,"rpoSeconds"=>900,"retentionCount"=>1]);' "$POLICY_ID"
printf '{"id":"%s","state":"IDLE","generation":4,"baseSnapshot":"base","baseGuids":{"pool/Squid Proxy":"123"}}\n' "$POLICY_ID" > "$policy_dir/state.json"
sed -n '/^load_checkpoint_view(){/,/^}/p; /^atomic_state_update(){/,/^}/p' "$SB/unmotion-replication-worker" | sed "s|/usr/local/emhttp/plugins/unmotion/include/lib.php|$FIXTURE/include/lib.php|" > helpers
sed -n '/^policy_rows(){/,/^}/p' "$SB/unmotion-replication-scheduler" | sed "s|/usr/local/emhttp/plugins/unmotion/include/lib.php|$FIXTURE/include/lib.php|" >> helpers
source ./helpers
load_checkpoint_view
printf '%s\n' '{"generation":5,"snapshot":"next","id":"point","slotEpoch":1800,"storage":[{"source":"pool/Squid Proxy"}],"sourceGuids":{"pool/Squid Proxy":"456"},"hostState":{"quality":"safe"}}' > pending
atomic_state_update pending pending
flash_before=$(stat -c '%i:%y' "$policy_dir/state.json")
rm -- "$DURABLE_STATE"
load_checkpoint_view
php -r '$r=json_decode(file_get_contents($argv[1]),true);if($r["pending"]["snapshot"]!=="next" || $r["generation"]!==4)exit(1);' "$DURABLE_STATE"
[[ $(policy_rows | cut -f5) == 1 ]]
atomic_state_update commit pending
php -r 'require "include/lib.php";$s=unmReplicationDurableState($argv[1]);if($s["generation"]!==5||isset($s["pending"])||!$s["destinationInventoryPending"]||$s["sourceCleanupPending"][0]["guid"]!=="123"||$s["lastSafeHostState"]["quality"]!=="safe")exit(1);' "$POLICY_ID"
atomic_state_update clear-source-cleanup
atomic_state_update set-prune pending
php -r 'require "include/lib.php";unmReplicationRememberPointInventory($argv[1],["points"=>[["id"=>"point"]]]);' "$POLICY_ID"
[[ $(policy_rows | cut -f4,5) == $'1800\t0' ]]
[[ $(stat -c '%i:%y' "$policy_dir/state.json") == "$flash_before" ]]
if atomic_state_update clear-prune 2>/dev/null; then echo 'Stale RAM view accepted' >&2; exit 1; fi
load_checkpoint_view
php -r 'require "include/lib.php";$path=unmReplicaPath("source-host",$argv[1])."/manifest.json";
mkdir(dirname($path),0700,true);
$m=["replicationId"=>$argv[1],"sourceHostId"=>"source-host","destinationHostId"=>unmHostId(),"vmUuid"=>unmHostId(),"state"=>"RESERVED"];
unmAtomicJson($path,$m);$before=fileinode($path);$m["state"]="READY";unmCleanupStore($path,$m);
if(unmReplicaManifest("source-host",$argv[1])!==$m||unmCleanupRead($path)!==$m||fileinode($path)!==$before)exit(1);' "$POLICY_ID"
for kind in job seed; do
    dir="boot/${kind}s/demo-test"
    mkdir -p "$dir"
    printf '%s\n' '{"id":"demo-test","state":"TRANSFERRING","progress":10}' > "$dir/$kind.json"
    tool=state; if [[ $kind == seed ]]; then tool=seed-state; fi
    php "$tool" demo-test TRANSFERRING 45 'disk 45%' --sample
    php -r 'require "include/lib.php";$s=unmLoadJson($argv[2]);if($s["progress"]!==10||unmTransferView($argv[1],$s)["progress"]!==45)exit(1);' "$kind" "$dir/$kind.json"
    php "$tool" demo-test CANCELLED 0 cancelled
    php "$tool" demo-test TRANSFERRING 90 'disk 90%' --sample
    php -r 'require "include/lib.php";$s=unmTransferView($argv[1],unmLoadJson($argv[2]));if($s["progress"]!==0||$s["state"]!=="CANCELLED")exit(1);' "$kind" "$dir/$kind.json"
done
printf 'mdState=STOPPED\n' > var.ini
[[ -z $(policy_rows) ]]
if load_checkpoint_view 2>/dev/null; then echo 'Stale working copy accepted without appdata' >&2; exit 1; fi
echo 'Deferred setup, single alert, scheduler, restart, transfer, retention, cleanup and RAM progress checks passed.'
