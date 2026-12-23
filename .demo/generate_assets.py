import math
import os
import sys
from PIL import Image, ImageDraw, ImageFilter, ImageFont

OUT = sys.argv[1]
os.makedirs(OUT, exist_ok=True)

FONT_REG = r"C:\Windows\Fonts\segoeui.ttf"
FONT_BOLD = r"C:\Windows\Fonts\segoeuib.ttf"
if not os.path.exists(FONT_REG):
    FONT_REG = r"C:\Windows\Fonts\arial.ttf"
    FONT_BOLD = r"C:\Windows\Fonts\arialbd.ttf"


def font(size, bold=False):
    return ImageFont.truetype(FONT_BOLD if bold else FONT_REG, size)


def lerp(a, b, t):
    return tuple(int(a[i] + (b[i] - a[i]) * t) for i in range(3))


def vgrad(size, top, bottom):
    w, h = size
    strip = Image.new("RGB", (1, 256))
    px = strip.load()
    for y in range(256):
        px[0, y] = lerp(top, bottom, y / 255)
    return strip.resize((w, h), Image.Resampling.BICUBIC).convert("RGBA")


def glow(img, center, radius, color, alpha=160):
    layer = Image.new("RGBA", img.size, (0, 0, 0, 0))
    d = ImageDraw.Draw(layer)
    x, y = center
    d.ellipse([x - radius * 0.55, y - radius * 0.55, x + radius * 0.55, y + radius * 0.55], fill=color + (alpha,))
    layer = layer.filter(ImageFilter.GaussianBlur(radius * 0.42))
    img.alpha_composite(layer)


def shadow_box(img, box, r, offset=(0, 28), blur=35, opacity=70):
    layer = Image.new("RGBA", img.size, (0, 0, 0, 0))
    d = ImageDraw.Draw(layer)
    x0, y0, x1, y1 = box
    dx, dy = offset
    d.rounded_rectangle([x0 + dx, y0 + dy, x1 + dx, y1 + dy], radius=r, fill=(15, 20, 30, opacity))
    layer = layer.filter(ImageFilter.GaussianBlur(blur))
    img.alpha_composite(layer)


def rounded_panel(size, box, r, fill, outline=None, width=1, shadow=True, shadow_alpha=70):
    layer = Image.new("RGBA", size, (0, 0, 0, 0))
    d = ImageDraw.Draw(layer)
    if shadow:
        shadow_box(layer, box, r, opacity=shadow_alpha)
    d.rounded_rectangle(box, radius=r, fill=fill, outline=outline, width=width)
    return layer


