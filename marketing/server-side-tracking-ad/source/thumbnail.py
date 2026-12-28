"""YouTube thumbnail, 1280x720 -> ../youtube-thumbnail.png"""
import base64,pathlib,subprocess,tempfile
here=pathlib.Path(__file__).resolve().parent
png=lambda n:'data:image/png;base64,'+base64.b64encode((here/n).read_bytes()).decode()
def bag(x,y,z,c,r=0): return f'<g transform="translate({x} {y}) rotate({r}) scale({z/100})"><path d="M-20-18v-8a20 20 0 0 1 40 0v8" fill="none" stroke="{c}" stroke-width="8" stroke-linecap="round"/><path d="M-36-20h72l7 58a10 10 0 0 1-10 11h-66a10 10 0 0 1-10-11z" fill="{c}"/></g>'
def tile(i):
    x=782+i%5*102;y=92+i//5*122;lost=i in(1,4,6,9)
    mark='<path d="M-9-9l18 18M9-9l-18 18" stroke="#fff" stroke-width="7" stroke-linecap="round"/>' if lost else '<path d="M-11 1l8 8 15-17" fill="none" stroke="#2f9e57" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"/>'
    return f'<g transform="translate({x} {y}) rotate({-6 if lost else 0})"><rect x="-44" y="-52" width="88" height="104" rx="20" fill="{"#30483b" if lost else "#2f9e57"}"/>{bag(0,2,62,"#7f978a" if lost else "#fff")}<g transform="translate(36 -42)"><circle r="21" fill="{"#e5383b" if lost else "#fff"}"/>{mark}</g></g>'
eye=lambda x:f'<ellipse cx="{x}" cy="432" rx="72" ry="62" fill="#fff"/><circle cx="{x-26}" cy="446" r="31" fill="#0b2a5c"/><rect x="{x-80}" y="362" width="160" height="52" fill="#1f6feb"/><path d="M{x-74} 414h148" stroke="#0f4fb8" stroke-width="9" stroke-linecap="round"/>'
html=f'''<!DOCTYPE html><html lang="bn"><meta charset="utf-8"><style>{(here/'font.css').read_text(encoding='utf-8')}
body{{margin:0;background:#12301f}}svg{{display:block;font-family:"Anek Bangla";font-weight:800}}</style>
<svg width="1280" height="720" viewBox="0 0 1280 720"><rect width="1280" height="720" fill="#12301f"/>
<path d="M0 640Q320 610 700 640T1280 628V720H0z" fill="#0a1d13"/>
<rect x="40" y="34" width="376" height="104" rx="52" fill="#fff"/><image href="{png('logo-mark.png')}" x="68" y="47" width="50" height="78"/><image href="{png('logo-wordmark.png')}" x="130" y="58" width="262" height="58"/>
<text x="40" y="272" font-size="126" fill="#fff">অর্ডার ১০টা</text>
<text x="40" y="388" font-size="90" fill="#ffb27a">Facebook দেখল</text>
<text x="34" y="626" font-size="204" fill="#ffd23f">৬টা!</text>
{''.join(tile(i) for i in range(10))}
<rect x="738" y="316" width="496" height="276" rx="56" fill="#1f6feb"/>{eye(896)}{eye(1076)}
<text x="986" y="565" font-size="70" fill="#fff" text-anchor="middle">Facebook</text>
<text x="40" y="694" font-size="27" font-weight="600" fill="#b9c4bd">উদাহরণ। আসল সংখ্যা সাইটভেদে আলাদা হয়।</text></svg></html>'''
with tempfile.TemporaryDirectory(ignore_cleanup_errors=True) as d:
    p=pathlib.Path(d)/'t.html';p.write_text(html,encoding='utf-8');out=here.parent/'youtube-thumbnail.png'
    subprocess.run(['C:/Program Files/Google/Chrome/Application/chrome.exe','--headless=new','--hide-scrollbars','--window-size=1280,720','--force-device-scale-factor=1','--virtual-time-budget=2500',f'--user-data-dir={d}/u',f'--screenshot={out}',p.as_uri()],check=True,capture_output=True,timeout=50)
