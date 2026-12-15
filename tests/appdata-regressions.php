<?php
// SPDX-License-Identifier: GPL-3.0-only
// Copyright (C) 2026 Richard Skinner
declare(strict_types=1);
require __DIR__.'/../src/rootfs/usr/local/emhttp/plugins/unmotion/include/lib.php';

if (PHP_OS_FAMILY !== 'Linux') { echo "SKIP: appdata filesystem tests require Linux.\n"; exit; }
$checks = 0;
function checkStorage(bool $ok, string $why): void {
    global $checks;
    if (!$ok) throw new RuntimeException($why);
    ++$checks;
}
function blockedStorage(callable $fn, string $why): void {
    try { $fn(); } catch (RuntimeException|JsonException $ex) { checkStorage(true, $why); return; }
    throw new RuntimeException('Expected refusal: '.$why);
}
function removeFixture(string $dir): void {
    foreach (new FilesystemIterator($dir) as $entry) {
        if ($entry->isLink() || !$entry->isDir()) unlink($entry->getPathname());
        else removeFixture($entry->getPathname());
    }
    rmdir($dir);
}
$fixture = sys_get_temp_dir().'/unmotion-appdata-'.bin2hex(random_bytes(10));
mkdir($fixture,0700);
try {
    $boot="$fixture/boot"; $mnt="$fixture/mnt"; $ini="$fixture/var.ini"; $mi="$fixture/mountinfo";
    foreach (['job','seed'] as $kind) {
        $progress="$fixture/progress";
        $record=['state'=>'TRANSFERRING','message'=>'disk','id'=>'seed-test','progress'=>3,'pid'=>1];
        $stateFile="$fixture/$kind.json";
        unmAtomicJson($stateFile,$record);
        $held=fopen($stateFile,'r');
        for($n=4;$n<=85;$n++) {
            unmTransferView($kind,$record,['state'=>'TRANSFERRING','message'=>"disk $n%",'progress'=>$n],$progress);
        }
        $view=unmTransferView($kind,$record,null,$progress);
        checkStorage($view['progress']===85 && $view['message']==='disk 85%','display uses current sample');
        unmAtomicJson($stateFile,$record);
        checkStorage(fstat($held)['ino']===fileinode($stateFile) && unmLoadJson($stateFile)===$record,'samples and unchanged writes do not replace the durable state');
        fclose($held);
        foreach ([['pid'=>2],['state'=>'CANCELLED'],['state'=>'COMPLETE'],['message'=>'next disk']] as $changes) {
            $new=array_replace($record,$changes);
            checkStorage(unmTransferView($kind,$new,null,$progress)===$new,'stale progress must not override a later record');
        }
        $name=$kind==='job'?'migration.log':'seed.log';
        checkStorage(unmTaskLog($kind,'seed-test',$name,$fixture)==="$fixture/$name",'legacy log fallback');
        checkStorage(str_starts_with(unmTaskLog($kind,'seed-test',$name),'/var/log/unmotion/'),'RAM log for new workers');
    }
    $host='fdcafcad-79fe-4510-82b8-203b42341721'; $peer='d4769738-e68b-4d25-ae16-594c851d641f';
    mkdir($boot); file_put_contents("$boot/host_id",$host);
    $location=new UnmAppdataLocation($boot,$mnt,$ini,$mi);
    $store=new UnmAppdata($location);
    checkStorage($store->initialize()===null && !file_exists($mnt),'early boot must not create a RAM share');
    file_put_contents($ini,"mdState=\"STARTED\"\n");
    blockedStorage(fn()=>$store->initialize(),'array without a user share mount');
    mkdir("$mnt/user",0700,true); mkdir("$mnt/cache/appdata",0700,true);
    $mounts="1 2 0:3 / $mnt/user rw - fuse.shfs shfs rw\n2 3 0:4 / $mnt/cache rw - zfs cache rw\n";
    file_put_contents($mi,$mounts);
    symlink("$mnt/cache/appdata","$mnt/user/appdata");
    $root="$mnt/cache/appdata/unmotion";
    mkdir($root,0700);
    blockedStorage(fn()=>$location->check(),'existing empty folder at preinstall');
    file_put_contents("$root/not-ours",'untouched');
    blockedStorage(fn()=>$store->initialize(),'nonempty collision after boot');
    checkStorage(file_get_contents("$root/not-ours")==='untouched' && !file_exists("$boot/appdata.json") && !file_exists("$root/.unmotion-owner"),'collision changed no files');
    rename($root,$root.'-foreign');
    symlink($root.'-foreign',$root);
    blockedStorage(fn()=>$store->initialize(),'redirected root');
    unlink($root);
    checkStorage($store->initialize()===$root && $location->check()===$root,'fresh exclusive share setup');
    $flash=fopen("$boot/appdata.json",'r');
    $marker=fopen("$root/.unmotion-owner",'r');
    checkStorage($store->initialize()===$root && fstat($flash)['ino']===fileinode("$boot/appdata.json") && fstat($marker)['ino']===fileinode("$root/.unmotion-owner"),'upgrade is idempotent');
    fclose($flash);fclose($marker);
    file_put_contents("$boot/host_id",$peer);
    blockedStorage(fn()=>$location->check(),'different host');
    file_put_contents("$boot/host_id",$host);
    chmod($root,0755);
    blockedStorage(fn()=>$store->initialize(),'foreign access to private root');
    chmod($root,0700);
    mkdir("$mnt/disk1/appdata/unmotion",0700,true);
    file_put_contents($mi,$mounts."3 4 0:5 / $mnt/disk1 rw - xfs /dev/md1 rw\n");
    blockedStorage(fn()=>$location->check(),'split share');
    file_put_contents($mi,$mounts);
    unlink("$mnt/user/appdata");
    mkdir("$mnt/user/appdata/unmotion",0700,true);
    checkStorage($location->check()===$root,'ordinary shfs visible directory with one physical backing');
    file_put_contents($mi,$mounts."4 5 0:6 / $root/journals rw - tmpfs tmpfs rw\n");
    blockedStorage(fn()=>$store->root(),'nested RAM mount');
    file_put_contents($mi,$mounts);
    $id='repl-'.str_repeat('f',24);
    $source="$boot/replications/$id/state.json"; $destination="$boot/replicas/$peer/$id/manifest.json";
    checkStorage(!UnmAppdata::journal("$boot/replications/$id/policy.json",$boot) &&
        !UnmAppdata::journal("$boot/replicas/$peer/$id/recovery.json",$boot),'never redirect authority or policy');
    foreach ([$source=>13,$destination=>4] as $path=>$count) {
        mkdir(dirname($path),0700,true);
        $record=$path===$source?['id'=>$id,'state'=>'READY','generation'=>7,'pending'=>['stage'=>'sending']]:
            ['replicationId'=>$id,'sourceHostId'=>$peer,'destinationHostId'=>$host,'vmUuid'=>'04442a5e-6319-4d0f-a962-0197e7958d17','points'=>[['id'=>'old']]];
        file_put_contents($path,UnmAppdata::json($record));
        $legacy=unmAppdataJournalRead($path);
        checkStorage($legacy===$record,'legacy state remains readable');
        $record['updatedAt']='first';
        $store->write($path,$record);
        $index=unmJournalIndex($path);
        $dir=$root.'/journals/'.$index['journalId']; $file=$dir.'/'.basename($path);
        checkStorage(json_decode(file_get_contents("$dir/before-upgrade.json"),true)===$legacy,'prior checkpoint preserved before promotion');
        checkStorage(!isset($index['pending']) && !isset($index['points']) && ($path===$source?$index['generation']===-1:$index['vmUuid']===$record['vmUuid']),'flash anchor cannot be used as the old chain');
        $hold=fopen($path,'r'); $hash=hash_file('sha256',$path);
        for ($n=1;$n<=$count;++$n) {
            $record['updatedAt']="step $n";
            $record['progressEvidence']=['name'=>'Squid Proxy','step'=>$n];
            $store->write($path,$record);
            clearstatcache();
            checkStorage(fstat($hold)['ino']===fileinode($path) && $hash===hash_file('sha256',$path),'routine journal activity must not touch flash');
        }
        fclose($hold);
        $retry=new UnmAppdata($location);
        file_put_contents("$file.tmp.interrupted",'partial');
        checkStorage($retry->read($path,unmJournalIndex($path))===$record,'last sealed state survives interruption');
        $held=fopen($file,'r');$retry->write($path,$record);
        checkStorage(fstat($held)['ino']===fileinode($file),'identical journal update is a no-op');
        fclose($held);
        rename($file,$file.'.saved');
        blockedStorage(fn()=>$retry->read($path,$index),'missing journal does not restore older state');
        blockedStorage(fn()=>$retry->write($path,$record),'missing journal cannot restart a chain');
        symlink($file.'.saved',$file);
        blockedStorage(fn()=>$retry->read($path,$index),'redirected checkpoint');
        unlink($file);
        $bad=json_decode(file_get_contents($file.'.saved'),true); $bad['record']['updatedAt']='stale';
        file_put_contents($file,UnmAppdata::json($bad));chmod($file,0600);
        blockedStorage(fn()=>$retry->write($path,$record),'corrupt checkpoint must not be overwritten');
        rename($file.'.saved',$file);
        $changed=$record;
        if ($path===$source) $changed['id']='repl-'.str_repeat('d',24); else $changed['vmUuid']=$host;
        blockedStorage(fn()=>$retry->write($path,$changed),'different VM or policy');
    }
    file_put_contents($ini,"mdState=STOPPED\n");
    checkStorage($store->initialize()===null,'offline reinstall defers initialization');
    blockedStorage(fn()=>$store->read($source,unmJournalIndex($source)),'no array: no reads from stale directories');
    file_put_contents($ini,"mdState=STARTED\n");
    rename($root,$root.'-saved');
    rmdir("$mnt/user/appdata/unmotion");
    blockedStorage(fn()=>$store->initialize(),'missing bound folder cannot be recreated');
    rename("$boot/appdata.json","$boot/appdata.saved");
    blockedStorage(fn()=>$store->initialize(),'missing binding and indexed journals');
    checkStorage(!file_exists($root),'no blank replacement');
    echo "Appdata: $checks checks passed; 13 source + 4 receiver updates, 0 flash checkpoint replacements after setup.\n";
} finally { removeFixture($fixture); }
