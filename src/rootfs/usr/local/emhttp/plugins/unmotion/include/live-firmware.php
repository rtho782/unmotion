<?php
// SPDX-License-Identifier: GPL-3.0-only
// Copyright (C) 2026 Richard Skinner
declare(strict_types=1);

/** Shared literal firmware exception; usable by the command-free native hook. */
function unmLiveValidateOvmfPciMmio64(DOMElement $commandline): void {
    $error='Only the numeric OVMF X-PciMmio64Mb firmware setting is permitted in a custom QEMU command line.';
    if($commandline->attributes->length!==0)throw new RuntimeException($error);$args=[];
    foreach($commandline->childNodes as $child){
        if($child instanceof DOMComment||($child instanceof DOMText&&trim($child->textContent)===''))continue;
        if(!$child instanceof DOMElement||$child->namespaceURI!=='http://libvirt.org/schemas/domain/qemu/1.0'||$child->localName!=='arg'||$child->attributes->length!==1||$child->childNodes->length!==0)throw new RuntimeException($error);
        $value=$child->getAttributeNode('value');if(!$value||($value->namespaceURI!==null&&$value->namespaceURI!==''))throw new RuntimeException($error);$args[]=$value->value;
    }
    if(count($args)!==2||$args[0]!=='-fw_cfg'||!preg_match('~\A(?:name=)?opt/ovmf/X-PciMmio64Mb,string=(0|[1-9][0-9]{0,7})\z~D',$args[1],$m)||(int)$m[1]>16777216)throw new RuntimeException($error);
}
function unmLiveFirmwareSettingsXml(DOMXPath $xp): ?int {
    $block=null;$value=null;
    foreach($xp->query('//*') as $node){
        if(!$node->namespaceURI||in_array($node->namespaceURI,['http://unraid','unraid'],true))continue;
        if($node->namespaceURI==='http://libvirt.org/schemas/domain/qemu/1.0'&&$node->localName==='commandline'&&$node->parentNode->isSameNode($xp->document->documentElement)&&$block===null){
            unmLiveValidateOvmfPciMmio64($node);$block=$node;$value=(int)substr($node->getElementsByTagNameNS($node->namespaceURI,'arg')->item(1)->getAttribute('value'),strrpos($node->getElementsByTagNameNS($node->namespaceURI,'arg')->item(1)->getAttribute('value'),'=')+1);continue;
        }
        if($block!==null&&$node->parentNode->isSameNode($block))continue;
        throw new RuntimeException('Custom executable extensions or managed recovery metadata are not supported by live migration.');
    }
    return $value;
}
require_once __DIR__.'/xml-canonical.php';

/** Pure structural validation, also used by the local-only native start fence. */
function unmLiveFirmwareXml(DOMXPath $xp,string $uuid): ?array {
    $loaders=$xp->query('/domain/os/loader');$vars=$xp->query('/domain/os/nvram');
    if(!$loaders->length&&!$vars->length)return null;
    if($loaders->length!==1||$vars->length!==1||$xp->evaluate('string(/domain/os/@firmware)')!=='')throw new RuntimeException('Live UEFI requires explicit pflash firmware and one raw NVRAM file.');
    $loader=$loaders->item(0);$nvram=$vars->item(0);$path=trim($loader->textContent);$nv=trim($nvram->textContent);
    if(!preg_match('~\A/usr/share/qemu/ovmf-x64/OVMF_CODE-pure-efi(?:-tpm)?\.fd\z~D',$path)||$loader->getAttribute('readonly')!=='yes'||$loader->getAttribute('type')!=='pflash'||!in_array($loader->getAttribute('format'),['','raw'],true)||$loader->getAttribute('stateless')==='yes'||$loader->getElementsByTagName('*')->length)throw new RuntimeException('Live UEFI supports reviewed, read-only raw Unraid OVMF firmware only.');
    if(!preg_match('~\A/etc/libvirt/qemu/nvram/'.preg_quote($uuid,'~').'_[A-Za-z0-9_.-]{1,160}\.fd\z~D',$nv)||!in_array($nvram->getAttribute('format'),['','raw'],true)||!in_array($nvram->getAttribute('type'),['','file'],true)||$nvram->getElementsByTagName('*')->length)throw new RuntimeException('Live UEFI requires a UUID-scoped raw NVRAM file in libvirt storage.');
    foreach($loader->attributes as $a)if(!in_array($a->name,['readonly','type','format','secure','stateless'],true))throw new RuntimeException('Unsupported live firmware option.');
    foreach($nvram->attributes as $a)if(!in_array($a->name,['format','type','template','templateFormat'],true))throw new RuntimeException('Unsupported live NVRAM option.');
    if($nvram->hasAttribute('template')&&!preg_match('~\A/usr/share/qemu/ovmf-x64/OVMF_VARS-pure-efi(?:-tpm)?\.fd\z~D',$nvram->getAttribute('template')))throw new RuntimeException('Unsupported NVRAM template.');
    if(!in_array($nvram->getAttribute('templateFormat'),['','raw'],true))throw new RuntimeException('Unsupported NVRAM template format.');
    return ['loaderPath'=>$path,'nvramPath'=>$nv,'xmlHash'=>hash('sha256',unmXmlCanonical($loader).unmXmlCanonical($nvram))];
}