def draw_phone(draw, cx, cy, w, h, tilt=0, screen_style="warm"):
    scale = 2
    pw, ph = w * scale, h * scale
    card = Image.new("RGBA", (pw + 120, ph + 120), (0, 0, 0, 0))
    d = ImageDraw.Draw(card)
    ox, oy = 60, 60
    d.rounded_rectangle([ox, oy, ox + pw, oy + ph], radius=52 * scale, fill=(24, 27, 33, 255))
    d.rounded_rectangle([ox + 4 * scale, oy + 4 * scale, ox + pw - 4 * scale, oy + ph - 4 * scale], radius=50 * scale, outline=(90, 96, 108, 255), width=3 * scale)
    s = 14 * scale
    sx0, sy0, sx1, sy1 = ox + s, oy + s, ox + pw - s, oy + ph - s
    if screen_style == "warm":
        scr = vgrad((sx1 - sx0, sy1 - sy0), (232, 200, 165), (128, 92, 76)).convert("RGBA")
    else:
        scr = vgrad((sx1 - sx0, sy1 - sy0), (92, 132, 190), (38, 56, 88)).convert("RGBA")
    mask = Image.new("L", scr.size, 0)
    ImageDraw.Draw(mask).rounded_rectangle([0, 0, scr.size[0], scr.size[1]], radius=42 * scale, fill=255)
    card.paste(scr, (sx0, sy0), mask)
    # Stylized portrait silhouette on screen
    cx_s = (sx0 + sx1) // 2
    hy = sy0 + int((sy1 - sy0) * 0.34)
    hr = int(pw * 0.14)
    d.ellipse([cx_s - hr, hy - hr, cx_s + hr, hy + hr], fill=(88, 62, 52, 230) if screen_style == "warm" else (30, 40, 62, 230))
    d.ellipse([cx_s - int(pw * 0.28), hy + int(hr * 1.1), cx_s + int(pw * 0.28), hy + int(hr * 4.2)], fill=(88, 62, 52, 230) if screen_style == "warm" else (30, 40, 62, 230))
    # Viewfinder corners
    vx0, vy0, vx1, vy1 = sx0 + 30 * scale, sy0 + 90 * scale, sx1 - 30 * scale, sy1 - 170 * scale
    ln, cw = 36 * scale, 4 * scale
    for (px, py, dx, dy) in [(vx0, vy0, 1, 1), (vx1, vy0, -1, 1), (vx0, vy1, 1, -1), (vx1, vy1, -1, -1)]:
        d.line([px, py, px + dx * ln, py], fill=(255, 255, 255, 220), width=cw)
        d.line([px, py, px, py + dy * ln], fill=(255, 255, 255, 220), width=cw)
    # Shutter button
    by = sy1 - 62 * scale
    d.ellipse([cx_s - 34 * scale, by - 34 * scale, cx_s + 34 * scale, by + 34 * scale], outline=(255, 255, 255, 235), width=5 * scale)
    d.ellipse([cx_s - 25 * scale, by - 25 * scale, cx_s + 25 * scale, by + 25 * scale], fill=(255, 255, 255, 235))
    # Dynamic island
    d.rounded_rectangle([cx_s - 56 * scale, sy0 + 16 * scale, cx_s + 56 * scale, sy0 + 40 * scale], radius=12 * scale, fill=(18, 20, 24, 255))
    card = card.resize((w + 120, h + 120), Image.Resampling.LANCZOS)
    if tilt:
        card = card.rotate(tilt, expand=True, resample=Image.Resampling.BICUBIC)
    draw.alpha_composite(card, (int(cx - card.size[0] / 2), int(cy - card.size[1] / 2)))


COLORS = {
    "graphite": ((40, 44, 53, 255), (78, 86, 99, 255), (24, 27, 32, 255)),
    "pearl": ((236, 232, 225, 255), (255, 255, 255, 255), (198, 192, 182, 255)),
    "blush": ((232, 197, 188, 255), (249, 223, 215, 255), (194, 152, 141, 255)),
}


