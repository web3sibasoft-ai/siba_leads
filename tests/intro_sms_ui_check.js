'use strict';
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const source=fs.readFileSync('modules/siba_leads/assets/js/siba_leads.js','utf8');
const code=source.slice(source.indexOf('    window.siba_leads_apply_intro_sms_status ='),source.indexOf('    window.siba_leads_ai_call_guide ='));
let checks=0;
function fixture(){
    const attrs={'data-lead-id':'1','data-intro-mode':'manual'},data={},classes=new Set(),requests=[],alerts=[];
    const label={length:1,value:'Send',text(v){if(v===undefined)return this.value;this.value=v;return this;},data(k,v){if(v===undefined)return data[k];data[k]=v;return this;}};
    const btn={length:1,0:{},attr(k,v){if(v===undefined)return attrs[k];attrs[k]=v;return this;},data(k,v){if(v===undefined)return data[k];data[k]=v;return this;},find(){return label;},hasClass(k){return classes.has(k);},addClass(s){s.split(' ').forEach(c=>classes.add(c));return this;},removeClass(s){s.split(' ').forEach(c=>classes.delete(c));return this;}};
    const $=arg=>arg===btn?btn:typeof arg==='function'?undefined:arg==='#siba-leads-intro-sms-btn'?btn:{on(){}};
    $.ajax=options=>{const callbacks={};requests.push({options,callbacks});const chain={};for(const k of ['done','fail','always'])chain[k]=fn=>{callbacks[k]=fn;return chain;};return chain;};
    const window={sibaLeadsIntroSmsMode:'manual',sibaLeadsIntroSmsLabels:{sent:'Sent',queued:'Queued',failedState:'Retry',send:'Send',unknown:'Review'},confirm:()=>true};
    vm.runInNewContext(code,{$,window,document:{contains:()=>true},admin_url:'/admin/',alert_float:(type,message)=>alerts.push({type,message})});
    return {window,btn,attrs,label,classes,requests,alerts};
}
function check(ok,msg){assert.ok(ok,msg);checks++;}
let f=fixture();f.window.siba_leads_send_intro_sms(1,f.btn);
check(f.requests[0].options.type==='post','Sending requires POST');
f.requests[0].callbacks.done({success:true,queued:true,already_sent:false,status:'pending',message:'Queued'});f.requests[0].callbacks.always();
check(f.label.value==='Queued'&&f.attrs['data-intro-sent']==='0','Queued response is not labeled sent');
check(f.classes.has('disabled')&&!f.classes.has('btn-success'),'Queued item is blocked without a success badge');
f.window.siba_leads_send_intro_sms(1,f.btn);check(f.requests.length===1,'Queued button cannot submit a second message');
f.window.siba_leads_apply_intro_sms_status(f.btn,{status:'sent',already_sent:true});check(f.label.value==='Sent'&&f.attrs['data-intro-sent']==='1','Only provider-accepted status marks sent');
f.window.siba_leads_apply_intro_sms_status(f.btn,{status:'failed'});check(f.label.value==='Retry'&&!f.classes.has('disabled'),'Terminal failure exposes manual retry');
f.window.siba_leads_apply_intro_sms_status(f.btn,{status:'processing'});check(f.attrs['data-intro-sent']==='0'&&f.classes.has('disabled'),'Processing is not sent or retryable');
f.window.siba_leads_apply_intro_sms_status(f.btn,{status:'unknown'});check(f.label.value==='Review'&&f.classes.has('disabled'),'Missing queue reference requires review');
f=fixture();f.window.siba_leads_refresh_intro_sms_status();check(f.requests[0].options.type==='get','Status refresh is read-only');
f.requests[0].callbacks.done({status:'pending'});check(f.label.value==='Queued','Reopened lead modal restores queue status');
f.window.sibaLeadsIntroSmsMode='automated';f.window.siba_leads_apply_intro_sms_status(f.btn,{status:'failed'});check(f.classes.has('disabled'),'Automatic mode does not enable manual sending');
f=fixture();f.window.siba_leads_refresh_intro_sms_status();f.window.siba_leads_send_intro_sms(1,f.btn);
f.requests[0].callbacks.done({status:'new'});check(f.classes.has('is-loading'),'Stale status does not overwrite active send');
f.requests[1].callbacks.done({success:true,already_sent:true,status:'sent'});f.requests[1].callbacks.always();
f.requests[0].callbacks.done({status:'pending'});check(f.attrs['data-intro-sent']==='1','Stale queue status does not overwrite provider acceptance');
console.log(`PASS: ${checks} introduction SMS UI safety checks.`);
