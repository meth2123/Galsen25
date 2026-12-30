import math, os
import numpy as np
from PIL import Image, ImageDraw

OUT = 'public/img/themes'
SEED = 7

def noise(n, scale, seed):
    k = max(2, n // scale)
    g = np.random.default_rng(seed).random((k, k))
    im = Image.fromarray((g * 255).astype('uint8')).resize((n, n), Image.BICUBIC)
    return np.asarray(im, float) / 255

def fbm(n, seed):
    return noise(n, 64, seed) * .5 + noise(n, 24, seed + 1) * .3 + noise(n, 8, seed + 2) * .2

def hexc(h):
    return np.array([int(h[i:i + 2], 16) for i in (1, 3, 5)], float)

def lerp(a, b, t):
    return a + (b - a) * t[..., None]

# ---------- motifs des pions (dessinés sur la couleur, avant l'éclairage) ----------
def pol(n, r, a):
    c = n / 2; R = n / 2 * .92
    return (c + R * r * math.cos(a), c + R * r * math.sin(a))

def p_rings(col):
    def f(d, n):
        c = n / 2; R = n / 2 * .92
        for r, w in ((.66, 9), (.52, 6)):
            d.ellipse([c - R * r, c - R * r, c + R * r, c + R * r], outline=col, width=w)
    return f

def p_zigzag(col):
    def f(d, n):
        pts = [pol(n, .5 if i % 2 else .68, i * 2 * math.pi / 40) for i in range(41)]
        d.line(pts, fill=col, width=7)
        c = n / 2; R = n / 2 * .92
        d.ellipse([c - R * .3, c - R * .3, c + R * .3, c + R * .3], outline=col, width=6)
    return f

def p_spiral(col):
    def f(d, n):
        pts = [pol(n, .06 + .62 * t / (5 * math.pi), t) for t in np.linspace(0, 5 * math.pi, 140)]
        d.line(pts, fill=col, width=8)
        c = n / 2; R = n / 2 * .92
        d.ellipse([c - R * .8, c - R * .8, c + R * .8, c + R * .8], outline=col, width=5)
    return f

def p_spangles(gold, green):
    def f(d, n):
        r = np.random.default_rng(3)
        for i in range(46):
            a = r.random() * 6.283; rr = math.sqrt(r.random()) * .78
            x, y = pol(n, rr, a); s = 6 + r.random() * 13
            pts = [(x + s * math.cos(t + r.random()), y + s * math.sin(t + r.random())) for t in (0, 2.1, 4.2)]
            d.polygon(pts, fill=gold if i % 3 else green)
    return f

def p_studs(col):
    def f(d, n):
        c = n / 2; R = n / 2 * .92
        d.ellipse([c - R * .7, c - R * .7, c + R * .7, c + R * .7], outline=col, width=4)
        for a in (0, 1.5708, 3.1416, 4.7124):
            x, y = pol(n, .7, a); s = R * .07
            d.ellipse([x - s, y - s, x + s, y + s], fill=col)
        d.ellipse([c - R * .1, c - R * .1, c + R * .1, c + R * .1], fill=col)
    return f

def p_cowrie(col):
    def f(d, n):
        c = n / 2; R = n / 2 * .92
        d.ellipse([c - R * .22, c - R * .38, c + R * .22, c + R * .38], outline=col, width=9)
        d.line([(c, c - R * .34), (c, c + R * .34)], fill=col, width=7)
        for i in range(-3, 4):
            d.line([(c - R * .1, c + i * R * .09), (c + R * .1, c + i * R * .09)], fill=col, width=3)
    return f

def piece(path, top, edge, painter, seed, spec=.55, grain=.14):
    n = 512
    alb = lerp(hexc(edge), hexc(top), fbm(n, seed))
    img = Image.fromarray(alb.astype('uint8'))
    painter(ImageDraw.Draw(img), n)
    alb = np.asarray(img, float) * (1 - grain + grain * 2 * noise(n, 2, seed + 5))[..., None]
    y, x = np.mgrid[0:n, 0:n]
    x = (x - n / 2) / (n / 2 * .92); y = (y - n / 2) / (n / 2 * .92)
    r = np.sqrt(x * x + y * y) + 1e-6
    slope = np.clip((r - .72) / .23, 0, 1) ** 1.5 * 1.3
    nx, ny, nz = x / r * slope, y / r * slope, np.ones_like(r)
    l = np.sqrt(nx ** 2 + ny ** 2 + nz ** 2); nx, ny, nz = nx / l, ny / l, nz / l
    L = np.array([-.4, -.5, .77]); L /= np.linalg.norm(L)
    H = L + np.array([0, 0, 1.]); H /= np.linalg.norm(H)
    diff = np.clip(nx * L[0] + ny * L[1] + nz * L[2], 0, 1)
    sp = np.clip(nx * H[0] + ny * H[1] + nz * H[2], 0, 1) ** 40 * spec
    col = alb * (.45 + .75 * diff)[..., None] * (1 - .35 * np.clip((r - .9) / .1, 0, 1))[..., None] + 255 * sp[..., None]
    a = np.clip((1 - r) * 40, 0, 1) * 255
    rgba = np.dstack([np.clip(col, 0, 255), a]).astype('uint8')
    Image.fromarray(rgba, 'RGBA').resize((256, 256), Image.LANCZOS).save(path)

# ---------- cases ----------
def marble(n, a, b, vein, seed):
    f = fbm(n, seed)
    y, x = np.mgrid[0:n, 0:n]
    v = np.abs(np.sin((x * .021 + y * .013 + f * 6) * math.pi))
    v = np.clip(1 - v * 7, 0, 1) ** 2
    alb = lerp(hexc(a), hexc(b), f)
    return alb * (1 - v[..., None] * .85) + hexc(vein) * v[..., None] * .85

def grainy(n, a, b, seed, k=.05):
    f = fbm(n, seed)
    y, x = np.mgrid[0:n, 0:n]
    s = (np.sin(y * k + f * 9) + 1) / 2
    return lerp(hexc(a), hexc(b), s * .7 + f * .3)

def tile(path, alb, painter=None, seed=1):
    n = 256
    img = Image.fromarray(np.clip(alb * (.92 + .16 * noise(n, 2, seed))[..., None], 0, 255).astype('uint8'))
    if painter:
        painter(ImageDraw.Draw(img), n)
    d = ImageDraw.Draw(img)
    d.rectangle([0, 0, n - 1, n - 1], outline=(0, 0, 0), width=2)
    img.save(path)

def t_x(col):
    def f(d, n):
        m = 26
        d.line([(m, m), (n - m, n - m)], fill=col, width=12)
        d.line([(n - m, m), (m, n - m)], fill=col, width=12)
        d.polygon([(n / 2, 60), (n - 60, n / 2), (n / 2, n - 60), (60, n / 2)], outline=col, width=6)
    return f

def t_border(col, dots=None):
    def f(d, n):
        d.rectangle([14, 14, n - 15, n - 15], outline=col, width=5)
        d.rectangle([26, 26, n - 27, n - 27], outline=col, width=2)
        if dots:
            for x, y in ((40, 40), (n - 40, 40), (40, n - 40), (n - 40, n - 40)):
                d.ellipse([x - 6, y - 6, x + 6, y + 6], fill=dots)
    return f

def t_zig(col):
    def f(d, n):
        pts = [(18 + i * (n - 36) / 14, 30 if i % 2 else 50) for i in range(15)]
        d.line(pts, fill=col, width=7)
        d.line([(x, n - y) for x, y in pts], fill=col, width=7)
        d.ellipse([n / 2 - 26, n / 2 - 26, n / 2 + 26, n / 2 + 26], outline=col, width=6)
    return f

def t_cowrie(col):
    def f(d, n):
        c = n / 2
        d.ellipse([c - 26, c - 42, c + 26, c + 42], outline=col, width=6)
        d.line([(c, c - 36), (c, c + 36)], fill=col, width=5)
        for i in range(-3, 4):
            d.line([(c - 12, c + i * 10), (c + 12, c + i * 10)], fill=col, width=2)
        d.rectangle([12, 12, n - 13, n - 13], outline=col, width=2)
    return f


def p_dots(col):
    def f(d, n):
        c = n / 2; R = n / 2 * .92
        for i in range(12):
            x, y = pol(n, .64, i * math.pi / 6); s = R * .06
            d.ellipse([x - s, y - s, x + s, y + s], fill=col)
        d.ellipse([c - R * .16, c - R * .16, c + R * .16, c + R * .16], outline=col, width=6)
    return f

def p_spokes(col):
    def f(d, n):
        for i in range(12):
            a = i * math.pi / 6
            d.line([pol(n, .25, a), pol(n, .72, a)], fill=col, width=7)
        c = n / 2; R = n / 2 * .92
        d.ellipse([c - R * .74, c - R * .74, c + R * .74, c + R * .74], outline=col, width=5)
    return f

def p_kente(cols):
    def f(d, n):
        c = n / 2; R = n / 2 * .92
        for i, r in enumerate((.74, .62, .5, .38, .26)):
            d.ellipse([c - R * r, c - R * r, c + R * r, c + R * r], outline=cols[i % len(cols)], width=9)
    return f

def p_wave(col):
    def f(d, n):
        c = n / 2; R = n / 2 * .92
        for k in (-1, 0, 1):
            pts = [(c - R * .62 + R * 1.24 * t / 40, c + k * R * .26 + 13 * math.sin(t * .6)) for t in range(41)]
            d.line(pts, fill=col, width=7)
    return f

def p_bogolan(col):
    def f(d, n):
        c = n / 2; R = n / 2 * .92
        for i in range(8):
            x, y = pol(n, .6, i * math.pi / 4); s = R * .09
            d.line([(x - s, y), (x + s, y)], fill=col, width=6)
            d.line([(x, y - s), (x, y + s)], fill=col, width=6)
        d.ellipse([c - R * .24, c - R * .24, c + R * .24, c + R * .24], outline=col, width=6)
        d.ellipse([c - R * .78, c - R * .78, c + R * .78, c + R * .78], outline=col, width=4)
    return f

def t_stripes(cols):
    def f(d, n):
        for i, y in enumerate(range(20, n - 28, 24)):
            d.rectangle([20, y, n - 20, y + 9], fill=cols[i % len(cols)])
    return f

def t_waves(col):
    def f(d, n):
        for k in range(4):
            y0 = 44 + k * 55
            d.line([(14 + i * (n - 28) / 30, y0 + 9 * math.sin(i * .7)) for i in range(31)], fill=col, width=5)
    return f

def t_dotsgrid(col):
    def f(d, n):
        for i in (1, 2, 3):
            for j in (1, 2, 3):
                x, y = i * n / 4, j * n / 4
                d.ellipse([x - 7, y - 7, x + 7, y + 7], fill=col)
        d.rectangle([12, 12, n - 13, n - 13], outline=col, width=2)
    return f

def t_rings(col):
    def f(d, n):
        c = n / 2
        for r in (30, 58, 86, 114):
            d.ellipse([c - r, c - r, c + r, c + r], outline=col, width=4)
    return f

def t_crosses(col):
    def f(d, n):
        for i in (1, 2, 3):
            for j in (1, 2, 3):
                x, y = i * n / 4, j * n / 4
                d.line([(x - 12, y), (x + 12, y)], fill=col, width=6)
                d.line([(x, y - 12), (x, y + 12)], fill=col, width=6)
        d.rectangle([12, 12, n - 13, n - 13], outline=col, width=3)
    return f

THEMES = {
    'sahara': dict(
        pw=('#ecdcb8', '#bfa176', p_zigzag('#9a7a4a')), pb=('#946033', '#3a2410', p_spiral('#e6bd6a')),
        cl=lambda: grainy(256, '#e8cd96', '#c99a5a', 11), cd=lambda: grainy(256, '#b06f35', '#6e3f1a', 12),
        pl=t_x('#a8672f'), pd=t_x('#e0b765')),
    'emeraude': dict(
        pw=('#fcf6e8', '#dcd0b4', p_rings('#d6ac4a')), pb=('#242424', '#050505', p_spangles('#d6ac4a', '#2fbf71')),
        cl=lambda: marble(256, '#2f9f75', '#1b6b50', '#e8f5ee', 21), cd=lambda: marble(256, '#124a3c', '#06241d', '#d6ac4a', 22),
        pl=t_border('#d6ac4a', '#d6ac4a'), pd=t_border('#d6ac4a', '#d6ac4a')),
    'ebene': dict(
        pw=('#f3e5c4', '#d0b688', p_zigzag('#8a6a3a')), pb=('#42281a', '#150a04', p_studs('#d6ac4a')),
        cl=lambda: grainy(256, '#cf6e43', '#97401f', 31, .08), cd=lambda: grainy(256, '#3f2619', '#190d07', 32, .09),
        pl=t_zig('#6e2e14'), pd=t_zig('#a06a45')),
    'cauris': dict(
        pw=('#f6f8fd', '#c9d3e8', p_cowrie('#8693aa')), pb=('#303034', '#0a0a0c', p_cowrie('#b2bdcf')),
        cl=lambda: marble(256, '#3560b3', '#1c3478', '#cdd9f0', 41), cd=lambda: marble(256, '#15235a', '#091033', '#8fa6d6', 42),
        pl=t_cowrie('#d5deec'), pd=t_cowrie('#8fa6d6')),
    'baobab': dict(
        pw=('#efe6c8', '#c8b88a', p_spokes('#7a6a3a')), pb=('#5a4a22', '#1c1608', p_spokes('#c9b25a')),
        cl=lambda: grainy(256, '#a9b36a', '#6f7d3c', 51), cd=lambda: grainy(256, '#5a6a2e', '#2c3615', 52),
        pl=t_rings('#4d5a22'), pd=t_rings('#b9c27a')),
    'bogolan': dict(
        pw=('#f1e8d2', '#cfc0a0', p_bogolan('#4a3220')), pb=('#4a3220', '#150d07', p_bogolan('#e9dcc0')),
        cl=lambda: grainy(256, '#e6d8b8', '#bfa982', 61, .04), cd=lambda: grainy(256, '#5b4129', '#2a1b0f', 62),
        pl=t_crosses('#4a3220'), pd=t_crosses('#d9c9a4')),
    'goree': dict(
        pw=('#fdf6ee', '#e6cdb8', p_wave('#ef7f6a')), pb=('#0e6f7a', '#032a30', p_wave('#9be7e0')),
        cl=lambda: marble(256, '#7fd6d0', '#3fa9a8', '#ffffff', 71), cd=lambda: marble(256, '#0f6c78', '#053a42', '#9be7e0', 72),
        pl=t_waves('#ffffff'), pd=t_waves('#7fd6d0')),
    'kente': dict(
        pw=('#f7e7b0', '#d6b24a', p_kente(['#c8102e', '#d6ac4a', '#1f8a4c', '#111111'])),
        pb=('#8b1a1a', '#2a0505', p_kente(['#d6ac4a', '#1f8a4c', '#111111', '#f7e7b0'])),
        cl=lambda: grainy(256, '#e3b04b', '#b3791f', 81), cd=lambda: grainy(256, '#7a1f1f', '#3a0b0b', 82),
        pl=t_stripes(['#c8102e', '#1f8a4c', '#111111']), pd=t_stripes(['#d6ac4a', '#1f8a4c', '#f7e7b0'])),
    'lacrose': dict(
        pw=('#fff1f4', '#f0c7d4', p_dots('#d86a8c')), pb=('#8a2f57', '#2c0a1c', p_dots('#ffd3e0')),
        cl=lambda: marble(256, '#f6b9cc', '#e58aa9', '#ffffff', 91), cd=lambda: marble(256, '#a6416c', '#5e1e3d', '#ffd3e0', 92),
        pl=t_dotsgrid('#ffffff'), pd=t_dotsgrid('#f6b9cc')),
}

for name, t in THEMES.items():
    d = os.path.join(OUT, name)
    os.makedirs(d, exist_ok=True)
    piece(os.path.join(d, 'pion-w.png'), *t['pw'][:2], t['pw'][2], SEED + 1)
    piece(os.path.join(d, 'pion-b.png'), *t['pb'][:2], t['pb'][2], SEED + 2, spec=.7)
    tile(os.path.join(d, 'case-l.png'), t['cl'](), t['pl'], 5)
    tile(os.path.join(d, 'case-d.png'), t['cd'](), t['pd'], 6)
    print(name, 'ok')