def draw_led_panel(draw_img, cx, cy, w, h, color_key="graphite", tilt=-8, warm=False, angle_view=False):
    body_c, rim_c, dark_c = COLORS[color_key]
    scale = 2
    pw, ph = w * scale, h * scale
    pad = 160 * scale
    tile = Image.new("RGBA", (pw + pad * 2, ph + pad * 2), (0, 0, 0, 0))
    bx0, by0, bx1, by1 = pad, pad, pad + pw, pad + ph
    r = int(min(pw, ph) * 0.15)
    shadow_box(tile, (bx0, by0, bx1, by1), r, offset=(10 * scale, 26 * scale), blur=28 * scale, opacity=85)
    d = ImageDraw.Draw(tile)
    # Side depth (3D bevel)
    if angle_view:
        for k in range(18 * scale, 0, -2):
            d.rounded_rectangle([bx0 + k, by0 + k // 2, bx1 + k, by1 + k // 2], radius=r, fill=lerp(dark_c[:3], body_c[:3], 0.4) + (255,))
    d.rounded_rectangle([bx0, by0, bx1, by1], radius=r, fill=body_c)
    d.rounded_rectangle([bx0 + 2 * scale, by0 + 2 * scale, bx1 - 2 * scale, by1 - 2 * scale], radius=r - 2 * scale, outline=rim_c, width=3 * scale)

    # Diffuser panel
    m = int(pw * 0.075)
    dx0, dy0, dx1, dy1 = bx0 + m, by0 + m, bx1 - m, by1 - int(ph * 0.21)
    if angle_view:
        dy1 = by1 - m - int(ph * 0.04)
    diff_top = (255, 251, 240) if warm else (250, 250, 252)
    diff_bot = (250, 232, 200) if warm else (232, 236, 244)
    diff = vgrad((dx1 - dx0, dy1 - dy0), diff_top, diff_bot)
    dmask = Image.new("L", diff.size, 0)
    ImageDraw.Draw(dmask).rounded_rectangle([0, 0, diff.size[0], diff.size[1]], radius=int(r * 0.62), fill=255)
    tile.paste(diff, (dx0, dy0), dmask)
    d = ImageDraw.Draw(tile)

    # Subtle LED matrix
    cols, rows = 14, 15
    for ix in range(cols):
        for iy in range(rows):
            px = dx0 + (dx1 - dx0) * (ix + 0.5) / cols
            py = dy0 + (dy1 - dy0) * (iy + 0.5) / rows
            rr = max(2, int(pw * 0.0032))
            dot_col = (235, 206, 160, 95) if warm else (205, 213, 226, 95)
            d.ellipse([px - rr, py - rr, px + rr, py + rr], fill=dot_col)

    if not angle_view:
        # Bottom OLED bar + control buttons
        oy1 = by1 - m
        oy0 = oy1 - int(ph * 0.11)
        ox0 = dx0 + int(pw * 0.02)
        ox1 = bx1 - m - int(pw * 0.22)
        d.rounded_rectangle([ox0, oy0, ox1, oy1], radius=14 * scale, fill=(20, 23, 29, 255))
        # Three level bars
        bw = int((ox1 - ox0) * 0.14)
        for bi, bh in enumerate([0.45, 0.72, 1.0]):
            bx = ox0 + int((ox1 - ox0) * (0.12 + bi * 0.2))
            by_top = oy1 - int((oy1 - oy0) * (0.18 + 0.45 * bh))
            d.rounded_rectangle([bx, by_top, bx + bw, oy1 - int((oy1 - oy0) * 0.18)], radius=3 * scale, fill=(245, 248, 255, 235))
        # Mode dot indicator
        md = int((oy1 - oy0) * 0.22)
        mx = ox1 - md * 2.1
        my = (oy0 + oy1) // 2
        d.ellipse([mx - md, my - md, mx + md, my + md], outline=(200, 212, 232, 255), width=3 * scale)
        d.ellipse([mx - md // 2, my - md // 2, mx + md // 2, my + md // 2], fill=(255, 214, 150, 255) if warm else (140, 190, 255, 255))

        # Power button circle
        cb_x = bx1 - m - int(pw * 0.10)
        cb_r = int(pw * 0.042)
        d.ellipse([cb_x - cb_r, oy0 + (oy1 - oy0) / 2 - cb_r, cb_x + cb_r, oy0 + (oy1 - oy0) / 2 + cb_r], outline=rim_c if color_key == "graphite" else dark_c, width=4 * scale)

    # Mount tab at bottom
    tab_w = int(pw * 0.30)
    tab_h = int(ph * 0.07)
    d.rounded_rectangle([cx_dummy := (bx0 + bx1) // 2 - tab_w // 2, by1 - 6 * scale, (bx0 + bx1) // 2 + tab_w // 2, by1 + tab_h], radius=14 * scale, fill=dark_c)

    tile = tile.resize((tile.size[0] // scale, tile.size[1] // scale), Image.Resampling.LANCZOS)
    if tilt:
        tile = tile.rotate(tilt, expand=True, resample=Image.Resampling.BICUBIC)
    draw_img.alpha_composite(tile, (int(cx - tile.size[0] / 2), int(cy - tile.size[1] / 2)))


def draw_ring_light(canvas, cx, cy, R=290, tilt=-6, phone_below=True, dark_bg=False):
    scale = 2
    pad = 200
    S = (R + pad) * 2 * scale
    tile = Image.new("RGBA", (S, S), (0, 0, 0, 0))
    ox = oy = S // 2
    rs, ri = R * scale, int(R * 0.60) * scale

    # Soft halo
    glow(tile, (ox, oy), R * scale * 1.5, (255, 242, 214) if not dark_bg else (255, 230, 180), 110)

    # Outer body ring (graphite)
    outer = Image.new("RGBA", (S, S), (0, 0, 0, 0))
    od = ImageDraw.Draw(outer)
    od.ellipse([ox - rs, oy - rs, ox + rs, oy + rs], fill=(36, 40, 48, 255), outline=(90, 98, 112, 255), width=4 * scale)
    # Inner diffuser annulus
    mask = Image.new("L", (S, S), 0)
    md = ImageDraw.Draw(mask)
    rmid_o = rs - int(22 * scale)
    rmid_i = ri + int(16 * scale)
    md.ellipse([ox - rmid_o, oy - rmid_o, ox + rmid_o, oy + rmid_o], fill=255)
    md.ellipse([ox - rmid_i, oy - rmid_i, ox + rmid_i, oy + rmid_i], fill=0)
    diff = Image.new("RGBA", (S, S), (252, 247, 236, 255))
    tile.alpha_composite(outer)
    tile.paste(diff, (0, 0), mask)
    d = ImageDraw.Draw(tile)
    # LED dots around ring
    for i in range(40):
        a = 2 * math.pi * i / 40
        rr = (rs + ri) / 2
        px, py = ox + rr * math.cos(a), oy + rr * math.sin(a)
        r = 7 * scale
        d.ellipse([px - r, py - r, px + r, py + r], fill=(232, 214, 178, 110))

    # Mount arm & clamp below ring
    clamp_w = 230 * scale
    cy0 = oy + rs - 12 * scale
    d.rounded_rectangle([ox - 36 * scale, cy0 - 10 * scale, ox + 36 * scale, cy0 + 80 * scale], radius=14 * scale, fill=(30, 34, 42, 255))
    d.rounded_rectangle([ox - clamp_w // 2, cy0 + 50 * scale, ox + clamp_w // 2, cy0 + 125 * scale], radius=24 * scale, fill=(36, 40, 48, 255), outline=(80, 88, 100, 255), width=3 * scale)

    tile = tile.resize((S // scale, S // scale), Image.Resampling.LANCZOS)
    if tilt:
        tile = tile.rotate(tilt, expand=True, resample=Image.Resampling.BICUBIC)
    canvas.alpha_composite(tile, (int(cx - tile.size[0] / 2), int(cy - tile.size[1] / 2)))
    if phone_below:
        draw_phone(canvas, cx, cy + R + 185, 280, 540, tilt=0, screen_style="warm" if not dark_bg else "cool")


def draw_slimbar(canvas, cx, cy, tilt=-12):
    scale = 2
    w, h = 820 * scale, 190 * scale
    tile = Image.new("RGBA", (w + 400, h + 400), (0, 0, 0, 0))
    ox, oy = 200, 200
    shadow_box(tile, (ox, oy, ox + w, oy + h), 40 * scale, blur=30 * scale, opacity=80)
    d = ImageDraw.Draw(tile)
    d.rounded_rectangle([ox, oy, ox + w, oy + h], radius=40 * scale, fill=(42, 47, 56, 255), outline=(110, 120, 136, 255), width=3 * scale)
    # Long diffuser strip
    dx0, dy0, dx1, dy1 = ox + 24 * scale, oy + 20 * scale, ox + w - 150 * scale, oy + h - 20 * scale
    diff = vgrad((dx1 - dx0, dy1 - dy0), (255, 250, 238), (244, 236, 220))
    mask = Image.new("L", diff.size, 0)
    ImageDraw.Draw(mask).rounded_rectangle([0, 0, diff.size[0], diff.size[1]], radius=26 * scale, fill=255)
    tile.paste(diff, (dx0, dy0), mask)
    d = ImageDraw.Draw(tile)
    for ix in range(32):
        px = dx0 + (dx1 - dx0) * (ix + 0.5) / 32
        py = (dy0 + dy1) / 2
        r = 5 * scale
        d.ellipse([px - r, py - r, px + r, py + r], fill=(228, 206, 168, 110))
    # Dial knob
    kx, ky = ox + w - 76 * scale, oy + h // 2
    d.ellipse([kx - 42 * scale, ky - 42 * scale, kx + 42 * scale, ky + 42 * scale], fill=(28, 31, 38, 255), outline=(130, 140, 158, 255), width=3 * scale)
    d.line([kx, ky - 28 * scale, kx, ky - 10 * scale], fill=(150, 195, 255, 255), width=6 * scale)
    # Clip hinge under bar
    d.rounded_rectangle([ox + w * 0.2, oy + h - 4 * scale, ox + w * 0.8, oy + h + 58 * scale], radius=18 * scale, fill=(28, 31, 38, 255))
    tile = tile.resize((tile.size[0] // scale, tile.size[1] // scale), Image.Resampling.LANCZOS)
    if tilt:
        tile = tile.rotate(tilt, expand=True, resample=Image.Resampling.BICUBIC)
    canvas.alpha_composite(tile, (int(cx - tile.size[0] / 2), int(cy - tile.size[1] / 2)))


def draw_desk_kit(canvas, cx, cy):
    scale = 2
    # Draw stand + box first, then light on stand
    layer = canvas
    d = ImageDraw.Draw(layer)
    # Floor shadow
    sh = Image.new("RGBA", canvas.size, (0, 0, 0, 0))
    ImageDraw.Draw(sh).ellipse([cx - 430, cy + 230, cx + 430, cy + 320], fill=(20, 24, 32, 85))
    layer.alpha_composite(sh.filter(ImageFilter.GaussianBlur(28)))

    # Retail-style minimal box on right
    bx0, by0, bx1, by1 = cx + 120, cy - 190, cx + 400, cy + 255
    shadow_box(layer, (bx0, by0, bx1, by1), 18, offset=(0, 20), blur=22, opacity=60)
    d = ImageDraw.Draw(layer)
    d.rounded_rectangle([bx0, by0, bx1, by1], radius=16, fill=(244, 241, 234, 255), outline=(216, 210, 198, 255), width=2)
    # Box minimal graphic ring
    d.ellipse([bx0 + 70, by0 + 60, bx0 + 210, by0 + 200], outline=(52, 58, 70, 255), width=18)
    bf = font(30, True)
    d.text((bx0 + 55, by1 - 115), "Artancien", font=bf, fill=(40, 44, 52, 255))
    sf = font(20)
    d.text((bx0 + 55, by1 - 72), "Magnetic Light Kit", font=sf, fill=(110, 112, 118, 255))

    # Stand base & arm
    d.rounded_rectangle([cx - 330, cy + 210, cx - 40, cy + 265], radius=22, fill=(40, 45, 54, 255))
    d.line([cx - 185, cy + 220, cx - 135, cy - 60], fill=(52, 58, 70, 255), width=34)
    d.ellipse([cx - 158, cy - 85, cx - 112, cy - 39], fill=(80, 88, 104, 255))
    draw_led_panel(canvas, cx - 130, cy - 155, 350, 420, color_key="graphite", tilt=-6, warm=True)


def save(img, name, q=91):
    path = os.path.join(OUT, name)
    rgb = Image.new("RGB", img.size, (255, 255, 255))
    rgb.paste(img, mask=img.split()[-1])
    rgb.save(path, "JPEG", quality=q, optimize=True, progressive=True)


def studio_bg(size=(1200, 1200), top=(248, 246, 242), bottom=(230, 225, 216), spot=(255, 252, 245)):
    img = vgrad(size, top, bottom)
    glow(img, (size[0] // 2, int(size[1] * 0.38)), min(size) * 0.65, spot, 150)
    return img


# 1. MagSnap studio main + color variants + detail + lifestyle
for key in ("graphite", "pearl", "blush"):
    img = studio_bg()
    glow(img, (600, 500), 420, (255, 240, 205), 120)
    draw_led_panel(img, 600, 560, 430, 520, color_key=key, tilt=-10, warm=False, angle_view=True)
    save(img, f"magsnap-{key}.jpg")

img = studio_bg()
draw_phone(img, 660, 610, 400, 780, tilt=-7, screen_style="warm")
draw_led_panel(img, 480, 255, 260, 310, color_key="graphite", tilt=-12, warm=True)
glow(img, (470, 240), 300, (255, 226, 170), 120)
save(img, "magsnap-attached.jpg")

img = studio_bg(top=(247, 244, 239), bottom=(226, 219, 208))
draw_led_panel(img, 590, 620, 520, 620, color_key="graphite", tilt=0, warm=True, angle_view=False)
# Feature callout pills (purely visual labels, no fake numbers)
d = ImageDraw.Draw(img)
for x, label in [(120, "Magnetic mount"), (465, "Fold-flat body"), (805, "Soft diffuser")]:
    d.rounded_rectangle([x, 1030, x + 275, 1100], radius=35, fill=(255, 255, 255, 235), outline=(215, 210, 200, 255), width=2)
    d.text((x + 26, 1046), label, font=font(24, True), fill=(45, 50, 60, 255))
save(img, "magsnap-detail.jpg")

# 2. HaloRing product + lifestyle
img = studio_bg(top=(247, 246, 243), bottom=(228, 226, 221))
glow(img, (600, 430), 460, (255, 240, 210), 140)
draw_ring_light(img, 600, 450, R=260, tilt=0, phone_below=True)
save(img, "haloring-main.jpg")

img = studio_bg(top=(30, 35, 45), bottom=(16, 19, 26), spot=(70, 86, 115))
glow(img, (600, 420), 480, (255, 206, 130), 130)
draw_ring_light(img, 600, 390, R=240, tilt=-5, phone_below=True, dark_bg=True)
save(img, "haloring-night.jpg")

# 3. SlimBar product + open/closed
img = studio_bg()
draw_slimbar(img, 600, 540, tilt=-14)
save(img, "slimbar-main.jpg")
img = studio_bg(top=(235, 240, 248), bottom=(210, 222, 238), spot=(255, 255, 255))
draw_slimbar(img, 600, 560, tilt=14)
save(img, "slimbar-alt.jpg")

# 4. Creator desk kit
img = studio_bg(top=(248, 245, 240), bottom=(229, 222, 211))
draw_desk_kit(img, 540, 520)
save(img, "deskit-main.jpg")

# Hero background for Cover block: dark left for text readability, glowing phone + magnetic light on right
hero = vgrad((1800, 1050), (22, 27, 37), (38, 48, 68))
glow(hero, (1360, 500), 650, (65, 110, 210), 120)
glow(hero, (1290, 260), 380, (255, 205, 130), 150)
# Dark left overlay gradient for text contrast
left_mask = vgrad((1800, 1050), (0, 0, 0), (0, 0, 0))
d_overlay = Image.new("RGBA", (1800, 1050), (0, 0, 0, 0))
od = ImageDraw.Draw(d_overlay)
for x in range(1100):
    a = int(150 * (1 - x / 1100))
    od.line([(x, 0), (x, 1050)], fill=(12, 15, 22, a))
hero.alpha_composite(d_overlay)
draw_phone(hero, 1330, 640, 430, 840, tilt=-11, screen_style="warm")
draw_led_panel(hero, 1115, 290, 275, 330, color_key="graphite", tilt=-16, warm=True)
glow(hero, (1100, 280), 260, (255, 218, 155), 130)
save(hero, "hero-magnetic.jpg", q=90)

# Scene image 1: bright home office / video call mood
sc = vgrad((1400, 900), (239, 236, 229), (211, 205, 193))
d = ImageDraw.Draw(sc)
d.rectangle([0, 600, 1400, 900], fill=(182, 158, 128, 255))  # desk
d.rounded_rectangle([820, 210, 1310, 600], radius=18, fill=(40, 44, 52, 255))  # monitor
d.rectangle([845, 232, 1285, 570], fill=(205, 224, 244, 255))
d.ellipse([1000, 300, 1130, 430], fill=(135, 165, 195, 255))
d.ellipse([950, 440, 1180, 570], fill=(135, 165, 195, 255))
d.rectangle([1030, 600, 1100, 650], fill=(50, 54, 62, 255))
draw_led_panel(sc, 360, 340, 290, 350, color_key="pearl", tilt=-8, warm=True)
glow(sc, (520, 400), 300, (255, 232, 185), 120)
draw_phone(sc, 610, 440, 220, 420, tilt=6, screen_style="warm")
save(sc, "scene-desk.jpg")

# Scene image 2: moody evening filming
sc = vgrad((1400, 900), (24, 28, 38), (14, 17, 24))
glow(sc, (980, 360), 420, (70, 90, 130), 120)
glow(sc, (480, 360), 520, (255, 196, 115), 120)
draw_phone(sc, 960, 520, 260, 500, tilt=-4, screen_style="cool")
draw_led_panel(sc, 520, 300, 300, 360, color_key="blush", tilt=-12, warm=True)
# Tripod silhouette under phone
d = ImageDraw.Draw(sc)
d.line([960, 760, 880, 900], fill=(38, 42, 52, 255), width=14)
d.line([960, 760, 1040, 900], fill=(38, 42, 52, 255), width=14)
d.line([960, 760, 960, 900], fill=(38, 42, 52, 255), width=14)
save(sc, "scene-evening.jpg")

# Blog covers (abstract clean editorial graphics)
b1 = vgrad((1400, 900), (248, 246, 242), (230, 225, 217))
d = ImageDraw.Draw(b1)
for i, (top, bot) in enumerate([((255, 205, 135), (214, 142, 72)), ((248, 240, 224), (220, 206, 178)), ((210, 230, 255), (135, 178, 238))]):
    x = 170 + i * 370
    panel = vgrad((290, 560), top, bot)
    mask = Image.new("L", (290, 560), 0)
    ImageDraw.Draw(mask).rounded_rectangle([0, 0, 290, 560], radius=40, fill=255)
    b1.paste(panel, (x, 170), mask)
d.text((170, 770), "Warm  /  Balanced  /  Cool", font=font(34, True), fill=(50, 56, 68, 255))
save(b1, "blog-color-mood.jpg")

b2 = vgrad((1400, 900), (24, 29, 39), (46, 58, 82))
glow(b2, (380, 420), 380, (255, 218, 150), 160)
draw_led_panel(b2, 360, 420, 250, 300, color_key="graphite", tilt=-10, warm=True)
# Light cone
cone = Image.new("RGBA", (1400, 900), (0, 0, 0, 0))
cd = ImageDraw.Draw(cone)
cd.polygon([(490, 260), (1080, 120), (1080, 760), (490, 560)], fill=(255, 224, 160, 42))
b2.alpha_composite(cone.filter(ImageFilter.GaussianBlur(18)))
draw_phone(b2, 1080, 450, 220, 430, tilt=0, screen_style="warm")
save(b2, "blog-light-angle.jpg")

b3 = studio_bg(top=(246, 244, 239), bottom=(224, 218, 206))
draw_slimbar(b3, 700, 470, tilt=-8)
save(b3, "blog-pocket-light.jpg")

print("Generated", len(os.listdir(OUT)), "images in", OUT)
