// node render.mjs [<width>x]<height> <out.mp4|still:dir> [t,t,...]   Frames from headless Chrome -> ffmpeg
import {spawn,execFileSync} from 'node:child_process';import {mkdtempSync,mkdirSync,writeFileSync,rmSync} from 'node:fs';import {tmpdir} from 'node:os';import path from 'node:path';import {fileURLToPath,pathToFileURL} from 'node:url';
const here=path.dirname(fileURLToPath(import.meta.url)),[size,out,times]=process.argv.slice(2),[h,wide=1080]=size.split('x').reverse(),PAGE=process.env.PAGE||path.join(here,'../interactive.html'),FPS=30,port=9300+(+h%500);
const chrome=spawn('C:/Program Files/Google/Chrome/Application/chrome.exe',['--headless=new','--remote-debugging-port='+port,'--user-data-dir='+mkdtempSync(path.join(tmpdir(),'ad-')),'--hide-scrollbars','--no-first-run','about:blank'],{stdio:'ignore'});
const api=`http://127.0.0.1:${port}/json`;for(let i=0;i<60;i++){await new Promise(r=>setTimeout(r,250));try{await fetch(api);break}catch{}}
const open=async()=>{const pg=await (await fetch(api+'/new?about:blank',{method:'PUT'})).json(),ws=new WebSocket(pg.webSocketDebuggerUrl);await new Promise(r=>ws.onopen=r);let id=0;const w={};ws.onmessage=m=>{const d=JSON.parse(m.data);w[d.id]?.(d.result??d.error)};
 const cmd=(method,params={})=>new Promise(r=>{w[++id]=r;ws.send(JSON.stringify({id,method,params}))}),js=async e=>(await cmd('Runtime.evaluate',{expression:e,awaitPromise:true,returnByValue:true})).result?.value;
 await cmd('Emulation.setDeviceMetricsOverride',{width:+wide,height:+h,deviceScaleFactor:1,mobile:false});
 await cmd('Page.navigate',{url:pathToFileURL(PAGE)+`?render&w=${wide}&h=${h}`});
 for(let i=0;i<100&&!await js('!!window.seek');i++)await new Promise(r=>setTimeout(r,100));
 await js('seek(1);document.fonts.load("800 50px \\"Anek Bangla\\"","কA").then(()=>document.fonts.ready).then(()=>1)');
 return{cmd,js,shot:async t=>{await js(`seek(${t})`);for(;;){const r=await Promise.race([cmd('Page.captureScreenshot',{format:'jpeg',quality:96}),new Promise(r=>setTimeout(r,8000))]);if(r?.data)return Buffer.from(r.data,'base64')} /* a screenshot now and then never answers: ask again */}}};
const first=await open(),{cmd,js,shot}=first;
if(out.startsWith('still:')){const d=out.slice(6);mkdirSync(d,{recursive:true});for(const t of times.split(','))writeFileSync(path.join(d,`${h}-${t}.jpg`),await shot(+t))}
else{const py=(...a)=>execFileSync('python',a).toString().trim(),ff=py('-c','import imageio_ffmpeg as i;print(i.get_ffmpeg_exe())'),wav=path.join(tmpdir(),`ad-${h}.wav`),ev=path.join(tmpdir(),`ad-${h}.json`);
 writeFileSync(ev,await js('JSON.stringify(EV)'));py(path.join(here,'sound.py'),ev,wav);
 const dir=mkdtempSync(path.join(tmpdir(),'frames-')),tabs=[first,...await Promise.all(Array.from({length:(+process.env.TABS||2)-1},open))];let next=0; // tabs share the frames
 await Promise.all(tabs.map(async p=>{for(let i;(i=next++)<30*FPS;)writeFileSync(path.join(dir,String(i).padStart(4,'0')+'.jpg'),await p.shot(i/FPS))}));
 const f=spawn(ff,['-y','-loglevel','error','-framerate',''+FPS,'-i',path.join(dir,'%04d.jpg'),'-i',wav,'-vf','scale=out_color_matrix=bt709:out_range=tv,format=yuv420p','-colorspace','bt709','-color_primaries','bt709','-color_trc','bt709','-c:v','libx264','-preset','medium','-crf','17','-c:a','aac','-b:a','192k','-movflags','+faststart','-t','30',out],{stdio:'inherit'});
 const c=await new Promise(r=>f.on('close',r));rmSync(dir,{recursive:true});console.log('ffmpeg exit',c)}
await cmd('Browser.close');process.exit(0);
