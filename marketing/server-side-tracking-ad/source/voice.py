"""Makes the Bangla voiceover offline with Piper (pip install piper-tts imageio-ffmpeg soundfile).
voice.py <bn_BD-google-medium.onnx>  ->  voice/ (female) and voice-male/. To use a real recording instead,
replace voice/0.wav ... 9.wav (one line each), then run render.mjs again."""
import json,sys,wave,pathlib,subprocess,numpy as np,imageio_ffmpeg
from piper import PiperVoice,SynthesisConfig
here=pathlib.Path(__file__).parent;v=PiperVoice.load(sys.argv[1]);sr=v.config.sample_rate
# start (s), latest end (s), spoken text
LINES=[(.1,1.85,'আজ দশটা অর্ডার পেলেন।'),(1.95,4.1,'ফেসবুক দেখলো মাত্র ছয়টা!'),
(4.3,8.2,'অ্যাড ব্লকার আর আইফোনের কারণে, অনেক খবর ফেসবুক পায়ই না।'),(8.35,10.55,'তাই অ্যাড ঠিক ক্রেতা খুঁজে পায় না।'),
(11.1,15.0,'ক্যারট হোস্টে সার্ভার নিজেই ফেসবুকে খবর পাঠায়।'),(15.2,17.5,'এটাই সার্ভার সাইড ট্র্যাকিং।'),
(18.1,20.0,'এর জন্য বাড়তি ফি নেই।'),(20.15,23.7,'ওয়ার্ডপ্রেস প্লাগইন ফ্রি, সেটআপও আমরা করে দিই।'),
(24.3,27.1,'হোস্টিং মাসে মাত্র তিনশো পঞ্চাশ টাকা থেকে।'),(27.25,29.7,'আজই হোয়াটসঅ্যাপ করুন ক্যারট হোস্টে।')]
def say(t,spk,ls):
    a=np.concatenate([c.audio_float_array for c in v.synthesize(t,syn_config=SynthesisConfig(speaker_id=spk,length_scale=ls,noise_scale=.4,noise_w_scale=.25))])
    i=np.where(np.abs(a)>.015)[0];return a[max(0,i[0]-300):i[-1]+700]
for d,spk in (('voice',15),('voice-male',3)):
    out=here/d;out.mkdir(exist_ok=True);rep=[]
    for k,(a,b,t) in enumerate(LINES):
        ls=.95;s=say(t,spk,ls)
        while len(s)/sr>b-a and ls>.6: ls-=.03;s=say(t,spk,ls)
        w=wave.open(str(out/f'{k}.wav'),'wb');w.setnchannels(1);w.setsampwidth(2);w.setframerate(sr);w.writeframes((np.clip(s*.9/np.abs(s).max(),-1,1)*32767).astype('<i2').tobytes());w.close()
        rep.append(f'{len(s)/sr:.2f}/{b-a:.2f}@{ls:.2f}')
    (out/'starts.json').write_text(json.dumps([l[0] for l in LINES]));print(d,*rep)
FF=imageio_ffmpeg.get_ffmpeg_exe() # small copies for the interactive page
for k in range(len(LINES)): subprocess.run([FF,'-y','-loglevel','error','-i',str(here/f'voice/{k}.wav'),'-af','highpass=f=90,equalizer=f=3200:t=q:w=1:g=3,acompressor=threshold=-20dB:ratio=3,loudnorm=I=-15:TP=-1.5','-ar','24000','-ac','1','-b:a','40k',str(here/f'voice/{k}.mp3')],check=True)
