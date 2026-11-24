#!/usr/bin/env python3
"""Prepare local AVIFs from an existing image directory or explicitly permitted CDN URLs.
No product HTML requests. Original URLs stay in a private manifest, never storefront image records.
"""
import argparse, concurrent.futures, io, json, os, pathlib, re, time, urllib.parse, urllib.request, warnings
from PIL import Image, ImageOps, features

ROOT = pathlib.Path(__file__).resolve().parents[1]
DATA = ROOT / 'database/data/erosallure_20261124'
MAX_BYTES = 30 * 1024 * 1024
Image.MAX_IMAGE_PIXELS = 30_000_000
warnings.simplefilter('error', Image.DecompressionBombWarning)

def allowed(url):
    u = urllib.parse.urlparse(url)
    h = (u.hostname or '').lower()
    return u.scheme == 'https' and not u.username and not u.password and u.port in (None, 443) and (h.endswith('.aliexpress-media.com') or h.endswith('.alicdn.com')) and u.path.startswith('/kf/')

class CDNRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        if not allowed(newurl): raise ValueError('Redirect outside permitted image CDN')
        return super().redirect_request(req, fp, code, msg, headers, newurl)

OPENER = urllib.request.build_opener(CDNRedirect())

def read_cdn(url):
    if not allowed(url): raise ValueError('Not an allowed image CDN URL')
    req = urllib.request.Request(url, headers={'User-Agent': 'ErosAllure catalog image preparation/1.0', 'Accept':'image/avif,image/webp,image/png,image/jpeg,image/*'})
    with OPENER.open(req, timeout=15) as r:
        if not allowed(r.geturl()): raise ValueError('Unexpected redirect')
        if not r.headers.get_content_type().startswith('image/'): raise ValueError('Response is not an image')
        b = r.read(MAX_BYTES + 1)
    if len(b) > MAX_BYTES: raise ValueError('Image exceeds byte limit')
    return b

def validate(path):
    try:
        with Image.open(path) as im:
            if im.format != 'AVIF' or min(im.size) < 64 or max(im.size) > 1400: return False
            im.load()
        return True
    except (OSError, ValueError, Image.DecompressionBombError, Image.DecompressionBombWarning): return False

def convert(source, dest):
    with Image.open(source) as im:
        if min(im.size) < 64 or im.width * im.height > 30_000_000: raise ValueError('Invalid image dimensions')
        if getattr(im, 'n_frames', 1) > 1: im.seek(0)
        im = ImageOps.exif_transpose(im)
        im = im.convert('RGBA' if 'A' in im.getbands() or 'transparency' in im.info else 'RGB')
        im.thumbnail((1400,1400), Image.Resampling.LANCZOS)
        tmp = dest.with_suffix('.tmp')
        try:
            im.save(tmp, format='AVIF', quality=78, speed=6)
            if not validate(tmp): raise ValueError('AVIF verification failed')
            os.replace(tmp,dest)
        finally:
            tmp.unlink(missing_ok=True)

def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--source', type=pathlib.Path, help='Directory of already acquired original images (recursively indexed by filename).')
    p.add_argument('--allow-cdn', action='store_true', help='Explicitly permit direct image-CDN requests only; do not use where prohibited. No product-page requests.')
    p.add_argument('--workers', type=int, default=3, choices=range(1,5))
    p.add_argument('--manifest', type=pathlib.Path, default=DATA/'media-manifest.json')
    p.add_argument('--output', type=pathlib.Path, default=DATA/'media')
    args = p.parse_args()
    if not features.check('avif'): p.error('Install Pillow >= 11.3 with AVIF support.')
    if args.source and not args.source.is_dir(): p.error('--source must be an existing directory')
    if not args.source and not args.allow_cdn: p.error('Provide --source with already acquired images, or explicitly permit image CDN access with --allow-cdn.')
    jobs = json.loads(args.manifest.read_text())
    args.output.mkdir(parents=True,exist_ok=True)
    local = {}
    if args.source:
        for f in sorted(args.source.rglob('*')):
            if f.is_file(): local.setdefault(f.name.casefold(),f)
    def one(job):
        name = job['file']
        if not re.fullmatch('[a-f0-9]{32}\\.avif',name): return name,'failed','Invalid output filename'
        dest = args.output/name
        if validate(dest): return name,'existing',''
        errors = []
        candidates = [local.get(name.casefold())]
        for u in job['urls']:
            candidates.append(local.get(pathlib.PurePosixPath(urllib.parse.urlparse(u).path).name.casefold()))
        for f in dict.fromkeys(x for x in candidates if x):
            try:
                if f.stat().st_size > MAX_BYTES: raise ValueError('Original file too large')
                convert(f,dest); return name,'converted',''
            except Exception as e: errors.append(str(e))
        if args.allow_cdn:
            # Prefer original captured image identity, then captured resized representations.
            for u in job['urls'][:4]:
                try:
                    time.sleep(.4)
                    convert(io.BytesIO(read_cdn(u)),dest); return name,'converted',''
                except Exception as e: errors.append(str(e))
        return name,'failed','; '.join(errors[-3:]) or 'Original not found locally'
    counts = {}; failures = []
    with concurrent.futures.ThreadPoolExecutor(max_workers=args.workers) as ex:
        for i,(file,state,reason) in enumerate(ex.map(one,jobs),1):
            counts[state] = counts.get(state,0)+1
            if state=='failed': failures.append({'file':file,'reason':reason})
            if i%100==0: print(f'{i}/{len(jobs)}: {counts}',flush=True)
    report={'total':len(jobs),'counts':counts,'failures':failures}
    (args.output.parent/'media-preparation-report.json').write_text(json.dumps(report,indent=2))
    print(json.dumps({'total':len(jobs),'counts':counts},indent=2))
    return 1 if failures else 0

if __name__=='__main__': raise SystemExit(main())
