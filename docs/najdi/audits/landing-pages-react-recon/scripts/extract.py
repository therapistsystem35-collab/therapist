import sys, re, json, os
from html.parser import HTMLParser
src, out = sys.argv[1], sys.argv[2]
VOID={'meta','link','img','br','hr','input','source','area','base','col','embed','param','track','wbr'}
class P(HTMLParser):
    def __init__(s):
        super().__init__(convert_charrefs=True); s.stack=[]; s.text=[]; s.links=[]; s.imgs=[]; s.scripts=[]; s.heads=[]; s.skip=0; s.html=None
    def handle_starttag(s,t,a):
        d=dict(a)
        if t=='html': s.html=d
        if t in('script','style','template','noscript') and t!='noscript': s.skip+=1
        if t=='a': s.links.append({k:d.get(k) for k in('href','target','rel') if d.get(k) is not None})
        if t=='img': s.imgs.append({k:d.get(k) for k in('src','alt','width','height','loading','fetchpriority','decoding','srcset') if d.get(k) is not None})
        if t=='script': s.scripts.append({k:d.get(k) for k in('src','type','defer','async','id') if k in d})
        if t in('h1','h2','h3','h4'): s.text.append('\n['+t+'] ')
        if t in('p','li','div','section','br','button','label','summary','dt','dd','td','th','option'): s.text.append('\n')
    def handle_endtag(s,t):
        if t in('script','style','template'): s.skip=max(0,s.skip-1)
    def handle_data(s,d):
        if not s.skip:
            d=re.sub(r'\s+',' ',d)
            if d.strip(): s.text.append(d)
h=open(src,encoding='utf-8').read()
p=P(); p.feed(h)
head=re.search(r'<head[^>]*>(.*?)</head>',h,re.S|re.I)
headtxt=head.group(1) if head else ''
headtxt=re.sub(r'nonce="[^"]+"','nonce="REDACTED"',headtxt)
headtxt=re.sub(r'(name="csrf-token" content=")[^"]+"',r'\1REDACTED"',headtxt)
jsonld=re.findall(r'<script[^>]*application/ld\+json[^>]*>(.*?)</script>',h,re.S)
base=os.path.join(out,os.path.basename(src).replace('.html',''))
open(base+'.head.html','w').write(headtxt.strip()+'\n')
open(base+'.jsonld.json','w').write(json.dumps([json.loads(j) for j in jsonld],ensure_ascii=False,indent=2))
txt=re.sub(r'\n\s*\n+','\n',''.join(p.text)).strip()
open(base+'.text.txt','w').write(txt+'\n')
open(base+'.links.json','w').write(json.dumps({'html':p.html,'links':p.links,'images':p.imgs,'scripts':p.scripts},ensure_ascii=False,indent=1))
print(os.path.basename(src), 'html=',p.html,'links=',len(p.links),'imgs=',len(p.imgs),'scripts=',len(p.scripts),'jsonld=',len(jsonld),'textchars=',len(txt), 'headbytes=',len(headtxt))
