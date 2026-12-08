<?php
// SPDX-License-Identifier: GPL-3.0-only
// Copyright (C) 2026 Richard Skinner
declare(strict_types=1);

function unmLiveOptions(array $input=[],?int $defaultSeconds=null): array {
    if(array_diff(array_keys($input),['pinning','cpuSet','isoAction','isoPaths','timeoutSeconds']))throw new InvalidArgumentException('Unknown live migration option.');
    $seconds=$input['timeoutSeconds']??$defaultSeconds??((int)(unmLoadConfig()['live_timeout_minutes']??30)*60);
    if(!is_int($seconds)||$seconds<300||$seconds>86400)throw new InvalidArgumentException('Live deadline must be between 5 minutes and 24 hours.');
    $mode=$input['pinning']??'unpin';$cpus=$input['cpuSet']??'';$iso=$input['isoAction']??'match';$paths=$input['isoPaths']??[];
    if(!in_array($mode,['unpin','map'],true)||!is_string($cpus)||!in_array($iso,['match','copy','eject'],true)||!is_array($paths)||count($paths)>16)throw new InvalidArgumentException('Invalid live CPU/media options.');
    if($mode==='map'){$cpus=implode(',',unmLiveCpuSet($cpus));}elseif($cpus!=='')throw new InvalidArgumentException('A destination CPU set requires mapping mode.');
    foreach($paths as $target=>$path){if(!is_string($target)||!preg_match('/\A(?:vd|sd|hd)[a-z]\z/D',$target)||!is_string($path)||strlen($path)>2048||!str_starts_with($path,'/mnt/')||preg_match('~[\x00-\x1f\x7f]|(?:\A|/)\.{1,2}(?:/|\z)|//~D',$path)||!preg_match('/\.iso\z/iD',$path))throw new InvalidArgumentException('Invalid destination ISO mapping.');}
    if($iso!=='match'&&$paths)throw new InvalidArgumentException('ISO paths are only used for matching media.');ksort($paths);
    return ['pinning'=>$mode,'cpuSet'=>$cpus,'isoAction'=>$iso,'isoPaths'=>$paths,'timeoutSeconds'=>$seconds];
}
function unmLiveOptionsPost(array $post): array {
    $text=$post['live_options']??'{}';if(!is_string($text)||strlen($text)>32768)throw new InvalidArgumentException('Invalid live options payload.');
    $options=json_decode($text,true,16,JSON_THROW_ON_ERROR);if(!is_array($options)||($options&&array_is_list($options)))throw new InvalidArgumentException('Live options must be an object.');return unmLiveOptions($options);
}
function unmLivePlaceCpu(string $xml,array $options,bool $validateHost=false): string {
    $d=unmCpuCompatibilityXml($xml);$xp=new DOMXPath($d);unmLiveCpuTuningXml($xp);
    foreach(iterator_to_array($xp->query('/domain/vcpu/@cpuset')) as $n)$n->ownerElement->removeAttribute('cpuset');
    foreach(iterator_to_array($xp->query('/domain/cputune/vcpupin|/domain/cputune/emulatorpin|/domain/cputune/iothreadpin')) as $n)$n->parentNode->removeChild($n);
    if($options['pinning']==='map'){
        $ids=unmLiveCpuSet($options['cpuSet']);if($validateHost){$online=unmLiveCpuSet(trim((string)file_get_contents('/sys/devices/system/cpu/online')));if(array_diff($ids,$online))throw new RuntimeException('The selected destination CPU set includes offline or missing CPUs.');}
        $vcpu=$xp->query('/domain/vcpu')->item(0);$vcpu->setAttribute('placement','static');$vcpu->setAttribute('cpuset',implode(',',$ids));
    }
    foreach(iterator_to_array($xp->query('/domain/cputune[not(*)]')) as $n)$n->parentNode->removeChild($n);
    return $d->saveXML();
}
function unmLiveMediaEvidence(string $path): array {
    unmTransportPath($path);clearstatcache(true,$path);$before=@lstat($path);
    if(!$before||is_link($path)||!is_file($path)||realpath($path)!==$path||$before['nlink']!==1||$before['size']<1||$before['size']>68719476736||!preg_match('/\.iso\z/iD',$path))throw new RuntimeException('ISO must be an independent regular file, at most 64 GiB, at a canonical /mnt/ path.');
    $hash=hash_file('sha256',$path);clearstatcache(true,$path);$after=@lstat($path);foreach(['dev','ino','size','mtime','ctime'] as $key)if(!$after||$before[$key]!==$after[$key])throw new RuntimeException('ISO changed during checksum verification.');
    if(!is_string($hash))throw new RuntimeException('Unable to hash ISO.');return ['bytes'=>$before['size'],'sha256'=>$hash,'device'=>$before['dev'],'inode'=>$before['ino'],'mtime'=>$before['mtime'],'ctime'=>$before['ctime']];
}
function unmLiveMediaEvidenceValidate(array $e): void {
    if(array_keys($e)!==['bytes','sha256','device','inode','mtime','ctime']||!is_int($e['bytes'])||$e['bytes']<1||$e['bytes']>68719476736||!is_string($e['sha256'])||!preg_match('/\A[a-f0-9]{64}\z/D',$e['sha256']))throw new RuntimeException('Invalid ISO evidence.');
    foreach(['device','inode','mtime','ctime'] as $key)if(!is_int($e[$key])||$e[$key]<0)throw new RuntimeException('Invalid ISO identity.');
}
function unmLiveMediaSource(array $spec): array {
    $out=[];foreach($spec['media'] as $media){$e=unmLiveMediaEvidence($media['path']);$found=false;
        foreach(glob('/proc/'.$spec['qemu']['pid'].'/fd/*')?:[] as $fd){$s=@stat($fd);if($s&&$s['dev']===$e['device']&&$s['ino']===$e['inode']){$found=true;break;}}
        // spec.qemu is the compact native identity, not a process-service
        // snapshot. Re-read it through the same validator; those two record
        // formats are intentionally not interchangeable.
        if(!$found||unmNativeQemu($spec['vmUuid'],$spec['vmName'])!==$spec['qemu'])throw new RuntimeException('Cannot prove the running QEMU holds the exact ISO file.');$out[$media['target']]=$e;
    }return $out;
}
/** Read-only target plan. Copy destinations are job-unique and never overwrite libraries. */
function unmLiveMediaPlan(array $media,array $evidence,array $options,?string $id=null): array {
    if(count($evidence)!==count($media)||array_diff(array_keys($evidence),array_column($media,'target')))throw new RuntimeException('ISO evidence does not cover exactly the attached media.');
    if(array_diff(array_keys($options['isoPaths']),array_column($media,'target')))throw new RuntimeException('ISO mapping refers to an unattached drive.');$plan=[];$total=0;
    foreach($media as $m){$e=$evidence[$m['target']]??null;if(!is_array($e))throw new RuntimeException('ISO evidence is missing.');unmLiveMediaEvidenceValidate($e);
        if($options['isoAction']==='eject')continue;
        if($options['isoAction']==='copy'){
            $root=rtrim((string)unmLoadConfig()['iso_dir'],'/');unmTransportStoragePath($root,'iso',true);if(!is_dir($root)||is_link($root)||realpath($root)!==$root)throw new RuntimeException('Configure a canonical destination ISO directory before copying live media.');
            if(preg_match('~\A/mnt/user0?(?:/|\z)~',$root))throw new RuntimeException('ISO Copy requires a direct-pool ISO directory for exact combined capacity checks. Use matching existing media or configure the destination ISO directory to its physical pool path.');unmLiveFileSystem($root);
            $path=$root.'/unmotion-'.($id??'live-preview').'/'.$m['target'].'.iso';if($id!==null&&(file_exists(dirname($path))||is_link(dirname($path))))throw new RuntimeException('Destination live ISO directory already exists.');$total+=$e['bytes'];
        }else{
            $path=$options['isoPaths'][$m['target']]??$m['path'];unmTransportStoragePath($path,'iso');$actual=unmLiveMediaEvidence($path);if($actual['bytes']!==$e['bytes']||!hash_equals($actual['sha256'],$e['sha256']))throw new RuntimeException('Destination ISO differs: '.$m['target'].'. Map a matching file, choose Copy, or explicitly eject.');
        }
        $plan[]=['target'=>$m['target'],'path'=>$path,'copy'=>$options['isoAction']==='copy','bytes'=>$e['bytes'],'sha256'=>$e['sha256']];
    }
    if($total>0){$free=disk_free_space($root);if($free===false||$total>(int)$free*0.8)throw new RuntimeException('Insufficient destination ISO space, including 20% free-space headroom.');}
    return $plan;
}
function unmLiveMediaCapacity(array $capacity,array $plan): array {
    $copies=array_values(array_filter($plan,static fn($m)=>$m['copy']));if(!$copies)return $capacity;
    $root=rtrim((string)unmLoadConfig()['iso_dir'],'/');$free=disk_free_space($root);if($free===false)throw new RuntimeException('ISO capacity is unavailable.');$group='fs:'.stat($root)['dev'];$fs=trim(unmLiveCommand(['findmnt','-n','-o','FSTYPE','--target',$root]));
    if($fs==='zfs'){$dataset=trim(unmLiveCommand(['findmnt','-n','-o','SOURCE','--target',$root]));$group='zfs:'.explode('/',$dataset)[0];$available=trim(unmLiveCommand(['zfs','get','-Hp','-o','value','available',$dataset]));if(!ctype_digit($available))throw new RuntimeException('ISO dataset quota availability is unknown.');$free=min((int)$free,(int)$available);}
    $items=[];foreach($copies as $m)$items[]=['group'=>$group,'bytes'=>$m['bytes'],'available'=>(int)$free,'kind'=>'iso'];$iso=unmLiveCapacityBudget($items)[0];$merged=false;
    foreach($capacity['groups'] as &$g)if($g['group']===$group){$g['requiredBytes']+=$iso['requiredBytes'];$g['availableBytes']=min($g['availableBytes'],$iso['availableBytes']);$g['headroomBytes']=(int)ceil($g['availableBytes']*0.2);$g['sufficient']=$g['requiredBytes']<=$g['availableBytes']-$g['headroomBytes'];$merged=true;}unset($g);if(!$merged)$capacity['groups'][]=$iso;
    foreach($capacity['groups'] as $g)if(!$g['sufficient'])throw new RuntimeException('Combined VM and ISO copy capacity exceeds available storage plus required headroom.');return $capacity;
}
function unmLiveMediaJobPlan(array $j): void {
    if(!$j['mediaPlan']){if(unmLiveInspectXml($j['persistentXml'])['media']!==[])throw new RuntimeException('ISO plan is missing attached media.');return;}
    $root=$j['mediaRoot']??null;if(!is_string($root)||strlen($root)>2048||!str_starts_with($root,'/mnt/')||str_ends_with($root,'/')||preg_match('~[\x00-\x1f\x7f]|(?:\A|/)\.{1,2}(?:/|\z)|//~D',$root))throw new RuntimeException('Corrupt admitted ISO root.');
    if(count($j['mediaPlan'])>16)throw new RuntimeException('Too many admitted ISO files.');$seen=[];
    foreach($j['mediaPlan'] as $m){
        if(!is_array($m)||array_keys($m)!==['target','path','copy','bytes','sha256']||!is_string($m['target'])||!preg_match('/\A(?:vd|sd|hd)[a-z]\z/D',$m['target'])||isset($seen[$m['target']])||!is_bool($m['copy'])||!is_int($m['bytes'])||$m['bytes']<1||$m['bytes']>68719476736||!is_string($m['sha256'])||!preg_match('/\A[a-f0-9]{64}\z/D',$m['sha256']))throw new RuntimeException('Corrupt ISO copy plan.');
        if(!is_string($m['path'])||strlen($m['path'])>2048||!unmTransportWithin($m['path'],$root)||preg_match('~[\x00-\x1f\x7f]|(?:\A|/)\.{1,2}(?:/|\z)|//~D',$m['path'])||!preg_match('/\.iso\z/iD',$m['path']))throw new RuntimeException('ISO path is outside its admitted root.');$seen[$m['target']]=true;
        if($m['copy']&&$m['path']!==$root.'/unmotion-'.$j['id'].'/'.$m['target'].'.iso')throw new RuntimeException('ISO copy is not in this job\'s independent directory.');
    }
    if(array_map(static fn($m)=>['target'=>$m['target'],'path'=>$m['path']],$j['mediaPlan'])!==unmLiveInspectXml($j['persistentXml'])['media'])throw new RuntimeException('ISO plan differs from the admitted XML.');
}
function unmLiveMediaTargetXml(string $xml,array $plan,bool $eject=false): string {
    $d=unmCpuCompatibilityXml($xml);$xp=new DOMXPath($d);$media=unmLiveMediaXml($xp);$maps=array_column($plan,'path','target');
    foreach($xp->query('/domain/devices/disk[@device="cdrom"]') as $disk){$target=$xp->evaluate('string(target/@dev)',$disk);$source=$xp->query('./source',$disk)->item(0);if(!$source||$source->getAttribute('file')==='')continue;
        if($eject){$disk->removeChild($source);continue;}if(!isset($maps[$target]))throw new RuntimeException('ISO mapping is incomplete.');$source->setAttribute('file',$maps[$target]);$source->removeAttribute('index');
    }
    if(!$eject&&count($maps)!==count($media))throw new RuntimeException('ISO mapping contains unexpected media.');return $d->saveXML();
}
function unmLiveMediaReservations(array $peer): array {
    $out=[];foreach(glob(unmLiveRoot().'/jobs/*/job.json')?:[] as $path){$j=unmLoadJson($path);if(($j['role']??'')!=='destination'||($j['sourceHostId']??'')!==($peer['hostId']??'')||($j['liveOptionsVersion']??null)!==1||($j['mediaSealed']??true)!==false||($j['state']??'')!=='DESTINATION_READY')continue;
        $storage=[];foreach($j['mediaPlan']??[] as $m)if(($m['copy']??false)===true)$storage[]=['kind'=>'iso','destination'=>$m['path']];
        try{$j=unmLiveJob($j['id']);if(!unmLiveAlive($j))continue;}catch(Throwable){continue;}
        if($storage)$out[]=['id'=>$j['id'],'vmUuid'=>$j['vmUuid'],'peerId'=>$peer['id'],'sourceHostId'=>$peer['hostId'],'storage'=>$storage,'files'=>[],'hostStatePaths'=>[],'liveMediaJob'=>$j['id']];
    }return $out;
}
function unmLiveMediaWriteGuard(array $r): void {
    $j=unmLiveJob($r['liveMediaJob']);if($j['role']!=='destination'||$j['vmUuid']!==$r['vmUuid']||$j['sourceHostId']!==$r['sourceHostId']||($j['mediaSealed']??true)!==false||!unmLiveAlive($j))throw new RuntimeException('Live ISO upload permission has expired or been sealed.');
    $storage=[];foreach($j['mediaPlan'] as $m)if($m['copy']){unmTransportStoragePath($m['path'],'iso');$storage[]=['kind'=>'iso','destination'=>$m['path']];}if(($r['storage']??null)!==$storage)throw new RuntimeException('Live ISO write plan changed.');
    $state=unmLiveVmState($j['vmUuid']);if($state['state']!=='undefined'||!$state['qemuAbsent'])throw new RuntimeException('Live ISO upload requires an absent incoming VM.');
}
function unmLiveMediaSeal(array $j): array {
    if(($j['liveOptionsVersion']??null)!==1)return $j;
    $state=unmLiveVmState($j['vmUuid']);if($j['role']!=='destination'||!unmLiveAlive($j)||$state['state']!=='undefined'||!$state['qemuAbsent'])throw new RuntimeException('ISO sealing requires the exact unstarted incoming job.');
    foreach($j['mediaPlan']??[] as $m){$e=unmLiveMediaEvidence($m['path']);if($e['bytes']!==$m['bytes']||!hash_equals($e['sha256'],$m['sha256']))throw new RuntimeException('Incoming ISO checksum verification failed.');if($m['copy'])unmLiveCommand(['sync','-f',$m['path']]);}
    $j['mediaSealed']=true;unmLiveStoreJob($j);unmLiveCommand(['sync','-f',unmLiveJobPath($j['id'])]);unmLiveAuthority($j,'RECEIVING',$j['diskPath']);return $j;
}
function unmLiveMediaCopy(array $j,array $peer,array $plan): void {
    $until=microtime(true)+unmLiveTransferSeconds($j);
    foreach($plan as $m){if(!$m['copy'])continue;$sources=array_column($j['spec']['media'],'path','target');$source=$sources[$m['target']]??null;if(!is_string($source))throw new RuntimeException('Source ISO is missing.');
        $e=unmLiveMediaEvidence($source);if($e!==$j['spec']['mediaEvidence'][$m['target']])throw new RuntimeException('Source ISO changed after admission.');
        $command=unmLiveCommand(['/usr/local/sbin/unmotion-transport','rsync-command',$m['path']]);
        $rsh=['/usr/bin/ssh','-F','/dev/null','-T','-c',unmSshCipher(['ssh_cipher'=>$j['sshCipher']]),'-p',(string)$peer['port'],'-i',$peer['keyPath'],'-o','ControlMaster=no','-o','ControlPath=none','-o','IdentitiesOnly=yes','-o','IdentityAgent=none','-o','ClearAllForwardings=yes','-o','BatchMode=yes','-o','Compression=no','-o','ConnectTimeout=10','-o','ServerAliveInterval=15','-o','ServerAliveCountMax=3','-o','StrictHostKeyChecking=yes','-o','UserKnownHostsFile='.$peer['knownHosts'],'-o','GlobalKnownHostsFile=/dev/null','-o','UpdateHostKeys=no'];
        $remote='root@'.(str_contains($peer['host'],':')?'['.$peer['host'].']':$peer['host']);
        $args=['/usr/bin/rsync','-rt','--numeric-ids','--protect-args','-e',implode(' ',array_map('escapeshellarg',$rsh)),'--rsync-path='.trim($command),'--',$source,$remote.'::transfer/'.basename($m['path'])];
        $p=proc_open($args,[0=>['file','/dev/null','r'],1=>['file',dirname(unmLiveJobPath($j['id'])).'/media-copy.log','a'],2=>['file',dirname(unmLiveJobPath($j['id'])).'/media-copy.log','a']],$pipes);if(!$p)throw new RuntimeException('Unable to start ISO copy.');$identity=null;
        try{$identity=unmLiveChildIdentity($p,$args);$exit=null;
            do{$s=proc_get_status($p);if(!$s['running']){$exit=$s['exitcode'];break;}if(is_file($j['runtime'].'/cancel')||microtime(true)>$until)throw new RuntimeException('ISO staging cancelled or exceeded its deadline.');usleep(100000);}while(true);
            if($exit!==0)throw new RuntimeException('ISO staging failed; see media-copy.log.');
        }finally{if($identity&&unmProcessIdentityMatches($identity))unmProcessStop($identity,1000);proc_close($p);}
    }
}
