<?php
// SPDX-License-Identifier: GPL-3.0-only
// Copyright (C) 2026 Richard Skinner
declare(strict_types=1);

/** QEMU's internal clipboard backend, not a host socket or network channel. */
function unmClipboardChannelXml(DOMXPath $xp): ?array {
    $nodes=$xp->query('/domain/devices/channel[@type="qemu-vdagent"]');if(!$nodes->length)return null;
    $fail=static function(): never {throw new RuntimeException('Only the standard internal qemu-vdagent clipboard channel is supported.');};
    if($nodes->length!==1)$fail();
    $attrs=static function(DOMElement $n,array $allowed)use($fail):void {
        if($n->namespaceURI)$fail();
        foreach($n->attributes as $a)if($a->namespaceURI||!in_array($a->name,$allowed,true))$fail();
    };
    $children=static function(DOMElement $n,array $allowed)use($fail):array {
        $out=[];
        foreach($n->childNodes as $c){
            if($c instanceof DOMComment||$c instanceof DOMText&&trim($c->textContent)==='')continue;
            if(!$c instanceof DOMElement||$c->namespaceURI||!in_array($c->tagName,$allowed,true)||isset($out[$c->tagName]))$fail();
            $out[$c->tagName]=$c;
        }return $out;
    };
    $n=$nodes->item(0);$attrs($n,['type']);$c=$children($n,['source','target','alias','address']);$t=$c['target']??null;
    if(!$t)$fail();$attrs($t,['type','name','state']);$children($t,[]);
    if($t->getAttribute('type')!=='virtio'||!in_array($t->getAttribute('name'),['','com.redhat.spice.0'],true)||!in_array($t->getAttribute('state'),['','connected','disconnected'],true))$fail();
    // The default is the same guest port. Do not admit a duplicate port via another backend.
    foreach($xp->query('/domain/devices/channel/target[@name="com.redhat.spice.0"]') as $other)if(!$other->isSameNode($t))$fail();
    $out=['clipboard'=>'no','mouse'=>'client'];
    if(isset($c['source'])){
        $attrs($c['source'],[]);
        foreach($children($c['source'],['clipboard','mouse']) as $tag=>$node){
            $key=$tag==='clipboard'?'copypaste':'mode';$attrs($node,[$key]);$children($node,[]);
            $value=$node->getAttribute($key);if(!in_array($value,$tag==='clipboard'?['yes','no']:['client','server'],true))$fail();
            $out[$tag]=$value;
        }
    }
    if(isset($c['alias'])){$a=$c['alias'];$attrs($a,['name']);$children($a,[]);if(!preg_match('/\A[A-Za-z0-9_.-]{1,64}\z/D',$a->getAttribute('name')))$fail();}
    if(isset($c['address'])){
        $a=$c['address'];$attrs($a,['type','controller','bus','port']);$children($a,[]);
        if($a->getAttribute('type')!=='virtio-serial')$fail();
        foreach(['controller','bus','port'] as $k)if($a->hasAttribute($k)&&!preg_match('/\A(?:0|[1-9][0-9]{0,4})\z/D',$a->getAttribute($k)))$fail();
    }
    return $out;
}

function unmLiveClipboardMachine(DOMXPath $xp): void {
    if(unmClipboardChannelXml($xp)===null)return;
    $machine=$xp->evaluate('string(/domain/os/type/@machine)');
    // QEMU's machine compatibility properties disable vdagent migration for
    // 10.0 and older machines, including when the installed binary is newer.
    if(!preg_match('/\Apc-(?:q35|i440fx)-([0-9]+\.[0-9]+)\z/D',$machine,$m)||version_compare($m[1],'10.1','<'))throw new RuntimeException('Live migration with clipboard sharing requires an active Q35/i440fx machine type 10.1 or newer. Apply the change and fully stop/start the guest, or use Cold/Warm Move.');
}
