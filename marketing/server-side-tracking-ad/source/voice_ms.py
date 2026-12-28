"""Bangla (Bangladesh) voiceover with Microsoft's neural voice (pip install edge-tts imageio-ffmpeg soundfile).
Sends only the lines below to Microsoft.  voice_ms.py [voice name]  ->  voice-ms/"""
import asyncio,json,sys,pathlib,subprocess,edge_tts,imageio_ffmpeg,numpy as np,soundfile as sf
V=sys.argv[1] if len(sys.argv)>1 else 'bn-BD-NabanitaNeural';FF=imageio_ffmpeg.get_ffmpeg_exe()
out=pathlib.Path(__file__).parent/'voice-ms';out.mkdir(exist_ok=True)
# start (s), latest end (s), spoken text
LINES=[(.1,1.9,'আজ দশটা অর্ডার পেলেন!'),(2.0,4.15,'কিন্তু ফেসবুক দেখলো মাত্র ছয়টা।'),
(4.3,8.1,'অ্যাড ব্লকার আর আইফোনের কারণে, অনেক অর্ডারের খবর ফেসবুক পায়ই না।'),(8.25,10.85,'তাই অ্যাড ঠিক ক্রেতা খুঁজে পায় না।'),
(11.15,15.0,'ক্যারট হোস্টে, সার্ভার নিজেই অর্ডারের খবর সরাসরি ফেসবুকে পাঠায়।'),(15.2,17.8,'এটাই সার্ভার সাইড ট্র্যাকিং।'),
(18.15,20.0,'এর জন্য বাড়তি কোনো ফি নেই।'),(20.15,23.8,'ওয়ার্ডপ্রেস প্লাগইন ফ্রি, সেটআপও আমরা করে দিই।'),
(24.3,27.1,'হোস্টিং মাসে মাত্র তিনশো পঞ্চাশ টাকা থেকে।'),(27.25,29.75,'আজই হোয়াটসঅ্যাপ করুন ক্যারট হোস্টে।')]
async def fetch(t,rate,mp3): # one request at a time, with a pause; the service sometimes drops one
    for wait in (4,10,0):
        try: await asyncio.sleep(.5);return await edge_tts.Communicate(t,V,rate=f'+{rate}%').save(str(mp3))
        except edge_tts.exceptions.EdgeTTSException:
            if not wait: raise
            await asyncio.sleep(wait)
async def line(k,a,b,t):
    for rate in range(0,45,6): # natural speed first, faster only when the scene is too short
        mp3=out/f'{k}.mp3';await fetch(t,rate,mp3)
        raw=subprocess.run([FF,'-loglevel','error','-i',str(mp3),'-ar','48000','-ac','1','-f','f32le','-'],capture_output=True,check=True).stdout
        s=np.frombuffer(raw,'<f4');i=np.where(np.abs(s)>.01)[0];s=s[max(0,i[0]-900):i[-1]+2400]
        if len(s)/48000<=b-a: break
    mp3.unlink();sf.write(out/f'{k}.wav',s*.9/np.abs(s).max(),48000,subtype='PCM_16');return f'{len(s)/48000:.2f}/{b-a:.2f}@+{rate}%'
async def main(): print(V,*[await line(k,*l) for k,l in enumerate(LINES)])
asyncio.run(main());(out/'starts.json').write_text(json.dumps([l[0] for l in LINES]))

for k in range(len(LINES)): # small copies for the interactive page
    subprocess.run([FF,'-y','-loglevel','error','-i',str(out/f'{k}.wav'),'-af','highpass=f=90,equalizer=f=3200:t=q:w=1:g=3,acompressor=threshold=-20dB:ratio=3,loudnorm=I=-15:TP=-1.5','-ar','24000','-ac','1','-b:a','48k',str(out/f'{k}.mp3')],check=True)
