// Generate fixtures first: C:\xampp\php\php.exe docs/test_edit_perbaikan.php --preview
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const assert = require('node:assert/strict');
const {spawn} = require('node:child_process');
const {pathToFileURL} = require('node:url');
const preview = path.join(os.tmpdir(), 'itrspi-hasil-preview');
const profile = fs.mkdtempSync(path.join(os.tmpdir(), 'itrspi-edit-chrome-'));
const pause = ms => new Promise(resolve => setTimeout(resolve, ms));
const chrome = spawn('C:/Program Files/Google/Chrome/Application/chrome.exe', [
  '--headless=new', '--disable-gpu', '--remote-debugging-port=0', '--no-first-run',
  '--no-default-browser-check', '--disable-background-networking', '--disable-extensions',
  '--allow-file-access-from-files', '--user-data-dir='+profile, 'about:blank'
], {windowsHide:true, stdio:'ignore'});
let socket, seq=0, checks=0;
const pending = new Map();
function command(method, params={}) {
  return new Promise((resolve,reject)=>{
    const id=++seq;pending.set(id,{resolve,reject});socket.send(JSON.stringify({id,method,params}));
  });
}
async function evaluate(expression) {
  const response=await command('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});
  if(response.exceptionDetails)throw new Error(JSON.stringify(response.exceptionDetails));
  return response.result.value;
}
function check(value,label) { assert.ok(value,label);checks++; }
(async()=>{
  chrome.on('error',error=>{throw error;});
  let port;
  for(let i=0;i<100;i++) {
    if(fs.existsSync(path.join(profile,'DevToolsActivePort'))) {
      port=fs.readFileSync(path.join(profile,'DevToolsActivePort'),'utf8').split('\n')[0];break;
    }
    await pause(100);
  }
  assert.ok(port,'Chrome debugging port ready');
  const targets=await(await fetch('http://127.0.0.1:'+port+'/json')).json();
  socket=new WebSocket(targets.find(target=>target.type==='page').webSocketDebuggerUrl);
  await new Promise((resolve,reject)=>{socket.addEventListener('open',resolve,{once:true});socket.addEventListener('error',reject,{once:true});});
  socket.addEventListener('message',event=>{
    const data=JSON.parse(event.data);if(!data.id)return;
    const request=pending.get(data.id);if(!request)return;pending.delete(data.id);
    if(data.error)request.reject(new Error(JSON.stringify(data.error)));else request.resolve(data.result);
  });
  await command('Page.enable');await command('Runtime.enable');
  for(const fixture of ['selesai','proses','service_keluar','tidak_dapat_diperbaiki','old-schema','history']) {
    for(const width of [1440,768,390,320]) {
      await command('Emulation.setDeviceMetricsOverride',{width,height:950,deviceScaleFactor:1,mobile:width<600});
      await command('Page.navigate',{url:pathToFileURL(path.join(preview,'edit-'+fixture+'.html')).href});await pause(180);
      const initial=await evaluate(`(()=>{const form=document.getElementById('form-edit-perbaikan');return {
        scroll:document.documentElement.scrollWidth,client:document.documentElement.clientWidth,
        status:form.elements.status.value,options:[...form.elements.status.options].map(o=>({value:o.value,disabled:o.disabled})),
        valid:form.checkValidity(),fields:Object.fromEntries(new FormData(form)),text:form.innerText};})()`);
      check(initial.scroll<=initial.client,fixture+' '+width+': no horizontal overflow');
      check(initial.status===(['old-schema','history'].includes(fixture)?'selesai':fixture),'Current status selected');
      check(initial.valid,'Existing record valid before correction');
      check(initial.options.length===5 && initial.options[2].disabled===(fixture==='old-schema'),fixture+' '+width+': all status choices and migration readiness');
      check(initial.fields.id==='100' && initial.fields.csrf_token==='edit-token' && initial.fields.original_version.length===64,'IDs and form protections associated with form');
      if(fixture==='history')check(initial.text.includes('laporan perbaikan terbaru'),'Historical correction explains current item condition');
      const reopened=await evaluate(`(()=>{const f=document.getElementById('form-edit-perbaikan');f.elements.status.value='proses';f.elements.status.dispatchEvent(new Event('change'));f.elements.tindakan_perbaikan.value='Service sendiri';f.elements.tindakan_perbaikan.dispatchEvent(new Event('change'));return {fields:Object.fromEntries(new FormData(f)),valid:f.checkValidity(),disabled:f.elements.tanggal_selesai.disabled,help:document.getElementById('status-perbaikan-help').textContent};})()`);
      check(reopened.valid && reopened.disabled && !('tanggal_selesai' in reopened.fields),'Reopen clears completion from submitted fields');
      check(reopened.help.includes('Dalam Perbaikan'),'Reopen shows item condition');
      check(!('tanggal_service_keluar' in reopened.fields),'Internal correction removes forwarding from submission');
      if(fixture!=='old-schema') {
        const forwarded=await evaluate(`(()=>{const f=document.getElementById('form-edit-perbaikan');f.elements.status.value='service_keluar';f.elements.status.dispatchEvent(new Event('change'));f.elements.tanggal_service_keluar.value='';return {action:f.elements.tindakan_perbaikan.value,required:f.elements.tanggal_service_keluar.required,valid:f.checkValidity(),fields:Object.fromEntries(new FormData(f))};})()`);
        check(forwarded.action==='Service luar' && forwarded.required && !forwarded.valid,'Forwarding forces external action and requires actual forwarding date');
        check(!('tanggal_selesai' in forwarded.fields),'Forwarding cannot submit completion date');
        const badRange=await evaluate(`(()=>{const f=document.getElementById('form-edit-perbaikan');f.elements.tanggal_service_keluar.value='2026-11-29T09:00';f.elements.tanggal_service_keluar.dispatchEvent(new Event('input'));return f.checkValidity();})()`);
        check(!badRange,'Forward date before report rejected');
      }
      const final=await evaluate(`(()=>{const f=document.getElementById('form-edit-perbaikan');f.elements.status.value='tidak_dapat_diperbaiki';f.elements.tindakan_perbaikan.value='Service sendiri';f.elements.status.dispatchEvent(new Event('change'));f.elements.tanggal_selesai.value='';return {required:f.elements.tanggal_selesai.required,valid:f.checkValidity(),help:document.getElementById('status-perbaikan-help').textContent};})()`);
      check(final.required && !final.valid && final.help.includes('Rusak'),'Irreparable correction requires result date and shows Rusak');
      const beforeReport=await evaluate(`(()=>{const f=document.getElementById('form-edit-perbaikan');f.elements.tanggal_selesai.value='2026-11-29T10:00';f.elements.tanggal_selesai.dispatchEvent(new Event('input'));return f.checkValidity();})()`);
      check(!beforeReport,'Result before report rejected');
      const cancelled=await evaluate(`(()=>{const f=document.getElementById('form-edit-perbaikan');f.elements.status.value='diajukan';f.elements.status.dispatchEvent(new Event('change'));window.fixtureConfirms=[];window.confirm=msg=>{window.fixtureConfirms.push(msg);return false;};const accepted=f.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}));return {accepted,confirms:window.fixtureConfirms};})()`);
      check(!cancelled.accepted && cancelled.confirms.length===1 && cancelled.confirms[0].includes('Diajukan'),'Status correction requests confirmation and cancellation keeps form open');
      if(fixture==='selesai' && [1440,390].includes(width)) {
        await evaluate(`(()=>{const f=document.getElementById('form-edit-perbaikan');f.elements.status.value='proses';f.elements.status.dispatchEvent(new Event('change'));window.scrollTo(0,0);})()`);
        const shot=await command('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});
        fs.writeFileSync(path.join(preview,'edit-'+width+'.png'),Buffer.from(shot.data,'base64'));
      }
    }
  }
  console.log('EDIT_CHROME_OK: '+checks+' checks at 1440/768/390/320 px; status corrections, required dates, confirmation and mobile layout.');
})().catch(error=>{console.error(error);process.exitCode=1;}).finally(async()=>{
  if(socket?.readyState===WebSocket.OPEN){try{await command('Browser.close');}catch{}socket.close();}
  chrome.kill();await pause(500);
  const root=path.resolve(os.tmpdir())+path.sep;
  if(path.resolve(profile).startsWith(root)&&path.basename(profile).startsWith('itrspi-edit-chrome-')){
    try{fs.rmSync(profile,{recursive:true,force:true});}catch{}
  }
});
