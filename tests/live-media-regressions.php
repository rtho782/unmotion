<?php
// SPDX-License-Identifier: GPL-3.0-only
// Copyright (C) 2026 Richard Skinner
declare(strict_types=1);
// Real media/filesystem/transport ownership handlers; isolated job/host adapters.
// No libvirt, network, production paths or authority grants.
if(PHP_OS_FAMILY!=='Linux'||!is_writable('/mnt')){echo "SKIP: isolated media filesystem checks require Linux and writable /mnt.\n";exit;}
$root='/mnt/unmotion-media-test-'.bin2hex(random_bytes(8));mkdir($root,0700);define('UNM_BOOT_DIR',$root.'/boot');define('UNM_REPLICAS_DIR',$root.'/replicas');define('UNM_OWNERSHIP_DIR',$root.'/ownership');
$cfg=['iso_dir'=>$root.'/isos','image_dir'=>$root.'/domains'];mkdir($cfg['iso_dir'],0700);mkdir($cfg['image_dir'],0700);
$checks=0;$jobs=[];$state='undefined';$lease=true;$boot='current-boot';$writes=0;$grants=0;$fsType='ext4';$quotaAvailable='1073741824';$freshQemu=['pid'=>getmypid(),'startTicks'=>'100','exe'=>'/test/qemu-system-x86_64','bootId'=>$boot,'uuid'=>'11111111-1111-4111-8111-111111111111'];
function mediaOk(bool $v,string $m):void{global $checks;if(!$v)throw new RuntimeException($m);$checks++;}
function mediaBad(callable $f,string $m):void{global $writes,$grants;$old=[$writes,$grants];try{$f();}catch(Throwable){mediaOk($old===[$writes,$grants],$m.' (no writes/grants)');return;}throw new RuntimeException('Accepted: '.$m);}
function unmLoadConfig():array{global $cfg;return $cfg;}
function unmLoadJson(string $p):array{return is_file($p)?json_decode(file_get_contents($p),true,64,JSON_THROW_ON_ERROR):[];}
function unmLiveRoot():string{global $root;return $root.'/live';}
function unmLiveJobPath(string $id):string{return unmLiveRoot().'/jobs/'.$id.'/job.json';}
function unmLiveJob(string $id):array{global $jobs;if(!isset($jobs[$id]))throw new RuntimeException('Unknown test job');return $jobs[$id];}
function unmLiveAlive(array $j):bool{global $lease,$boot;return $lease&&$j['bootId']===$boot&&$j['expiresAt']>time()&&$j['state']==='DESTINATION_READY';}
function unmLiveVmState(string $u):array{global $state;return ['state'=>$state,'qemuAbsent'=>$state==='undefined'];}
function unmLiveFileSystem(string $p):void{}
function unmLiveCommand(array $args,?string $input=null,int $seconds=20):string{global $fsType,$quotaAvailable;if($args[0]==='findmnt')return $args[3]==='FSTYPE'?$fsType:'testpool/isos';if($args[0]==='zfs'&&$args[1]==='get')return $quotaAvailable;if($args[0]==='sync')return '';throw new RuntimeException('Unexpected external command');}
function unmLiveStoreJob(array $j):void{global $jobs,$writes;$writes++;$jobs[$j['id']]=$j;file_put_contents(unmLiveJobPath($j['id']),json_encode($j));}
function unmLiveAuthority(array $j,string $state,string $disk):void{global $grants;$grants++;if(!$j['mediaSealed']||$state!=='RECEIVING')throw new RuntimeException('Invalid isolated seal authority');}
function unmNativeQemu(string $uuid,string $name):array{global $freshQemu;if($uuid!=='11111111-1111-4111-8111-111111111111'||$name!=='Squid Proxy')throw new RuntimeException('Foreign process');return $freshQemu;}
function unmCpuCompatibilityXml(string $xml):DOMDocument{$d=new DOMDocument();$d->preserveWhiteSpace=false;if(!$d->loadXML($xml,LIBXML_NONET))throw new RuntimeException('XML');return $d;}
function unmLiveInspectXml(string $xml):array{return ['media'=>unmLiveMediaXml(new DOMXPath(unmCpuCompatibilityXml($xml)))];}
require __DIR__.'/../src/rootfs/usr/local/emhttp/plugins/unmotion/include/transport.php';
require __DIR__.'/../src/rootfs/usr/local/emhttp/plugins/unmotion/include/live-storage.php';
require __DIR__.'/../src/rootfs/usr/local/emhttp/plugins/unmotion/include/live-zvol.php';
require __DIR__.'/../src/rootfs/usr/local/emhttp/plugins/unmotion/include/live-options.php';
$open=null;
try{
 $source=$cfg['iso_dir'].'/Squid Proxy.iso';file_put_contents($source,random_bytes(4096));$e=unmLiveMediaEvidence($source);unmLiveMediaEvidenceValidate($e);mediaOk($e['bytes']===4096,'Exact regular-file ISO evidence');
 $media=[['target'=>'sda','path'=>$source]];$evidence=['sda'=>$e];$options=unmLiveOptions([],1800);$match=unmLiveMediaPlan($media,$evidence,$options);mediaOk($match[0]['path']===$source&&!$match[0]['copy'],'Matching file SHA256/size accepted');
 $spec=['media'=>$media,'qemu'=>$freshQemu,'vmUuid'=>$freshQemu['uuid'],'vmName'=>'Squid Proxy'];$open=fopen($source,'rb');mediaOk(unmLiveMediaSource($spec)===$evidence,'Source requires a real matching open file descriptor and matching native identity');$freshQemu['startTicks']='101';mediaBad(fn()=>unmLiveMediaSource($spec),'Changed compact native lifetime');$freshQemu['startTicks']='100';fclose($open);$open=null;mediaBad(fn()=>unmLiveMediaSource($spec),'No matching held ISO descriptor');
 $other=$cfg['iso_dir'].'/mapped.iso';copy($source,$other);$mapped=unmLiveMediaPlan($media,$evidence,unmLiveOptions(['isoPaths'=>['sda'=>$other]],1800));mediaOk($mapped[0]['path']===$other,'Mapped matching ISO accepted');file_put_contents($other,str_repeat('x',4096));mediaBad(fn()=>unmLiveMediaPlan($media,$evidence,unmLiveOptions(['isoPaths'=>['sda'=>$other]],1800)),'Same-size checksum mismatch');
 mediaBad(fn()=>unmLiveMediaPlan($media,[],$options),'Incomplete media evidence');mediaBad(fn()=>unmLiveMediaPlan($media,$evidence,unmLiveOptions(['isoPaths'=>['sdb'=>$source]],1800)),'Mapping an unattached drive');
 $link=$cfg['iso_dir'].'/symbolic.iso';symlink($source,$link);mediaBad(fn()=>unmLiveMediaEvidence($link),'Symlink media');$hard=$cfg['iso_dir'].'/hard.iso';link($source,$hard);mediaBad(fn()=>unmLiveMediaEvidence($hard),'Hardlink media');unlink($hard);
 $id='live-'.str_repeat('a',24);$copyOptions=unmLiveOptions(['isoAction'=>'copy'],1800);$plan=unmLiveMediaPlan($media,$evidence,$copyOptions,$id);$path=$plan[0]['path'];mediaOk($path===$cfg['iso_dir'].'/unmotion-'.$id.'/sda.iso'&&$plan[0]['copy'],'Copy gets an independent exact job destination');
 $group='fs:'.stat($cfg['iso_dir'])['dev'];$capacity=['groups'=>[['group'=>$group,'requiredBytes'=>134217728,'availableBytes'=>1073741824,'headroomBytes'=>214748365,'sufficient'=>true]]];$combined=unmLiveMediaCapacity($capacity,$plan);mediaOk(count($combined['groups'])===1&&$combined['groups'][0]['requiredBytes']>134217728,'ISO and VM on one filesystem consume a combined capacity group');$small=$capacity;$small['groups'][0]['availableBytes']=1;mediaBad(fn()=>unmLiveMediaCapacity($small,$plan),'Insufficient combined capacity');
 $fsType='zfs';$quotaAvailable='33554432';$quota=$capacity;$quota['groups'][0]['group']='zfs:testpool';mediaBad(fn()=>unmLiveMediaCapacity($quota,$plan),'ISO dataset quota and headroom limit combined capacity');$fsType='ext4';$quotaAvailable='1073741824';
 if(is_dir('/mnt/user/isos')&&!is_link('/mnt/user/isos')&&realpath('/mnt/user/isos')==='/mnt/user/isos'){$saved=$cfg['iso_dir'];$cfg['iso_dir']='/mnt/user/isos';mediaBad(fn()=>unmLiveMediaPlan($media,$evidence,$copyOptions,$id),'FUSE ISO Copy remains excluded');$cfg['iso_dir']=$saved;}
 mkdir(dirname($path),0700);mediaBad(fn()=>unmLiveMediaPlan($media,$evidence,$copyOptions,$id),'Existing destination directory');copy($source,$path);
 $xml='<domain><devices><disk type="file" device="cdrom"><driver type="raw"/><source file="'.$path.'"/><target dev="sda" bus="sata"/><readonly/></disk></devices></domain>';
 $peer=['id'=>'test-peer','hostId'=>'source-host'];$j=['id'=>$id,'vmUuid'=>'11111111-1111-4111-8111-111111111111','role'=>'destination','sourceHostId'=>'source-host','bootId'=>$boot,'expiresAt'=>time()+600,'state'=>'DESTINATION_READY','liveOptionsVersion'=>1,'mediaPlan'=>$plan,'mediaRoot'=>$cfg['iso_dir'],'mediaSealed'=>false,'persistentXml'=>$xml,'diskPath'=>$cfg['image_dir'].'/vm.raw'];$jobs[$id]=$j;mkdir(dirname(unmLiveJobPath($id)),0700,true);file_put_contents(unmLiveJobPath($id),json_encode($j));
 unmLiveMediaJobPlan($j);mediaOk(unmTransportReservations($peer)===[],'Media upload does not become a generic VM/dataset reservation');mediaOk(!unmTransportHasVmOwnership($peer,$j['vmUuid']),'ISO upload grants no generic VM ownership');$r=unmTransportOwned($peer,$path);mediaOk(($r['liveMediaJob']??null)===$id,'Only exact peer-owned ISO upload admitted');
 mediaBad(fn()=>unmTransportOwned($peer,$cfg['image_dir'].'/vm.raw'),'ISO grant cannot write VM image');mediaBad(fn()=>unmTransportOwned($peer,'testpool/vm','dataset'),'ISO grant cannot mutate a dataset');mediaBad(fn()=>unmTransportOwned(['id'=>'other','hostId'=>'other-host'],$path),'Foreign paired host cannot upload');
 $lease=false;mediaBad(fn()=>unmTransportOwned($peer,$path),'Revoked upload lease');$lease=true;$boot='new-boot';mediaBad(fn()=>unmTransportOwned($peer,$path),'Host reboot invalidates upload');$boot='current-boot';$state='running';mediaBad(fn()=>unmLiveMediaWriteGuard($r),'Existing receiver QEMU blocks upload');mediaBad(fn()=>unmLiveMediaSeal($j),'Existing receiver QEMU blocks sealing');$state='undefined';
 $oldRoot=$cfg['iso_dir'];$cfg['iso_dir']=$root.'/elsewhere';mediaBad(fn()=>unmLiveMediaWriteGuard($r),'Changed configured ISO root cannot widen upload');$cfg['iso_dir']=$oldRoot;
 file_put_contents($path,str_repeat('z',4096));mediaBad(fn()=>unmLiveMediaSeal($j),'Bad upload cannot seal or grant incoming start');copy($source,$path);$sealed=unmLiveMediaSeal($j);mediaOk($sealed['mediaSealed']&&$writes===1&&$grants===1,'Successful seal records verified media before incoming authority');mediaBad(fn()=>unmTransportOwned($peer,$path),'Sealed upload cannot be replayed');mediaOk(unmLiveMediaReservations($peer)===[],'Sealing withdraws the upload reservation');
 $changed=$j;$changed['mediaPlan'][0]['path']=$other;mediaBad(fn()=>unmLiveMediaJobPlan($changed),'Copy plan cannot switch destination');$changed=$j;$changed['persistentXml']=str_replace('sda.iso','foreign.iso',$xml);mediaBad(fn()=>unmLiveMediaJobPlan($changed),'Persistent XML must match exact media plan');
 mediaOk(unmLiveMediaPlan($media,$evidence,unmLiveOptions(['isoAction'=>'eject'],1800))===[],'Explicit eject has no incoming media upload plan');
 echo "$checks isolated media identity, mapping, ownership, replay and sealing checks passed.\n";
}finally{
 if(is_resource($open))fclose($open);$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as $p){if($p->isDir()&&!$p->isLink())rmdir($p->getPathname());else unlink($p->getPathname());}rmdir($root);
}
