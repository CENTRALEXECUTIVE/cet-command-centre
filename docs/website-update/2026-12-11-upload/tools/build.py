import difflib,pathlib,re,shutil,sys
sys.path.insert(0,'/tmp/claude-0/s/181899906569/scratchpad/port')
from common import P,U,O,SEO,norm,parts
OUT=P/'port/out/views'
SLUG2BLADE={s:s.replace('sheffield-to-','sheffield-') for s in SEO}
MK='<!-- End Google Tag Manager (noscript) -->'
def lcs(a,b):
    sm=difflib.SequenceMatcher(None,a,b,autojunk=False); r=[]
    for blk in sm.get_matching_blocks(): r+=a[blk.a:blk.a+blk.size]
    return r
heads={s:parts((U/(s+'.html')).read_text())[0].split('\n') for s in SEO}
bodies={s:parts((U/(s+'.html')).read_text())[1] for s in SEO}
common=heads[SEO[0]]
for s in SEO[1:]: common=lcs(common,heads[s])
def slots(lines):
    """map page head lines onto common skeleton -> {k: [lines]} inserted after common[k-1]"""
    sm=difflib.SequenceMatcher(None,common,lines,autojunk=False); out={}; 
    for tag,i1,i2,j1,j2 in sm.get_opcodes():
        if tag=='equal': continue
        assert tag=='insert', (tag,common[i1:i2][:2],lines[j1:j2][:2])
        out.setdefault(i1,[]).extend(lines[j1:j2])
    return out
allslots=sorted({k for s in SEO for k in slots(heads[s])})
def vb(txt): return '@verbatim\n'+txt+'\n@endverbatim\n' if txt.strip() else ''
# ---- layout
body0=bodies[SEO[0]]
prefix=body0[:body0.index(MK)+len(MK)]   # '</head>\n<body>...noscript end'
L=['<!DOCTYPE html>\n<html lang="en">\n<head>\n']
chunk=[]
for k,line in enumerate(common+[None]):
    if k in allslots:
        L.append(vb('\n'.join(chunk))); chunk=[]; L.append(f"@stack('h{k}')\n")
    if line is None: break
    if line=='<!--VITE-->':
        L.append(vb('\n'.join(chunk))); chunk=[]; L.append("@vite(['resources/css/app.css', 'resources/js/app.js'])\n")
    else: chunk.append(line)
L.append(vb('\n'.join(chunk)))
L.append(vb(prefix)); L.append("@yield('content')\n@fluxScripts()\n@stack('scripts')\n</body>\n</html>\n")
(OUT/'frontend/layouts').mkdir(parents=True,exist_ok=True)
(OUT/'frontend/layouts/seo.blade.php').write_text(''.join(L))
# ---- pages
YEAR='&copy; 2026 Central Executive Transfers Ltd.'
for s in SEO:
    b=bodies[s]; c=b[b.index(MK)+len(MK):]; fi=c.index('<!--FLUXSCRIPTS-->')
    content=c[:fi]; scripts=c[fi+len('<!--FLUXSCRIPTS-->'):]
    scripts=re.sub(r'\s*</body>\s*(</html>)?\s*$','',scripts)
    pg=["@extends('frontend.layouts.seo')\n"]
    for k,lines in sorted(slots(heads[s]).items()):
        pg.append(f"@push('h{k}')\n"+vb('\n'.join(lines))+"@endpush\n")
    assert content.count(YEAR)==1, (s,content.count(YEAR))
    a,z=content.split(YEAR)
    pg.append("@section('content')\n"+'@verbatim\n'+a+'@endverbatim&copy; '+"{{ date('Y') }}"+' Central Executive Transfers Ltd.@verbatim'+z+'\n@endverbatim\n'+"@endsection\n")
    if scripts.strip(): pg.append("@push('scripts')\n"+vb(scripts)+"@endpush\n")
    (OUT/'frontend/pages').mkdir(parents=True,exist_ok=True)
    (OUT/'frontend/pages'/(SLUG2BLADE[s]+'.blade.php')).write_text(''.join(pg))
print('slots',allslots,'common',len(common))
