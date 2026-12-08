// SPDX-License-Identifier: GPL-3.0-only
// Copyright (C) 2026 Richard Skinner
(function($){
  'use strict';
  var serial=0,request=null,selection=null,submitting=false,polling=false,logId='',logText='',logRequest=null,handback=null,cleanup=null;
  var terminal=['COMPLETE','ABORTED','CANCELLED','FAILED','PROBE_FINISHED'];
  function esc(v){return String(v==null?'':v).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});}
  function gib(n){return (Number(n||0)/1073741824).toFixed(2)+' GiB';}
  function transferText(p){if(!p)return '';var parts=[String(p.phase||'COPYING').replace(/_/g,' ')];['disk','memory'].forEach(function(k){var s=p[k];if(!s)return;if(k==='memory'&&!s.totalBytes&&!s.remainingBytes&&!s.processedBytes){parts.push('RAM: awaiting precopy');return;}parts.push((k==='disk'?'Disk':'RAM')+': '+(s.remainingBytes!=null?gib(s.remainingBytes)+' remaining':'awaiting remaining bytes')+(s.totalBytes!=null?' / '+gib(s.totalBytes):''));});if(p.ramIteration>0)parts.push('RAM pass '+p.ramIteration);if(p.observedAt&&Date.now()-Date.parse(p.observedAt)>15000)parts.push('last observed '+p.observedAt);return ' · '+parts.join(' · ');}
  function capacityHtml(p){if(!p.capacity)return '';return '<p>Destination storage: '+(p.disks||[]).map(function(d){return esc(d.target)+': '+esc(d.kind||'file')+' '+esc(d.sizeGiB)+' GiB';}).join(' · ')+'</p><ul>'+(p.capacity.groups||[]).map(function(g){return '<li>'+esc(g.group)+': '+esc(gib(g.requiredBytes))+' budget, '+esc(gib(g.availableBytes))+' available; '+esc(gib(g.headroomBytes))+' kept as free-space headroom.</li>';}).join('')+'</ul><p>Zvols reserve their full size; file images stay sparse. Successful moves queue verified source cleanup; failed/partial copies and blocked cleanup keep consuming space. This is capacity planning, not a network-byte estimate or ETA.</p>';}
  function post(action,data){return $.ajax({url:'/plugins/unmotion/api.php',method:'POST',data:$.extend({action:action},data||{}),dataType:'json',timeout:action==='livePreview'||action==='liveStart'?180000:60000});}
  function error(xhr){return (xhr.responseJSON&&xhr.responseJSON.error)||'Request failed. Refresh status before retrying a mutation.';}
  function optionsHtml(c){
    c=c||{};var o=c.options||{},media=c.media||[],html='<fieldset id="unm-live-options"><legend>Destination placement and transfer options</legend><p>CPU placement: <select id="unm-live-pinning" class="unm-live-option"><option value="unpin">No destination pinning (remove source thread pins)</option><option value="map">Use a destination CPU set</option></select></p><p class="unm-live-cpuset-row">Destination CPU set: <input id="unm-live-cpuset" class="unm-live-option" value="'+esc(o.cpuSet||'')+'" placeholder="0-3,8-11"> Applies one CPU set to the VM; individual source thread pins are replaced. Shares and ordinary quotas are preserved.</p><p>Live transfer deadline: <input id="unm-live-timeout" class="unm-live-option" type="number" min="5" max="1440" value="'+esc((o.timeoutSeconds||1800)/60)+'"> minutes (5–1440). ISO staging has a separate bounded window; this is not a permitted guest-pause duration.</p>';
    if(media.length){html+='<p>Attached ISO handling: <select id="unm-live-iso" class="unm-live-option"><option value="match">Use matching destination files (SHA-256 verified)</option><option value="copy">Copy to a new job-specific ISO library directory</option><option value="eject">Eject from the source before migrating</option></select></p><div class="unm-live-iso-paths">';media.forEach(function(m){html+='<p>'+esc(m.target)+' source: '+esc(m.path)+'<br>Destination: <input class="unm-live-option unm-live-iso-path" data-target="'+esc(m.target)+'" value="'+esc((o.isoPaths||{})[m.target]||m.path)+'" style="width:95%"></p>';});html+='</div><p class="unm-live-eject-note">Ejection changes the running and next-boot source configuration. Media stays ejected if a later step fails. Source ISO files are not deleted.</p>';}else html+='<p>No ISO attached; no media action is required.</p>';
    return html+'<p id="unm-live-option-error" role="alert"></p></fieldset>';
  }
  function selectOptions(c){var o=(c||{}).options||{};$('#unm-live-pinning').val(o.pinning||'unpin');$('#unm-live-iso').val(o.isoAction||'match');toggleOptions();}
  function toggleOptions(){$('.unm-live-cpuset-row').toggle($('#unm-live-pinning').val()==='map');$('.unm-live-iso-paths').toggle($('#unm-live-iso').val()==='match');$('.unm-live-eject-note').toggle($('#unm-live-iso').val()==='eject');}
  function readOptions(){
    var minutes=Number($('#unm-live-timeout').val()),mode=$('#unm-live-pinning').val()||'unpin',cpus=mode==='map'?String($('#unm-live-cpuset').val()||'').trim():'',iso=$('#unm-live-iso').val()||'match',paths={};
    if(!Number.isInteger(minutes)||minutes<5||minutes>1440)throw new Error('Choose a deadline from 5 to 1440 whole minutes.');if(mode==='map'&&(!cpus||!/^[0-9,^\-]+$/.test(cpus)))throw new Error('Enter a destination CPU set, for example 0-3,8-11.');
    if(iso==='match')$('.unm-live-iso-path').each(function(){paths[$(this).attr('data-target')]=String($(this).val()||'').trim();});return {pinning:mode,cpuSet:cpus,isoAction:iso,isoPaths:paths,timeoutSeconds:minutes*60};
  }
  function show(message){$('#unm-live-content').text(message);$('#unm-live-modal').addClass('open').attr('aria-hidden','false');}
  function close(){if(submitting)return;serial++;if(request&&request.readyState!==4)request.abort();if(logRequest&&logRequest.readyState!==4)logRequest.abort();request=null;selection=null;handback=null;cleanup=null;logId='';$('#unm-live-modal').removeClass('open').attr('aria-hidden','true');$('#unm-live-start').prop('disabled',true).val('Start live migration').hide();}
  function reviewCleanup(id){
    if(submitting)return;close();var mine=++serial;$('#unm-live-title').text('Review retained live copy');$('#unm-live-start').show().val('Delete reviewed data').prop('disabled',true);show('Checking exact local storage identities, VM/process references and current ownership on the paired host. No data has been deleted.');
    request=post('liveCleanupPreview',{id:id}).done(function(r){if(mine!==serial)return;if(!r.success){show(r.error||'Cleanup review failed.');return;}
      var retained=(r.retained||[]).map(function(o){return '<li>'+esc(o.kind)+': '+esc(o.path||'unrecorded state directory')+' — '+esc(o.reason)+'</li>';}).join('');
      var list=(r.objects||[]).map(function(o){return '<li>'+esc(o.kind)+': '+esc(o.path)+'</li>';}).join('');
      if(r.complete){$('#unm-live-content').html('<p>'+esc(r.cleanup.message)+'</p><p>Cleanup receipt for '+esc(r.vmName)+'. Job history and native start fences remain.</p><ul>'+list+'</ul>'+(retained?'<p>Not deleted:</p><ul>'+retained+'</ul>':''));$('#unm-live-start').hide();return;}
      $('#unm-live-content').html('<p>'+esc(r.vmName)+': this host has no defined/running copy and retains its non-owner start fence. The paired host proved current ownership.</p><p>Delete only these reviewed inactive artifacts:</p><ul>'+list+'</ul><p>Recorded allocation: '+esc(gib(r.allocatedBytes))+'. Actual freed space can differ because of snapshots, deduplication or deferred allocation. Current-owner disks, job history, and native start fences are not removed. There is no automatic cleanup.</p>'+(retained?'<p>Protected artifacts will remain:</p><ul>'+retained+'</ul>':'')+(r.cleanup?'<p>'+esc(r.cleanup.message)+' Completed entries: '+esc(r.cleanup.completedObjects)+' / '+esc(r.cleanup.totalObjects)+'.</p>':''));
      if(!(r.items||[]).length){$('#unm-live-content').append('<p>No proven data is eligible for deletion. Unrecorded artifacts are retained for manual review.</p>');return;}
      cleanup={id:id,review:r.review,confirmation:'delete-inactive-copy'};$('#unm-live-start').prop('disabled',false);
    }).fail(function(xhr,status){if(mine===serial&&status!=='abort')show(error(xhr));});
  }
  function submitCleanup(button){
    if(!cleanup||submitting||$(button).prop('disabled'))return false;
    var planned=cleanup,mine=serial;submitting=true;$(button).prop('disabled',true);$('.unm-live-close').prop('disabled',true);show('Rechecking the reviewed inactive copy before queuing exact-object cleanup…');post('liveCleanupStart',planned).done(function(r){if(mine===serial)show(r.success?'Cleanup queued. You can close this dialog and follow its separate status in the live-job row. Native start fences and job history are retained.':r.error);refresh();}).fail(function(xhr){if(mine===serial)show(error(xhr)+' Check the cleanup status and review it again before retrying.');}).always(function(){submitting=false;cleanup=null;$('.unm-live-close').prop('disabled',false);$('#unm-live-start').hide();});return true;
  }
  function reviewHandback(id){
    if(submitting)return;close();var mine=++serial;$('#unm-live-title').text('Return to ordinary workflows');$('#unm-live-start').show().val('Confirm hand-back').prop('disabled',true);show('Proving the local owner is powered off and the peer retains its non-owner start fence…');
    request=post('liveHandbackPreview',{id:id}).done(function(r){if(mine!==serial)return;if(!r.success){show(r.error);return;}handback={id:id,review:r.review};show('Return '+r.vmName+' to Cold/Warm Move, clone, CPU editing and replication-only configuration. Recovery arming remains unavailable. This host remains the owner. The peer’s old copy stays fenced. Hand-back does not start VMs or delete files/disks. Ordinary transfers of this VM require Beta5 or later on both hosts.');$('#unm-live-start').prop('disabled',false);}).fail(function(xhr,status){if(mine===serial&&status!=='abort')show(error(xhr));});
  }
  function preview(button){
    if(submitting)return;var retainedOptions={};if($(button).hasClass('unm-live-recheck')&&$('#unm-live-options').length){try{retainedOptions=readOptions();}catch(e){$('#unm-live-option-error').text(e.message);return;}}
    close();var peer=$('#unm-peer-select').val();if(!peer){$('#unm-live-notice').text('Select a paired destination first.');return;}
    var mine=++serial,vmName=$(button).attr('data-vm-name');selection={vm_id:$(button).attr('data-vm-id'),peer_id:peer,live_options:JSON.stringify(retainedOptions)};$('#unm-live-title').text('Live migrate '+vmName);$('#unm-live-start').show().val('Start live migration').prop('disabled',true);
    show('Checking the running CPU mode, exact machine, guest devices, storage and destination… No VM changes have been made.');
    request=post('livePreview',selection).done(function(r){if(mine!==serial)return;if(!r.success){show(r.error||'Preflight failed.');return;}
      var recheck='<p><input type="button" class="unm-live-recheck" data-vm-id="'+esc(selection.vm_id)+'" data-vm-name="'+esc(vmName)+'" value="Recheck with these options"></p>';
      if(r.ready===false){$('#unm-live-content').html('<p>Not ready for live migration. No VM changes have been made.</p><ul>'+(r.blockers||[]).map(function(b){return '<li>'+esc(b.message)+'</li>';}).join('')+'</ul>'+optionsHtml(r.configuration)+recheck+'<p>'+esc(r.alternative)+'</p><p>Observed: '+esc(r.observedAt)+'</p>');selectOptions(r.configuration);return;}var p=r.preview;
      $('#unm-live-content').html('<p>'+esc(p.vcpus)+' vCPUs · '+esc(p.memoryMiB)+' MiB RAM · '+esc(p.diskCount||1)+' disk(s), '+esc(p.diskGiB)+' GiB '+esc(p.format)+' · '+esc(p.machine)+' · TPM: '+esc(p.tpm||'none')+'</p><p>Writable disks, RAM and supported software TPM state transfer while the guest runs. Libvirt completes the handover; unMotion confirms ownership and restores ordinary VM controls without a reboot. The guest UUID, MAC addresses, CPU profile and resources are retained.</p><p>The encrypted link and guest RAM dirty rate are measured before copying. At least 4× bandwidth headroom is recommended; guest disk writes and other traffic also matter.</p><ul>'+p.warnings.map(function(w){return '<li>'+esc(w)+'</li>';}).join('')+'</ul><p>The original autostart selection is restored on the destination. Unresolved/retired source starts remain fenced across reboot. Successful moves automatically remove verified obsolete source disks and state; failed or unresolved copies remain retained. One live migration may run per host.</p>');$('#unm-live-start').prop('disabled',false);
      if(p&&p.capacity)$('#unm-live-content').append(capacityHtml(p));
      $('#unm-live-content').append(optionsHtml(r.configuration)+recheck);selectOptions(r.configuration);selection.live_options=JSON.stringify(p.options);if((r.configuration.media||[]).length&&p.options.isoAction==='eject')$('#unm-live-start').val('Start and eject source ISOs');
    }).fail(function(xhr,status){if(mine===serial&&status!=='abort')show(error(xhr));});
  }
  function readLog(id){if(submitting)return;close();var mine=++serial;logId=id;logText='';$('#unm-live-title').text('Live migration log');$('#unm-live-start').hide();show('Reading log…');
    request=post('liveLog',{id:id}).done(function(r){if(mine!==serial)return;logText=r.log||'';$('#unm-live-content').empty().append($('<pre class="unm-pre">').text(logText));}).fail(function(xhr,status){if(mine===serial&&status!=='abort')show(error(xhr));});
  }
  function refreshLog(){
    if(!logId||logRequest||document.hidden)return;var mine=serial,id=logId;
    logRequest=post('liveLog',{id:id}).done(function(r){if(mine!==serial||id!==logId||!r.success||r.log===logText)return;var pre=$('#unm-live-content pre')[0];if(!pre)return;
      var selection=window.getSelection();if(selection&&selection.toString()&&pre.contains(selection.anchorNode))return;
      var follow=pre.scrollHeight-pre.scrollTop-pre.clientHeight<24,top=pre.scrollTop,next=r.log||'';
      if(next.indexOf(logText)===0)pre.appendChild(document.createTextNode(next.slice(logText.length)));else pre.textContent=next;logText=next;pre.scrollTop=follow?pre.scrollHeight:top;
    }).always(function(){logRequest=null;});
  }
  function refresh(){
    if(polling||document.hidden||!$('#unm-live-body').length)return;polling=true;
    post('liveJobs').done(function(r){if(!r.success)return;var body=$('#unm-live-body'),seen={};
      (r.jobs||[]).forEach(function(j){seen[j.id]=true;var row=body.find('tr[data-live-id="'+j.id+'"]');if(!row.length){body.find('tr:not([data-live-id])').remove();row=$('<tr>').attr('data-live-id',j.id).append('<td></td><td></td><td></td><td></td><td></td>');body.append(row);}
        var stopped=j.role==='source'&&j.workerActive===false&&terminal.indexOf(j.state)<0&&j.state!=='QUEUED';
        var cells=row.children('td'),text=[j.vmName,j.role,stopped?'ATTENTION':j.state,(stopped?'Worker stopped; use Reconcile. ':'')+(j.message||'')+(j.state==='COPYING'?transferText(j.transfer):'')+(j.receivedMiB>0?' · '+j.receivedMiB+' MiB received over transport':'')+(j.cleanup?' · Cleanup '+j.cleanup.state+': '+(j.cleanup.message||''):'')];text.forEach(function(v,i){if(cells.eq(i).text()!==String(v||''))cells.eq(i).text(v||'');});
        var actions='<input type="button" class="unm-live-log" data-id="'+esc(j.id)+'" value="Log">';
        if(j.canFinalize)actions+=' <input type="button" class="unm-live-finish" data-id="'+esc(j.id)+'" value="Retry completion">';
        if(j.canCleanup)actions+=' <input type="button" class="unm-live-cleanup" data-id="'+esc(j.id)+'" value="'+(j.cleanup?(j.cleanup.state==='COMPLETE'?'Cleanup receipt':'Review/retry cleanup'):'Clean up retained copy')+'" '+(j.cleanup&&j.cleanup.busy?'disabled title="Wait for the cleanup worker"':'')+'>';
        if(j.role==='source'&&terminal.indexOf(j.state)<0){actions+=' <input type="button" class="unm-live-reconcile" data-id="'+esc(j.id)+'" value="Reconcile" '+(j.workerActive?'disabled title="Wait for the active worker or request cancellation"':'')+'>';if(!stopped&&['QUEUED','PREFLIGHT','SOURCE_MOVING','COPYING'].indexOf(j.state)>=0)actions+=' <input type="button" class="unm-live-cancel" data-id="'+esc(j.id)+'" value="Request cancellation">';}
        if(cells.eq(4).data('actions')!==actions)cells.eq(4).html(actions).data('actions',actions);
      });
      body.find('tr[data-live-id]').each(function(){if(!seen[$(this).attr('data-live-id')])$(this).remove();});if(!(r.jobs||[]).length)body.html('<tr><td colspan="5">No live migration jobs.</td></tr>');
    }).fail(function(){ $('#unm-live-notice').text('Live job refresh failed; last observations are retained.'); }).always(function(){polling=false;});
  }
  $(function(){
    $(document).on('input change','.unm-live-option',function(){toggleOptions();$('#unm-live-start').prop('disabled',true);$('#unm-live-option-error').text('Options changed. Recheck with these options before starting.');});
    if(!$('#unm-live-body').length)return;
    $(document).on('click','.unm-live-migrate,.unm-live-recheck',function(){preview(this);}).on('click','.unm-live-log',function(){readLog($(this).attr('data-id'));});
    $(document).on('click','.unm-live-handback',function(){reviewHandback($(this).attr('data-id'));});
    $(document).on('click','.unm-live-cleanup',function(){reviewCleanup($(this).attr('data-id'));});
    $(document).on('click','.unm-live-finish',function(){var button=$(this);button.prop('disabled',true);post('liveFinish',{id:button.attr('data-id')}).done(function(r){$('#unm-live-notice').text(r.success?'Completion queued; the VM will not be restarted.':r.error);refresh();}).fail(function(xhr){$('#unm-live-notice').text(error(xhr));}).always(function(){button.prop('disabled',false);});});
    $('.unm-live-close').on('click',close);
    $('#unm-live-start').on('click',function(){
      if(submitCleanup(this))return;
      if(handback&&!submitting&&!$(this).prop('disabled')){var reviewed=handback,mine=serial;submitting=true;$(this).prop('disabled',true);$('.unm-live-close').prop('disabled',true);show('Rechecking both hosts and retaining the non-owner fence before returning ordinary controls…');post('liveHandback',reviewed).done(function(r){if(mine===serial)show(r.success?'Hand-back complete. Ordinary workflows are available on the owner; the non-owner remains fenced.':r.error);refresh();}).fail(function(xhr){if(mine===serial)show(error(xhr)+' Retry the reviewed hand-back; do not delete authority files.');}).always(function(){submitting=false;handback=null;$('.unm-live-close').prop('disabled',false);$('#unm-live-start').hide();});return;}
      if(!selection||submitting||$(this).prop('disabled'))return;var data=$.extend({},selection),mine=serial;submitting=true;$(this).prop('disabled',true);$('.unm-live-close').prop('disabled',true);show('Starting the job. Fresh checks run again before any transfer.');
      post('liveStart',data).done(function(r){if(mine!==serial)return;show(r.success?'Job '+r.job.id+' started. You can close this dialog and follow Live migration below.':r.error);selection=null;$('#unm-live-start').hide();refresh();}).fail(function(xhr){if(mine===serial)show(error(xhr)+' Check Live migration before trying again.');selection=null;}).always(function(){submitting=false;$('.unm-live-close').prop('disabled',false);});
    });
    $(document).on('click','.unm-live-cancel,.unm-live-reconcile',function(){var button=$(this),id=button.attr('data-id'),action=button.hasClass('unm-live-cancel')?'liveCancel':'liveReconcile';button.prop('disabled',true);post(action,{id:id}).done(function(r){$('#unm-live-notice').text(r.success?'Request completed; refreshing live status.':r.error);refresh();}).fail(function(xhr){$('#unm-live-notice').text(error(xhr));}).always(function(){button.prop('disabled',false);});});
    refresh();setInterval(function(){refresh();refreshLog();},3000);
  });
})(jQuery);
