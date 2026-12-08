<?php
// SPDX-License-Identifier: GPL-3.0-only
// Copyright (C) 2026 Richard Skinner
declare(strict_types=1);
namespace UnmotionEjectionFixture;

// Execute the exact shipped worker loop with isolated command/journal adapters.
// No libvirt, filesystem mutation, authority, credentials or network is used.
$source=file_get_contents(__DIR__.'/../src/rootfs/usr/local/emhttp/plugins/unmotion/include/live-engine.php');
$worker=strpos($source,'function unmLiveRunWorker(');
$start=strpos($source,'            foreach($j[\'spec\'][\'media\'] as $media){',$worker);
$end=strpos($source,'            $pre=unmLivePreview($j[\'vmUuid\'],$j[\'peerId\'],$j[\'options\']);',$start);
if($worker===false||$start===false||$end===false)throw new \RuntimeException('Worker ejection loop changed; review the test adapter.');
$loop=substr($source,$start,$end-$start);
$run=eval('namespace UnmotionEjectionFixture; use RuntimeException; return function(array &$j): void {$id=$j["id"];'.$loop.'};');
$checks=0;
function check(bool $ok,string $why): void {global $checks;if(!$ok)throw new \RuntimeException($why);$checks++;}
function is_file(string $path): bool {return $GLOBALS['fixture']['cancel']||($GLOBALS['fixture']['cancelAfterFirst']&&count($GLOBALS['fixture']['ejected'])===1);}
function unmLiveJobPath(string $id): string {return '/isolated/'.$id.'/job.json';}
function unmLiveStoreJob(array $j): void {$GLOBALS['fixture']['saved']=$j;$GLOBALS['fixture']['events'][]=['store',$j['mediaEjections']];}
function unmLiveCommand(array $args): string {
    $f=&$GLOBALS['fixture'];
    if($args[0]==='sync'){$f['synced']=$f['saved'];return '';}
    if($args[0]!=='virsh'||$args[1]!=='change-media'||array_slice($args,4)!==['--eject','--live','--config'])throw new \RuntimeException('Unexpected command');
    $target=$args[3];check(($f['synced']['mediaEjections'][$target]['state']??'')==='REQUESTED','durable REQUESTED must precede each media mutation');
    $f['events'][]=['eject',$target];
    if($f['failSecond']&&$target==='hdd')throw new \RuntimeException('injected second-drive refusal');
    $f['ejected'][]=$target;unset($f['active'][$target],$f['persistent'][$target]);return '';
}
function unmLiveLog(string $id,string $line): void {$GLOBALS['fixture']['logs'][]=$line;}
function fresh(): array {
    $GLOBALS['fixture']=['cancel'=>false,'cancelAfterFirst'=>false,'failSecond'=>false,'ejected'=>[],'active'=>['hdc'=>'first.iso','hdd'=>'second.iso'],'persistent'=>['hdc'=>'first.iso','hdd'=>'second.iso'],'events'=>[],'logs'=>[]];
    return ['id'=>'isolated-eject','vmUuid'=>'fixture','runtime'=>'/isolated','spec'=>['media'=>[['target'=>'hdc','path'=>'first.iso'],['target'=>'hdd','path'=>'second.iso']]]];
}
$j=fresh();$run($j);check($j['mediaEjections']['hdc']['state']==='COMPLETE'&&$j['mediaEjections']['hdd']['state']==='COMPLETE','both successful ejections journal COMPLETE');check($GLOBALS['fixture']['active']===[]&&$GLOBALS['fixture']['persistent']===[],'successful command changes active and persistent media');
$j=fresh();$GLOBALS['fixture']['failSecond']=true;try{$run($j);throw new \RuntimeException('Fault was ignored');}catch(\RuntimeException $e){check($e->getMessage()==='injected second-drive refusal','second-drive error propagated');}
check($j['mediaEjections']['hdc']['state']==='COMPLETE'&&$j['mediaEjections']['hdd']['state']==='REQUESTED','partial journal keeps completed and uncertain outcomes distinct');check($GLOBALS['fixture']['ejected']===['hdc']&&$GLOBALS['fixture']['active']===['hdd'=>'second.iso']&&$GLOBALS['fixture']['persistent']===['hdd'=>'second.iso'],'first ejection is never automatically reinserted after second failure');
$j=fresh();$GLOBALS['fixture']['cancel']=true;try{$run($j);}catch(\RuntimeException $e){check(str_contains($e->getMessage(),'Cancelled'),'pre-ejection cancellation propagated');}check(!isset($j['mediaEjections'])&&$GLOBALS['fixture']['ejected']===[],'cancellation before first mutation changes no media');
$j=fresh();$GLOBALS['fixture']['cancelAfterFirst']=true;try{$run($j);}catch(\RuntimeException $e){check(str_contains($e->getMessage(),'Cancelled'),'between-drive cancellation propagated');}check($j['mediaEjections']['hdc']['state']==='COMPLETE'&&!isset($j['mediaEjections']['hdd'])&&$GLOBALS['fixture']['ejected']===['hdc'],'between-drive cancellation retains first ejection and never requests the second');
echo "$checks exact-worker ISO ejection journal/failure/cancellation checks passed (isolated adapters).\n";
