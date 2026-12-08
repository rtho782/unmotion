<?php
// SPDX-License-Identifier: GPL-3.0-only
// Copyright (C) 2026 Richard Skinner
declare(strict_types=1);

/** Resolve a real shfs alias on this host; a plausible suffix is not proof. */
function unmLiveResolveSourceAlias(string $alias): string {
    if(!unmLiveIsSourceAlias($alias))throw new RuntimeException('Only /mnt/user share aliases are eligible for live source resolution.');
    unmLiveDiskIdentity(['path'=>$alias,'target'=>'vda','format'=>'raw'],true);
    clearstatcache(true);
    if(is_link($alias)||!is_file($alias)||realpath($alias)!==$alias||trim(unmLiveCommand(['findmnt','-n','-o','FSTYPE','--target',$alias]))!=='fuse.shfs')throw new RuntimeException('A live user-share disk must be an ordinary file on Unraid shfs, not a redirected path.');
    $result=unmResolveUserSharePath($alias);$path=$result['physicalPath']??'';
    $location=trim(unmLiveCommand(['getfattr','-n','system.LOCATION','--only-values','--absolute-names','--',$alias],null,5));
    if(!preg_match('/\A[A-Za-z0-9][A-Za-z0-9_.-]{0,63}\z/D',$location)||in_array($location,['user','user0','remotes','disks','addons'],true)||$path!==('/mnt/'.$location.substr($alias,9))||($result['candidates']??null)!==[$path]||!empty($result['ambiguous']))throw new RuntimeException('Cannot prove a unique physical file for live user-share disk: '.$alias);
    // The general resolver excludes symlinks when listing candidates. A second
    // redirected copy of this suffix must not count as a unique source here.
    foreach(glob('/mnt/*',GLOB_ONLYDIR)?:[] as $root){
        if(in_array(basename($root),['user','user0','remotes','disks','addons'],true))continue;
        $candidate=$root.substr($alias,9);
        for($p=$candidate;$p!=='/mnt'&&$p!==dirname($p);$p=dirname($p))if(is_link($p)&&(file_exists($candidate)||is_link($candidate)))throw new RuntimeException('A redirected copy makes this live user-share disk ambiguous.');
        if($candidate!==$path&&file_exists($candidate))throw new RuntimeException('A second copy makes this live user-share disk ambiguous.');
    }
    unmLiveFileSystem($path);
    return $path;
}

/** Confirm the same canonical file is already open writable by this QEMU. */
function unmLiveWritableDiskFd(array $qemu,string $path,array $file): bool {
    foreach(glob('/proc/'.$qemu['pid'].'/fd/*')?:[] as $fd){
        clearstatcache(true,$fd);if(@readlink($fd)!==$path)continue;
        $stat=@stat($fd);$info=@file_get_contents('/proc/'.$qemu['pid'].'/fdinfo/'.basename($fd));
        if(!$stat||!is_string($info)||!preg_match('/^flags:\s+([0-7]+)$/m',$info,$m)||(octdec($m[1])&3)===0)continue;
        if(($stat['mode']&0170000)===0100000&&$stat['nlink']===1&&$stat['dev']===$file['dev']&&$stat['ino']===$file['ino'])return true;
    }
    return false;
}

function unmLiveProveSourceAlias(string $alias,string $uuid,string $name,?array $qemu,?callable $resolve=null,?callable $process=null,?callable $open=null,?callable $identity=null): array {
    $resolve??='unmLiveResolveSourceAlias';$process??='unmNativeQemu';$open??='unmLiveWritableDiskFd';$identity??='unmLiveCleanupFileIdentity';
    $path=$resolve($alias);$stable=$identity($path);
    if($qemu!==null){
        clearstatcache(true,$path);$file=@lstat($path);
        if(!$file||($file['mode']&0170000)!==0100000||$file['nlink']!==1||$process($uuid,$name)!==$qemu||!$open($qemu,$path,$file)||$process($uuid,$name)!==$qemu)throw new RuntimeException('The running QEMU does not hold the exact direct file for this live user-share disk: '.$alias);
        clearstatcache(true,$path);$after=@lstat($path);
        if(!$after||$file['dev']!==$after['dev']||$file['ino']!==$after['ino']||$after['nlink']!==1)throw new RuntimeException('Live user-share backing file changed during QEMU verification.');
    }
    if($resolve($alias)!==$path||$identity($path)!==$stable)throw new RuntimeException('Live user-share backing changed during verification.');
    return ['path'=>$path,'identity'=>$stable];
}

/** Normalize private XML copies only. Never redefine or reopen the source VM. */
function unmLiveSourceAliasXml(string $live,string $saved,string $uuid,string $name,array $qemu,?callable $prove=null): array {
    $prove??='unmLiveProveSourceAlias';
    $docs=[unmCpuCompatibilityXml($live),unmCpuCompatibilityXml($saved)];$aliases=[];$proof=[];
    foreach($docs as $d){
        $xp=new DOMXPath($d);
        foreach(unmLiveDisksXml($xp,true) as $disk){
            $alias=$disk['path'];if(!unmLiveIsSourceAlias($alias))continue;
            $target=$disk['target'];if(isset($aliases[$target])&&$aliases[$target]!==$alias)throw new RuntimeException('Running and saved live disk aliases disagree.');
            $aliases[$target]=$alias;$proof[$target]??=$prove($alias,$uuid,$name,$qemu);
            $disk['path']=$proof[$target]['path'];unmLiveDiskIdentity($disk);
            // A proof may only remove the share prefix, not retarget the disk.
            if(!unmLiveAliasMatchesDirect($alias,$disk['path']))throw new RuntimeException('User-share proof did not identify the same relative disk path.');
            foreach($xp->query('/domain/devices/disk[@device="disk"]') as $node)
                if($xp->evaluate('string(target/@dev)',$node)===$target)$xp->query('./source/@file',$node)->item(0)->value=$disk['path'];
        }
    }
    if(!$aliases)return ['live'=>$live,'saved'=>$saved];
    return ['live'=>$docs[0]->saveXML(),'saved'=>$docs[1]->saveXML(),'aliases'=>$aliases,'proof'=>$proof,'liveHash'=>unmLiveXmlHash($live),'savedHash'=>unmLiveXmlHash($saved)];
}

function unmLiveSourceAliasProof(array $spec,?array $qemu,?string $path=null): void {
    foreach($spec['sourceAliases']??[] as $target=>$alias){
        $expected=$spec['sourceAliasProof'][$target]??null;
        if(!is_array($expected)||!is_string($expected['path']??null))throw new RuntimeException('Missing admitted live source alias proof.');
        if($path!==null&&$path!==$expected['path'])continue;
        if(unmLiveProveSourceAlias($alias,$spec['vmUuid'],$spec['vmName'],$qemu)!==$expected)throw new RuntimeException('Live user-share backing no longer matches admission; retain the data and review.');
    }
}

function unmLiveSourceAliasCurrent(array $spec): void {
    if(empty($spec['sourceAliases']))return;
    $id=$spec['vmUuid'];
    $live=unmLiveCommand(['virsh','dumpxml',$id,'--migratable','--security-info']);
    $saved=unmLiveCommand(['virsh','dumpxml',$id,'--inactive','--security-info']);
    if(unmLiveXmlHash($live)!==($spec['sourceAliasLiveHash']??null)||unmLiveXmlHash($saved)!==($spec['sourceAliasSavedHash']??null))throw new RuntimeException('User-share disk VM XML changed during live admission.');
    unmLiveSourceAliasProof($spec,$spec['qemu']);
}
