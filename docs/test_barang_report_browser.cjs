// Generate fixtures first: C:\xampp\php\php.exe docs/test_barang_report.php --preview
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const assert = require('node:assert/strict');
const {spawn} = require('node:child_process');
const {pathToFileURL} = require('node:url');
const preview = path.join(os.tmpdir(), 'itrspi-barang-report-preview');
const profile = fs.mkdtempSync(path.join(os.tmpdir(), 'itrspi-report-chrome-'));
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
  await command('Page.addScriptToEvaluateOnNewDocument',{source:"window.fixturePrintCalls=0;window.print=()=>{window.fixturePrintCalls++;};"});
  for(const role of ['staff','admin']) {
    for(const width of [1440,768,390,320]) {
      await command('Emulation.setDeviceMetricsOverride',{width,height:950,deviceScaleFactor:1,mobile:width<600});
      await command('Page.navigate',{url:pathToFileURL(path.join(preview,role+'-modal.html')).href});await pause(250);
      check(await evaluate('document.documentElement.scrollWidth<=document.documentElement.clientWidth'),role+' '+width+': inventory fits viewport');
      await evaluate("document.querySelector('[data-target=\"#modalPrint\"]').click()");await pause(650);
      const modal=await evaluate(`(()=>{const m=document.getElementById('modalPrint'),f=document.getElementById('formPrint'),r=m.querySelector('.modal-dialog').getBoundingClientRect();return {shown:m.classList.contains('show'),left:r.left,right:r.right,width:document.documentElement.clientWidth,fields:Object.fromEntries(new FormData(f)),action:f.getAttribute('action'),target:f.target,years:[...f.elements.tahun.options].map(o=>o.value),conditions:[...f.elements.kondisi.options].map(o=>o.value),buttons:[...f.querySelectorAll('button[type=submit]')].map(b=>({text:b.textContent.trim(),action:b.getAttribute('formaction')}))};})()`);
      check(modal.shown && modal.left>=0 && modal.right<=modal.width,'Report modal visible inside viewport');
      check(modal.fields.jenis==='Printer & Scanner' && modal.fields.kondisi==='Rusak','Active inventory filters retained');
      check(modal.fields.tahun==='all' && modal.fields.lokasi_filter==='all','Default report includes all years and locations');
      check(modal.years.includes('2012') && modal.years.includes('2019'),'Legacy years available');
      check(modal.conditions.includes('Dalam Perbaikan') && modal.conditions.includes('Bekas') && modal.conditions.includes('all'),'All conditions available to both roles');
      check(modal.action==='unit/barang/print_barang.php' && modal.target==='_blank','Print endpoint and new-tab behavior correct');
      check(modal.buttons.some(b=>b.text==='Excel'&&b.action==='unit/barang/export_barang.php'),'Excel uses same form');
      const changed=await evaluate(`(()=>{const f=document.getElementById('formPrint');f.elements.tahun.value='2019';f.elements.lokasi_filter.value='unit_it';return {valid:f.checkValidity(),fields:Object.fromEntries(new FormData(f))};})()`);
      check(changed.valid && changed.fields.tahun==='2019' && changed.fields.lokasi_filter==='unit_it' && changed.fields.kondisi==='Rusak','Combined report filters submitted together');
      if(role==='staff'&&width===390){const shot=await command('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});fs.writeFileSync(path.join(preview,'report-modal-390.png'),Buffer.from(shot.data,'base64'));}
      await evaluate("document.querySelector('#modalPrint [data-dismiss=modal]').click()");await pause(650);
      check(!await evaluate("document.getElementById('modalPrint').classList.contains('show')"),'Modal closes normally');
      await command('Page.navigate',{url:pathToFileURL(path.join(preview,role+'-print.html')).href});await pause(250);
      const printed=await evaluate(`(()=>{const t=document.getElementById('reportBarang');return {rows:t.querySelectorAll('tbody tr[data-barang-id]').length,ids:[...t.querySelectorAll('tbody tr[data-barang-id]')].map(r=>r.dataset.barangId),scroll:document.documentElement.scrollWidth,client:document.documentElement.clientWidth,text:document.body.innerText,logo:document.querySelector('.kop-logo img').naturalWidth,prints:window.fixturePrintCalls};})()`);
      check(printed.rows===10 && new Set(printed.ids).size===10,'Print has one row for each item');
      check(printed.scroll<=printed.client,'Print screen has no page overflow on mobile');
      check(printed.logo>0 && printed.prints===1,'Logo loaded before print invoked');
      check(printed.text.includes('Total Data: 10 barang') && printed.text.includes('Belum ada lokasi'),'Report total and missing location visible');
      await command('Emulation.setEmulatedMedia',{media:'print'});
      const printStyle=await evaluate("({overflow:getComputedStyle(document.querySelector('.table-scroll')).overflowX,buttons:getComputedStyle(document.querySelector('.no-print')).display,header:getComputedStyle(document.querySelector('thead')).display})");
      check(printStyle.overflow==='visible' && printStyle.buttons==='none' && printStyle.header==='table-header-group','Print removes clipping and buttons, repeats headers');
      await command('Emulation.setEmulatedMedia',{media:''});
      if(role==='staff'&&width===1440){const shot=await command('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});fs.writeFileSync(path.join(preview,'report-print-1440.png'),Buffer.from(shot.data,'base64'));const pdf=await command('Page.printToPDF',{landscape:true,preferCSSPageSize:true,printBackground:true});fs.writeFileSync(path.join(preview,'report-example.pdf'),Buffer.from(pdf.data,'base64'));}
    }
  }
  console.log('BARANG_REPORT_CHROME_OK: '+checks+' checks at 1440/768/390/320 px; Staff/Admin filters, modal, current inventory and print layout.');
})().catch(error=>{console.error(error);process.exitCode=1;}).finally(async()=>{
  if(socket?.readyState===WebSocket.OPEN){try{await command('Browser.close');}catch{}socket.close();}
  chrome.kill();await pause(500);
  const root=path.resolve(os.tmpdir())+path.sep;
  if(path.resolve(profile).startsWith(root)&&path.basename(profile).startsWith('itrspi-report-chrome-')){
    try{fs.rmSync(profile,{recursive:true,force:true});}catch{}
  }
});
