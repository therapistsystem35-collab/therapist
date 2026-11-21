import sys,re
from html.parser import HTMLParser
class H(HTMLParser):
    def __init__(s): super().__init__(convert_charrefs=True); s.out=[]; s.in_t=False; s.inhead=True
    def handle_starttag(s,t,a):
        if t=='body': s.inhead=False
        if not s.inhead: return
        d=dict(a)
        if t=='title': s.in_t=True
        elif t=='meta': s.out.append('meta '+' '.join(f'{k}={v!r}' for k,v in a if k!='nonce'))
        elif t=='link': s.out.append('link '+' '.join(f'{k}={v!r}' for k,v in a if k not in('nonce',)))
        elif t=='script': s.out.append('script '+' '.join(f'{k}={v!r}' for k,v in a if k!='nonce'))
        elif t=='style': s.out.append('style(inline)')
    def handle_data(s,d):
        if s.in_t: s.out.append('title '+d.strip()); s.in_t=False
h=open(sys.argv[1],encoding='utf-8').read()
h=h.split('</head>')[0]
p=H(); p.feed(h)
for l in p.out:
    l=l.replace('http://localhost:8080','https://theralink.cloud')
    l=re.sub(r'\?v=\d+','?v=N',l); l=re.sub(r'(csrf-token\' content=)\'[^\']+\'',r"\1'X'",l)
    l=re.sub(r'/build/assets/([\w.-]+?)-[\w-]{8}\.(js|css|woff2)',r'/build/assets/\1-HASH.\2',l)
    print(l)
