<?php
// SPDX-License-Identifier: GPL-3.0-only
// Copyright (C) 2026 Richard Skinner
declare(strict_types=1);
require __DIR__.'/../src/rootfs/usr/local/emhttp/plugins/unmotion/include/lib.php';
$count=0;
function ok054(bool $pass,string $case):void {global $count;if(!$pass)throw new RuntimeException($case);$count++;}
function no054(callable $op,string $case):void {try{$op();}catch(RuntimeException){ok054(true,$case);return;}throw new RuntimeException('Unexpected admission: '.$case);}
$uuid='11111111-1111-4111-8111-111111111111';$name='Lab clipboard';
$alias='/mnt/user/domains/Lab clipboard/root.img';$disk='/mnt/cache/domains/Lab clipboard/root.img';$second='/mnt/user/domains/Lab clipboard/data.img';$secondDirect='/mnt/cache/domains/Lab clipboard/data.img';
$clip='<channel type="qemu-vdagent"><source><clipboard copypaste="yes"/><mouse mode="client"/></source><target type="virtio" name="com.redhat.spice.0" state="connected"/><alias name="channel1"/><address type="virtio-serial" controller="0" bus="0" port="2"/></channel>';
$drive=static fn(string $p,string $t)=>'<disk type="file" device="disk"><driver type="raw" cache="writeback"/><source file="'.$p.'"/><target dev="'.$t.'" bus="virtio"/></disk>';
$xml='<domain type="kvm"><name>'.$name.'</name><uuid>'.$uuid.'</uuid><memory unit="KiB">524288</memory><vcpu>2</vcpu><os><type arch="x86_64" machine="pc-q35-10.2">hvm</type></os><cpu mode="custom" match="exact"><model fallback="forbid">Skylake-Server-v5</model></cpu><devices>'.$drive($alias,'vda').$drive($second,'vdb').$clip.'</devices></domain>';
$xp=static fn(string $v)=>unmNativeDomain($v)['xpath'];
$clipboard=unmClipboardChannelXml($xp($xml));ok054($clipboard===['clipboard'=>'yes','mouse'=>'client'],'standard clipboard with active metadata');
$direct=str_replace([$alias,$second],[$disk,$secondDirect],$xml);
unmTransportValidateDomainXml($direct,$uuid,null,['clipboardChannelVersion'=>1]);ok054(true,'restricted XML validation allows standard clipboard');
foreach(['9.2','10.0'] as $old)no054(fn()=>unmLiveInspectXml(str_replace('q35-10.2','q35-'.$old,$direct)),'QEMU machine version lacks live clipboard migration state');
unmTransportValidateDomainXml(str_replace('q35-10.2','q35-9.2',$direct),$uuid,null,['clipboardChannelVersion'=>1]);ok054(true,'ordinary transport allows older clipboard VM with powered-off handover');
no054(fn()=>unmTransportValidateDomainXml($direct,$uuid,null,[]),'ordinary preflight must not send clipboard XML to an older receiver');
foreach([
    '<source>'=>'<source path="/etc/config">',
    '<clipboard copypaste="yes"/>'=>'<clipboard copypaste="yes" socket="/tmp/test.sock"/>',
    '<mouse mode="client"/>' => '<mouse mode="other"/>',
    '<target type="virtio" name="com.redhat.spice.0" state="connected"/>' => '<target type="guestfwd" name="com.redhat.spice.0"/>',
    'name="com.redhat.spice.0"'=>'name="org.qemu.guest_agent.0"',
    '<alias name="channel1"/>' => '<log file="/tmp/not-an-endpoint"/>',
    '</channel>' => '</channel>'.$clip,
] as $a=>$b)no054(fn()=>unmClipboardChannelXml($xp(str_replace($a,$b,$xml))),'malformed clipboard: '.$a);
no054(fn()=>unmTransportValidateDomainXml(str_replace($clip,'<channel type="tcp"><target type="virtio"/></channel>',$direct),$uuid,null),'external channel backend still refused');
ok054(count(unmLiveDisksXml($xp($xml),true))===2,'source shape accepts aliases without granting runtime admission');
no054(fn()=>unmLiveInspectXml($xml),'receiver cannot accept a logical source path');
no054(fn()=>unmLiveDisksXml($xp(str_replace('/mnt/user/','/mnt/user0/',$xml)),true),'user0 remains unsupported');
$proof=static fn(string $a)=>['path'=>str_replace('/mnt/user/','/mnt/cache/',$a),'identity'=>['device'=>'local','inode'=>$a]];
$qemu=['pid'=>1234];
$result=unmLiveSourceAliasXml($xml,str_replace($alias,$disk,$xml),$uuid,$name,$qemu,$proof);
ok054($result['aliases']===['vda'=>$alias,'vdb'=>$second]&&array_column(unmLiveInspectXml($result['live'])['disks'],'path')===[$disk,$secondDirect],'normalize mixed active/saved and multiple sources');
ok054($result['liveHash']===unmLiveXmlHash($xml)&&$result['savedHash']!==$result['liveHash'],'retain exact pre-normalization hashes');
no054(fn()=>unmLiveSourceAliasXml($xml,str_replace($alias,$second,$xml),$uuid,$name,$qemu,$proof),'duplicate or inconsistent saved alias');
no054(fn()=>unmLiveSourceAliasXml($xml,$xml,$uuid,$name,$qemu,fn()=>['path'=>'/mnt/cache/foreign.img']),'proof cannot redirect disk suffix');
no054(fn()=>unmLiveSourceAliasXml($xml,$xml,$uuid,$name,$qemu,fn()=>throw new RuntimeException('No matching QEMU FD')),'missing live proof refuses source normalization');
no054(fn()=>unmLiveTargetXml($result['live'],['vda'=>$alias,'vdb'=>$secondDirect]),'destination rewrite must not use a share alias');
$target=unmLiveTargetXml($result['live'],['vda'=>'/mnt/zfspool/domains/clone/root.img','vdb'=>'/mnt/zfspool/domains/clone/data.img']);
ok054(unmClipboardChannelXml($xp($target))===$clipboard&&!str_contains($target,'/mnt/user/'),'direct destination with unchanged clipboard');
$admit=['vmUuid'=>$uuid,'vmName'=>$name,'disks'=>unmLiveInspectXml($result['live'])['disks'],'role'=>'source','state'=>'OWNER','clipboardChannel'=>$clipboard,'sourceDiskAliases'=>$result['aliases']];
unmLiveNativeBinding(unmNativeDomain($xml),$admit);ok054(true,'source hook binds known aliases to exact IDs');
no054(fn()=>unmLiveNativeBinding(unmNativeDomain($xml),array_replace($admit,['role'=>'destination'])),'source aliases unavailable to receiver');
no054(fn()=>unmLiveNativeBinding(unmNativeDomain(str_replace($alias,'/mnt/user/domains/Other/root.img',$xml)),$admit),'substituted alias');
no054(fn()=>unmLiveNativeBinding(unmNativeDomain(str_replace('copypaste="yes"','copypaste="no"',$xml)),$admit),'mutated clipboard on hook input');
no054(fn()=>unmLiveNativeDecision($admit,unmNativeDomain($xml),'prepare','begin',null,'fixture-boot',200),'rolled-back alias must first release the temporary fence');
if(PHP_OS_FAMILY==='Linux'){
    $file=tempnam(sys_get_temp_dir(),'unmotion-fd-');$writer=fopen($file,'r+b');
    try{
        ok054(unmLiveWritableDiskFd(['pid'=>getmypid()],$file,stat($file)),'real proc FD matches writable regular file');
        $wrong=stat($file);$wrong['ino']++;ok054(!unmLiveWritableDiskFd(['pid'=>getmypid()],$file,$wrong),'same path with wrong inode refused');
    }finally{fclose($writer);unlink($file);}
}
echo "$count clipboard and verified user-share live migration checks passed.\n";
