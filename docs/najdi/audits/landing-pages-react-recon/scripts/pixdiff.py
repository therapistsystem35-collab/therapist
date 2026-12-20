# Pixel diff of every prod/branch screenshot pair. Usage: python3 -I pixdiff.py <screensDir>
import sys, os, json
from PIL import Image, ImageChops
root = sys.argv[1]; out = os.path.join(root, 'diff'); os.makedirs(out, exist_ok=True)
rows = []
for name in sorted(os.listdir(os.path.join(root, 'prod'))):
    b = os.path.join(root, 'branch', name)
    if not name.endswith('.png') or not os.path.exists(b):
        rows.append({'shot': name, 'status': 'missing-branch'}); continue
    pa = Image.open(os.path.join(root, 'prod', name)).convert('RGB'); pb = Image.open(b).convert('RGB')
    w, h = max(pa.width, pb.width), max(pa.height, pb.height)
    ca = Image.new('RGB', (w, h), 'white'); ca.paste(pa); cb = Image.new('RGB', (w, h), 'white'); cb.paste(pb)
    d = ImageChops.difference(ca, cb).convert('L').point(lambda v: 255 if v > 32 else 0)
    changed = sum(d.histogram()[255:]); pct = round(100 * changed / (w * h), 3)
    Image.composite(Image.new('RGB', (w, h), (255, 0, 255)), cb.point(lambda v: v // 3 + 170), d).save(os.path.join(out, name))
    rows.append({'shot': name, 'prod_h': pa.height, 'branch_h': pb.height, 'changed_pct': pct})
json.dump(rows, open(os.path.join(root, 'pixdiff.json'), 'w'), indent=1)
for r in rows: print(r)
