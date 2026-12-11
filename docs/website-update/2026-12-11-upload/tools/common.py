import re,pathlib,collections
P=pathlib.Path('/tmp/claude-0/s/181899906569/scratchpad')
U=P/'site/update/updated3'; O=P/'site/update/original'
SEO=[f.stem for f in O.glob('*.html') if f.stem not in ('index','gallery','booking')]
def norm(h):
    out=[]
    for l in h.splitlines():
        if '<!-- Livewire Styles -->' in l or 'livewire.min.js' in l or '_trfq' in l: 
            continue
        if 'rel="preload" as="style" href="https://centralexecutivetransfers.co.uk/build/' in l or '<link rel="stylesheet" href="https://centralexecutivetransfers.co.uk/build/' in l:
            l='<!--VITE-->'
        if 'flux/flux.min.js' in l: l='<!--FLUXSCRIPTS-->'
        out.append(l)
    return '\n'.join(out)
def parts(h):
    h=norm(h)
    head=h[h.index('<head>')+6:h.index('</head>')]
    body=h[h.index('</head>'):]
    return head,body
if __name__=='__main__':
    heads={};bodies={}
    for s in SEO:
        heads[s],bodies[s]=parts((U/(s+'.html')).read_text())
    cnt=collections.Counter()
    for s in SEO: cnt.update(set(l for l in heads[s].splitlines()))
    common=[l for l,c in cnt.items() if c==len(SEO)]
    print('pages',len(SEO),'common head lines',len(common))
    # body prefix through GTM noscript end
    mk='<!-- End Google Tag Manager (noscript) -->'
    pre={s:b[:b.index(mk)] for s,b in bodies.items()}
    print('distinct body prefixes',len(set(pre.values())))
    post={s:b[b.index('<!--FLUXSCRIPTS-->'):] for s,b in bodies.items()}
    print('distinct post-flux',len(set(post.values())))
    for v in collections.Counter(pre.values()).most_common(3): print(v[1], [s for s in SEO if pre[s]==v[0]][:4])
