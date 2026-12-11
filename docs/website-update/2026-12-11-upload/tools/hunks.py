"""Map rendered-HTML hunks (original -> updated2) back onto Livewire/Blade source files."""
import sys,difflib,re,pathlib
sys.path.insert(0,'/tmp/claude-0/s/181899906569/scratchpad/port')
from common import *
def hunks(page):
    o=norm((O/(page+'.html')).read_text()).splitlines(); u=norm((U/(page+'.html')).read_text()).splitlines()
    sm=difflib.SequenceMatcher(None,o,u,autojunk=False); hb=o.index('</head>') if '</head>' in o else [i for i,l in enumerate(o) if '</head>' in l][0]
    for tag,i1,i2,j1,j2 in sm.get_opcodes():
        if tag=='equal' or i1<=hb: continue
        yield o[i1:i2],u[j1:j2],(o[i1-1] if i1 else None)
def apply(page,files,skip=lambda old,new:False):
    texts={f:f.read_text() for f in files}; done=[];miss=[]
    for old,new,anchor in hunks(page):
        if skip(old,new): continue
        okk=False
        for f,t in texts.items():
            L=t.split('\n'); S=[l.strip() for l in L]
            if old:
                os_=[l.strip() for l in old]
                for k in range(len(S)-len(os_)+1):
                    if S[k:k+len(os_)]==os_:
                        L[k:k+len(os_)]=new; texts[f]='\n'.join(L); okk=True; break
            else:
                # already applied?
                ns=[l.strip() for l in new]
                if any(S[k:k+len(ns)]==ns for k in range(len(S)-len(ns)+1)): okk=True; break
                if anchor is not None:
                    idx=[k for k,s in enumerate(S) if s==anchor.strip() and s]
                    if len(idx)==1:
                        L[idx[0]+1:idx[0]+1]=new; texts[f]='\n'.join(L); okk=True
            if okk: done.append((f.name,old[:1],new[:1])); break
        if not okk:
            # already applied (shared partial patched from another page)?
            ns=[l.strip() for l in new]
            if new and any(any([l.strip() for l in t.split('\n')][k:k+len(ns)]==ns for k in range(len(t.split('\n'))-len(ns)+1)) for t in texts.values()):
                continue
            miss.append((old,new,anchor))
    for f,t in texts.items(): f.write_text(t)
    return done,miss
