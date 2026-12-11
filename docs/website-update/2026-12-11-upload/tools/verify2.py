import sys,difflib,re,subprocess;sys.path.insert(0,'/tmp/claude-0/s/181899906569/scratchpad/port')
from common import *
def clean(t):
    t=re.sub(r' wire:(snapshot|effects|id|key|name)="[^"]*"','',t); t=t.replace('<!--[if BLOCK]><![endif]-->','').replace('<!--[if ENDBLOCK]><![endif]-->','')
    t=t.replace('<!--FLUXSCRIPTS-->','')
    a=t.find('<div class="rev-track"'); 
    if a>=0: t=t[:a]+'<REVIEWS/>'+t[t.index('<div class="rev-dots"',a):]
    return [l.strip() for l in t.splitlines() if l.strip()]
def check(page,route,views='lwcheck'):
    out=f'/tmp/claude-0/s/181899906569/scratchpad/port/r2-{page}.html'
    r=subprocess.run(['php','render2.php','/tmp/claude-0/s/181899906569/scratchpad/port/'+views,'frontend.pages.home',out,route],capture_output=True,text=True,cwd='/tmp/claude-0/s/181899906569/scratchpad/port')
    if 'ok' not in r.stdout: print('FAIL',page,r.stdout[-600:]); return
    g=clean(open(out).read()); w=clean(norm((U/(page+'.html')).read_text()))
    d=[l for l in difflib.unified_diff(w,g,lineterm='',n=0) if l[:1] in '+-@' and not l.startswith(('---','+++'))]
    print(page,'lines',len(w),len(g),'diff',len(d)); [print('   ',x[:160]) for x in d[:int(sys.argv[2]) if len(sys.argv)>2 else 30]]
check(sys.argv[1], {'index':'','gallery':'gallery','booking':'booking'}[sys.argv[1]])
