import subprocess,sys,difflib
sys.path.insert(0,'.')
from common import *
from build import SLUG2BLADE
bad=0
for s in SEO:
    o=f'/tmp/claude-0/s/181899906569/scratchpad/port/r-{s}.html'
    r=subprocess.run(['php','render.php','/tmp/claude-0/s/181899906569/scratchpad/port/merged','frontend.pages.'+SLUG2BLADE[s],o],capture_output=True,text=True,cwd='/tmp/claude-0/s/181899906569/scratchpad/port')
    if 'ok' not in r.stdout: print('RENDER FAIL',s,r.stdout[-300:],r.stderr[-300:]); bad+=1; continue
    got=open(o).read().replace('<!--FLUXSCRIPTS-->','<!--FLUXSCRIPTS-->\n')
    want=norm((U/(s+'.html')).read_text()).replace('<!--FLUXSCRIPTS-->','<!--FLUXSCRIPTS-->\n')
    g=[l.strip() for l in got.splitlines() if l.strip()]; w=[l.strip() for l in want.splitlines() if l.strip()]
    if g[-1]=='</html>' and w[-1]!='</html>': g=g[:-1]
    d=[l for l in difflib.unified_diff(w,g,lineterm='',n=0) if not l.startswith(('---','+++','@@'))]
    if d: bad+=1; print('DIFF',s,len(d)); [print('   ',x[:160]) for x in d[:6]]
print('pages',len(SEO),'with differences',bad)
