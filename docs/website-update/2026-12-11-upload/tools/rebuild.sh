set -e
cd /tmp/claude-0/s/181899906569/scratchpad/port
python3 polish.py >/dev/null
rm -rf out && python3 build.py >/dev/null
python3 - <<'P'
import sys,pathlib,re;sys.path.insert(0,'.')
from common import *
def headslot(page):
    h=norm((U/(page+'.html')).read_text()); hd=h[h.index('<head>')+len('<head>'):h.index('</head>')].strip('\n')
    a,b=hd.split('<!--VITE-->')
    return ('            <x-slot name="head">\n@verbatim\n'+a.rstrip()+'\n@endverbatim\n'
            "@vite(['resources/css/app.css', 'resources/js/app.js'])\n@verbatim\n    <style>\n"+b.strip('\n')+'\n@endverbatim\n            </x-slot>\n')
P=pathlib.Path('/tmp/claude-0/s/181899906569/scratchpad/pkg/public_html/resources/views/frontend/pages/home.blade.php'); s=P.read_text()
blocks=list(re.finditer(r'            <x-slot name="head">\n.*?            </x-slot>\n',s,re.S)); assert len(blocks)==3
for m,page in reversed(list(zip(blocks,['gallery','booking','index']))): s=s[:m.start()]+headslot(page)+s[m.end():]
P.write_text(s)
P
cp out/views/frontend/layouts/seo.blade.php ../pkg/public_html/resources/views/frontend/layouts/
cp out/views/frontend/pages/*.blade.php ../pkg/public_html/resources/views/frontend/pages/
cd /home/user/cet-command-centre && php artisan view:clear -q; cd /tmp/claude-0/s/181899906569/scratchpad/port
rm -rf compiled/* compiled2 merged lwcheck && cp -r ../site/views merged && cp -r ../pkg/public_html/resources/views/* merged/ && cp -r merged lwcheck
python3 verify.py 2>&1 | tail -1
