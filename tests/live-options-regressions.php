<?php
// SPDX-License-Identifier: GPL-3.0-only
// Copyright (C) 2026 Richard Skinner
declare(strict_types=1);
require __DIR__.'/../src/rootfs/usr/local/emhttp/plugins/unmotion/include/lib.php';
$checks=0;
function optionsCheck(bool $ok,string $why): void {global $checks;if(!$ok)throw new RuntimeException($why);$checks++;}
function optionsReject(callable $f,string $why): void {try{$f();}catch(Throwable){optionsCheck(true,$why);return;}throw new RuntimeException('Accepted: '.$why);}
$xml='<domain type="kvm"><name>Squid Proxy</name><uuid>11111111-1111-4111-8111-000000000001</uuid><memory unit="KiB">524288</memory><vcpu cpuset="0-3">2</vcpu><os><type arch="x86_64" machine="pc-q35-9.2">hvm</type></os><cpu mode="custom" match="exact"><model fallback="forbid">Skylake-Server-v5</model></cpu><cputune><vcpupin vcpu="0" cpuset="0-1"/><vcpupin vcpu="1" cpuset="2-3"/><emulatorpin cpuset="0-3"/><shares>2048</shares></cputune><devices><disk type="file" device="disk"><driver name="qemu" type="raw" cache="writeback"/><source file="/mnt/cache/domains/Squid Proxy/vdisk.img"/><target dev="vda" bus="virtio"/></disk><disk type="file" device="cdrom"><driver name="qemu" type="raw"/><source file="/mnt/cache/isos/Squid Proxy.iso"/><target dev="sda" bus="sata"/><readonly/></disk></devices></domain>';
$spec=unmLiveInspectXml($xml);optionsCheck($spec['tuning']['pinned']&&count($spec['media'])===1,'writeback, pinning and read-only ISO are structurally supported');
$unpin=unmLiveOptions([],1800);$placed=unmLivePlaceCpu($xml,$unpin);optionsCheck(!unmLiveInspectXml($placed)['tuning']['pinned']&&str_contains($placed,'<shares>2048</shares>'),'unpin preserves ordinary CPU shares');
$map=unmLiveOptions(['pinning'=>'map','cpuSet'=>'8-11,10','timeoutSeconds'=>3600],1800);$placed=unmLivePlaceCpu($xml,$map);optionsCheck(str_contains($placed,'cpuset="8,9,10,11"')&&!str_contains($placed,'vcpupin'),'explicit CPU set replaces source thread pins');
$xp=new DOMXPath(unmCpuCompatibilityXml($placed));$hash=unmLiveCpuTuningXml($xp)['hash'];$xp2=new DOMXPath(unmCpuCompatibilityXml(str_replace('8,9,10,11','8-11',$placed)));optionsCheck(unmLiveCpuTuningXml($xp2)['hash']===$hash,'libvirt CPU-set range normalization preserves the binding');
$pretty=new DOMDocument();$pretty->preserveWhiteSpace=false;$pretty->loadXML($placed);$pretty->formatOutput=true;$native=unmNativeDomain($pretty->saveXML());optionsCheck(unmLiveCpuTuningXml($native['xpath'])['hash']===$hash,'native whitespace-preserving hook and asynchronous parser bind identical pretty-printed tuning');
$mutated=unmNativeDomain(str_replace('2048','4096',$pretty->saveXML()));optionsCheck(unmLiveCpuTuningXml($mutated['xpath'])['hash']!==$hash,'whitespace normalization does not permit changed shares');
foreach(['','^0','4-1','1,,2','1;id','99999','0-5000'] as $bad)optionsReject(fn()=>unmLiveCpuSet($bad),'invalid CPU set '.$bad);
foreach([0,299,86401,'3600',true] as $bad)optionsReject(fn()=>unmLiveOptions(['timeoutSeconds'=>$bad],1800),'invalid deadline');
optionsCheck(unmLiveTransferSeconds([])===1800&&unmLiveTransferSeconds(['transferSeconds'=>86400])===86400,'old jobs keep 30 minutes; new jobs can select 24 hours');
optionsCheck(unmLiveDataWithinWindow(100,7300,['transferSeconds'=>7200])&&!unmLiveDataWithinWindow(100,7421,['transferSeconds'=>7200]),'transport window includes only bounded completion grace');
optionsReject(fn()=>unmLiveOptions(['isoAction'=>'eject','isoPaths'=>['sda'=>'/mnt/cache/isos/x.iso']],1800),'ejection cannot carry hidden path mappings');
foreach(['/etc/shadow','/mnt/cache/isos/../x.iso','/mnt/cache/isos/x.iso,extra','/mnt/cache/isos/x.raw'] as $bad)optionsReject(fn()=>unmLiveOptions(['isoPaths'=>['sda'=>$bad]],1800),'invalid ISO path');
$plan=[['target'=>'sda','path'=>'/mnt/other/isos/Squid Proxy.iso']];$remapped=unmLiveMediaTargetXml($xml,$plan);optionsCheck(unmLiveInspectXml($remapped)['media'][0]['path']===$plan[0]['path'],'ISO mapping preserves the read-only drive');
$ejected=unmLiveMediaTargetXml($xml,[],true);optionsCheck(unmLiveInspectXml($ejected)['media']===[]&&str_contains($ejected,'device="cdrom"'),'eject keeps the empty CD-ROM device');
optionsReject(fn()=>unmLiveInspectXml(str_replace('<readonly/>','',$xml)),'writable CD-ROM denied');
optionsReject(fn()=>unmLiveInspectXml(str_replace('cache="writeback"','cache="unsafe"',$xml)),'unsafe cache denied');
optionsReject(fn()=>unmLiveInspectXml(str_replace('<shares>2048</shares>','<vcpusched scheduler="fifo"/>',$xml)),'realtime CPU scheduling remains excluded');
$fw='<qemu:commandline xmlns:qemu="http://libvirt.org/schemas/domain/qemu/1.0"><qemu:arg value="-fw_cfg"/><qemu:arg value="opt/ovmf/X-PciMmio64Mb,string=65536"/></qemu:commandline>';
$withFw=str_replace('</domain>',$fw.'</domain>',$xml);optionsCheck(unmLiveInspectXml($withFw)['firmwareSetting']===65536,'reviewed OVMF literal survives live inspection');
foreach(['65536,file=/etc/shadow','16777217','-1','01'] as $bad)optionsReject(fn()=>unmLiveInspectXml(str_replace('string=65536','string='.$bad,$withFw)),'unsafe OVMF value denied');
optionsReject(fn()=>unmLiveInspectXml(str_replace('</qemu:commandline>','<qemu:arg value="-S"/></qemu:commandline>',$withFw)),'additional QEMU arguments denied');
$native=unmNativeDomain($withFw);$xp=$native['xpath'];$nSpec=unmLiveInspectXml($withFw);$record=['vmUuid'=>$nSpec['vmUuid'],'vmName'=>$nSpec['vmName'],'diskPath'=>$nSpec['diskPath'],'disks'=>$nSpec['disks'],'firmware'=>$nSpec['firmware'],'tpm'=>$nSpec['tpm'],'liveOptionsVersion'=>1,'media'=>$nSpec['media'],'firmwareSetting'=>65536,'cpuTuningHash'=>unmLiveCpuTuningXml($xp)['hash'],'mediaReady'=>false,'role'=>'destination','state'=>'RECEIVING','jobId'=>'live-'.str_repeat('a',24),'bootId'=>'fixture-boot','expiresAt'=>200];
$decision=fn($r,$d=null)=>unmLiveNativeDecision($r,$d??$native,'migrate','begin',null,'fixture-boot',100);
optionsReject(fn()=>$decision($record),'unsealed ISO cannot consume a native incoming permit');$record['mediaReady']=true;
optionsCheck($decision($record)['phase']==='INCOMING','sealed exact ISO/firmware/tuning can consume one incoming permit');
foreach(['media'=>[],'firmwareSetting'=>65535,'cpuTuningHash'=>str_repeat('f',64),'liveOptionsVersion'=>2,'bootId'=>'old-boot','expiresAt'=>99] as $key=>$bad)optionsReject(fn()=>$decision(array_replace($record,[$key=>$bad])),'changed native options contract '.$key);
optionsReject(fn()=>$decision($record,unmNativeDomain(str_replace('2048','4096',$withFw))),'native hook rejects changed CPU shares');
optionsReject(fn()=>$decision($record,unmNativeDomain(str_replace('Squid Proxy.iso','other.iso',$withFw))),'native hook rejects changed media path');
$legacy=$record;foreach(['liveOptionsVersion','media','firmwareSetting','cpuTuningHash','mediaReady'] as $key)unset($legacy[$key]);optionsReject(fn()=>$decision($legacy),'legacy admission cannot acquire new media/pinning/firmware permissions');
echo "$checks live options checks passed.\n";
