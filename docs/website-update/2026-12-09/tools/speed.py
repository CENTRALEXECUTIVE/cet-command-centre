"""Speed (review/round3-speed-and-seo-readiness.md fixes 4, 7, 8): serve the small AVIF/WebP
versions in files/assets/. The original <img src> stays as the fallback. UPLOAD files/assets FIRST."""
import re

HERO_W = (640, 960, 1280)


def _srcset(base, ext, widths):
    return ', '.join(f'{base}-{w}.{ext} {w}w' for w in widths)


def apply(page, h):
    if 'data-cet-speed' in h:
        return h
    preload = []

    def hero(m):
        tag, path = m.group(0), m.group(1)
        base = path.rsplit('.', 1)[0]
        widths = HERO_W if 'airport-transfer.webp' not in path else (640, 960)
        if 'fetchpriority="high"' in tag:
            preload.append(f'<link rel="preload" as="image" type="image/avif" fetchpriority="high" href="{base}-960.avif" '
                           f'imagesrcset="{_srcset(base, "avif", widths)}" imagesizes="100vw">')
        return (f'<picture data-cet-speed><source type="image/avif" srcset="{_srcset(base, "avif", widths)}" sizes="100vw">'
                f'<source type="image/webp" srcset="{_srcset(base, "webp", widths)}" sizes="100vw">{tag}</picture>')

    h = re.sub(r'<img src="(/assets/images/(?:hero-\d+\.jpg|home_page/hero-airport-night\.webp|home_page/airport-transfer\.webp))"[^>]*>', hero, h)

    def fleet(m):
        tag, path = m.group(0), m.group(1)
        base = path.rsplit('.', 1)[0]
        return (f'<picture data-cet-speed><source type="image/avif" srcset="{base}.avif">'
                f'<source type="image/webp" srcset="{base}.webp">{tag}</picture>')

    h = re.sub(r'<img src="(/assets/images/fleet-[a-z-]+\.(?:png|jpg))"[^>]*>', fleet, h)
    h = re.sub(r'(<img src="https://centralexecutivetransfers\.co\.uk/assets/icons/)WhatsApp\.svg\.webp(")([^>]*?)width="500" height="501"',
               r'\1WhatsApp-64.webp\2\3width="30" height="30"', h)
    if preload:
        h = h.replace('</title>', '</title>\n' + preload[0], 1)
    return h
