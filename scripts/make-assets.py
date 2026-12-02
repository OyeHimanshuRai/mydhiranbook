#!/usr/bin/env python3
"""Generate placeholder brand assets (maroon #7a1a1d, white "mdb." text) into ./assets.

Usage: python3 scripts/make-assets.py [output-dir]     (needs Pillow: pip install pillow)
Replace the output with real designed artwork before a store release.
"""
import os
import sys

from PIL import Image, ImageDraw, ImageFont

MAROON = (122, 26, 29, 255)
WHITE = (255, 255, 255, 255)
CLEAR = (0, 0, 0, 0)
FONTS = [
    '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
    '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
    '/Library/Fonts/Arial Bold.ttf',
    'C:/Windows/Fonts/arialbd.ttf',
]
out = sys.argv[1] if len(sys.argv) > 1 else os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'assets')
os.makedirs(out, exist_ok=True)


def font(size):
    for path in FONTS:
        if os.path.exists(path):
            return ImageFont.truetype(path, size)
    return ImageFont.load_default(size)


def make(name, size, bg, fg, text_width):
    """Draw "mdb." centred, scaled so the text is text_width of the canvas width."""
    img = Image.new('RGBA', size, bg)
    d = ImageDraw.Draw(img)
    f, px = None, 10
    while True:  # grow the font until the text reaches the target width
        nxt = font(px + 4)
        if d.textlength('mdb.', font=nxt) > size[0] * text_width:
            break
        f, px = nxt, px + 4
    box = d.textbbox((0, 0), 'mdb.', font=f)
    x = (size[0] - (box[2] - box[0])) / 2 - box[0]
    y = (size[1] - (box[3] - box[1])) / 2 - box[1]
    d.text((x, y), 'mdb.', font=f, fill=fg)
    img.save(os.path.join(out, name))
    print('wrote', name, size)


make('icon.png', (1024, 1024), MAROON, WHITE, 0.62)                  # iOS + fallback icon (no transparency)
make('adaptive-icon.png', (1024, 1024), CLEAR, WHITE, 0.42)          # Android foreground; keep inside the centre safe zone
make('splash.png', (1284, 2778), MAROON, WHITE, 0.55)                # splash image (resizeMode contain on maroon)
make('notification-icon.png', (96, 96), CLEAR, WHITE, 0.9)           # Android status-bar icon: white-only on transparent
