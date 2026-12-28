"""Soundtrack: Bangla voiceover (voice/*.wav) over original synth music and effects.
sound.py events.json out.wav   Music ducks under the voice; output is about -14 LUFS, peaks under -1 dB."""
import os,sys,json,wave,subprocess,re,pathlib,numpy as np,imageio_ffmpeg
SR=48000;N=SR*30;FF=imageio_ffmpeg.get_ffmpeg_exe();here=pathlib.Path(__file__).parent
mix=np.zeros(N);fx=np.zeros(N);vo=np.zeros(N);rng=np.random.default_rng(3)
VOICE=here/os.environ.get('VOICE','voice-ms')
STARTS=json.loads((VOICE/'starts.json').read_text())
def add(buf,t,s):
    i=int(t*SR);s=s[:max(0,N-i)];buf[i:i+len(s)]+=s
def tone(f,d,v,f2=None,h=(1,.25,.1),a=.005):
    n=int(d*SR);x=np.arange(n)/SR;fr=np.geomspace(f,f2 or f,n);ph=2*np.pi*np.cumsum(fr)/SR
    return v*sum(k*np.sin((i+1)*ph) for i,k in enumerate(h))*np.exp(-4.5*x/d)*np.minimum(1,x/a)*np.minimum(1,(d-x)/.01)
m=lambda n:440*2**((n-69)/12)
minor=[(45,[57,60,64]),(41,[57,60,65])];major=[(48,[60,64,67]),(43,[59,62,67]),(45,[60,64,69]),(41,[60,65,69])]
beat=.5
for b in range(57):
    t=b*beat;bright=t>=11;pr=major if bright else minor;root,ch=pr[int(t//2)%len(pr)]
    if b%2==0: add(mix,t,tone(m(root),.9,.22,h=(1,.3)))
    for k in range(2): add(mix,t+k*beat/2,tone(m(ch[(b*2+k)%3]+12),.35,.075 if bright else .05))
    if bright:
        add(mix,t,tone(130,.2,.4,45,h=(1,)))
        n=int(.05*SR);add(mix,t+.25,np.diff(rng.standard_normal(n+1))*.035*np.exp(-np.arange(n)/n*6))
for n in (48,60,64,67,72): add(mix,28.5,tone(m(n),1.5,.12))
for t,k,i in json.load(open(sys.argv[1])):
    if k=='pop': add(fx,t,tone(420+i*45,.12,.3,700+i*45,h=(1,)))
    if k=='good': add(fx,t,tone(m(76+i),.35,.2))
    if k=='bad': add(fx,t,tone(170,.22,.42,65))
    if k=='win':
        for j,n in enumerate((72,76,79,84)): add(fx,t+j*.09,tone(m(n),.6,.17))
    if k=='whoosh':
        n=int(.6*SR);s=np.convolve(rng.standard_normal(n),np.ones(24)/24,'same');add(fx,t,s*.55*np.sin(np.linspace(0,np.pi,n))**2)
# voice: high-pass, a little presence, even level per line
on=np.zeros(N)
for k,t in enumerate(STARTS):
    raw=subprocess.run([FF,'-loglevel','error','-i',str(VOICE/f'{k}.wav'),'-af','highpass=f=90,equalizer=f=3200:t=q:w=1:g=3,acompressor=threshold=-20dB:ratio=3:attack=5:release=80','-ar',str(SR),'-ac','1','-f','f32le','-'],capture_output=True,check=True).stdout
    s=np.frombuffer(raw,'<f4').astype(float);loud=s[np.abs(s)>.02];s=s*.17/np.sqrt((loud**2).mean());add(vo,t,s)
    on[max(0,int((t-.12)*SR)):int(t*SR)+len(s)+int(.1*SR)]=1
w=int(.18*SR);cs=np.cumsum(np.concatenate([np.zeros(w//2),on,np.zeros(w-w//2)]));on=(cs[w:]-cs[:-w])/w   # smooth fades
bed=mix*.75*(1-.68*on)+fx*.75*(1-.6*on)
if True: # voice-to-bed level while someone speaks
    q=np.abs(vo)>.02;print('voice over bed: %.1f dB'%(20*np.log10(np.sqrt((vo[q]**2).mean())/np.sqrt((bed[on>.9]**2).mean()))))
o=bed+vo;o[-7200:]*=np.linspace(1,0,7200)
def write(path,x):
    w=wave.open(path,'wb');w.setnchannels(2);w.setsampwidth(2);w.setframerate(SR);w.writeframes((np.repeat(np.clip(x,-1,1),2)*32767).astype('<i2').tobytes());w.close()
def level(p):
    e=subprocess.run([FF,'-hide_banner','-i',p,'-af','ebur128=peak=true','-f','null','-'],capture_output=True,text=True,encoding='utf-8',errors='replace').stderr.split('Summary:')[1]
    return float(re.search(r'I:\s+(-?[\d.]+)',e)[1]),float(re.search(r'Peak:\s+(-?[\d.]+)',e)[1])
out=sys.argv[2];tmp=out+'.tmp.wav';o*=.7/np.abs(o).max();write(tmp,o);gain=-14-level(tmp)[0]
for _ in range(3): # gain, then a real limiter; repeat because limiting lowers the level a little
    subprocess.run([FF,'-y','-loglevel','error','-i',tmp,'-af',f'volume={gain}dB:precision=double,alimiter=limit=0.82:attack=4:release=60:level=false',out],check=True)
    lu,pk=level(out);gain+=-14-lu
pathlib.Path(tmp).unlink();print('loudness %.1f LUFS, peak %.1f dBTP'%(lu,pk))
