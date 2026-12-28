"""Embeds the font and logo into ad.src.html -> ../interactive.html (standalone, used for rendering)
and public/tracking-ad/index.html (carrothost.com/tracking-ad, with GA4 and page metadata)."""
import base64,json,re,sys,urllib.request,pathlib
here=pathlib.Path(__file__).parent
UA={'User-Agent':'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/130.0 Safari/537.36'}
get=lambda u:urllib.request.urlopen(urllib.request.Request(u,headers=UA)).read()
cache=here/'font.css'
if not cache.exists():
    css=get('https://fonts.googleapis.com/css2?family=Anek+Bangla:wght@400..800&display=block').decode()
    css=''.join(b for b in re.findall(r'/\* [\w-]+ \*/\s*@font-face \{.*?\}\s*',css,re.S) if 'latin-ext' not in b)
    css=re.sub(r'url\((https:[^)]+)\)',lambda m:'url(data:font/woff2;base64,'+base64.b64encode(get(m[1])).decode()+')',css)
    cache.write_text(css,encoding='utf-8')
png=lambda n:'data:image/png;base64,'+base64.b64encode((here/n).read_bytes()).decode()
h=(here/'ad.src.html').read_text(encoding='utf-8').replace('/*FONT*/',cache.read_text(encoding='utf-8')).replace('/*LOGO*/',png('logo-wordmark.png')).replace('/*MARK*/',png('logo-mark.png')).replace('/*VOICE*/[]',json.dumps([[t,'data:audio/mpeg;base64,'+base64.b64encode((here/f'voice-ms/{k}.mp3').read_bytes()).decode()] for k,t in enumerate(json.loads((here/'voice-ms/starts.json').read_text()))]))
root=(here/'../../..').resolve()
rt=(root/'src/routes/__root.tsx').read_text(encoding='utf-8')
GA,PX=(re.search(k+r' = "([^"]+)"',rt)[1] for k in ('GA_MEASUREMENT_ID','META_PIXEL_ID'))
SITE=f"""<meta name="description" content="১০টা অর্ডার হলো, Facebook কয়টা দেখল? CarrotHost হোস্টিং-এ server-side tracking ফ্রি। মাসে ৩৫০ টাকা থেকে।">
<meta name="robots" content="noindex,follow">
<link rel="icon" href="/favicon.ico"><link rel="apple-touch-icon" href="/apple-touch-icon.png">
<meta property="og:title" content="আজ ১০টা অর্ডার পেলেন। Facebook কয়টা দেখল?">
<meta property="og:description" content="CarrotHost হোস্টিং-এ server-side tracking ফ্রি। মাসে ৩৫০ টাকা থেকে।">
<meta property="og:url" content="https://carrothost.com/tracking-ad/"><meta property="og:image" content="https://carrothost.com/og-image.png">
<script async src="https://www.googletagmanager.com/gtag/js?id={GA}"></script>
<script>window.dataLayer=window.dataLayer||[];function gtag(){{dataLayer.push(arguments)}}gtag('js',new Date());window['ga-disable-{GA}']=['localhost','127.0.0.1',''].includes(location.hostname);gtag('config','{GA}');</script>
<script>if(!['localhost','127.0.0.1',''].includes(location.hostname)){{!function(f,b,e,v,n,t,s){{if(f.fbq)return;n=f.fbq=function(){{n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)}};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','{PX}');fbq('track','PageView')}}</script>"""
if len(sys.argv)>1: # build.py page.html: only a page for rendering, leaves the website and interactive page alone
    pathlib.Path(sys.argv[1]).write_text(h.replace('<!--SITE-->\n',''),encoding='utf-8');sys.exit()
(root/'marketing/server-side-tracking-ad/interactive.html').write_text(h.replace('<!--SITE-->\n',''),encoding='utf-8')
site=re.sub(r'<title>.*?</title>\n<meta name="claude:search"[^>]*>','<title>Facebook আপনার কয়টা অর্ডার দেখছে? | CarrotHost</title>',h).replace('<!--SITE-->',SITE)
out=root/'public/tracking-ad/index.html';out.parent.mkdir(exist_ok=True);out.write_text(site,encoding='utf-8');print(len(h),len(site))
