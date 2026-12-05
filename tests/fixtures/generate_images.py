"""Regenerate the independent QR fixtures with Segno 1.6.6 and no decoder imports."""

from pathlib import Path

import segno

root = Path(__file__).resolve().parents[2] / "python" / "fixtures"
root.mkdir(exist_ok=True)
segno.make_qr("qr-decoder-self-test", error="h").save(root / "self-test.png", scale=6)
segno.make_qr(
    "https://example.com/payment?token=" + "a1b2c3d4" * 12,
    error="m",
    boost_error=False,
).save(root / "dense.png", scale=1)

encoding_fixtures = {
    "utf8": ("Grüße — 日本語 😀", "utf-8"),
    "latin1": ("Grüße café", "iso-8859-1"),
    "shift-jis": ("日本語カナ", "shift_jis"),
    "cyrillic": ("Привет мир", "iso-8859-5"),
}
for name, (payload, encoding) in encoding_fixtures.items():
    segno.make_qr(payload, encoding=encoding, eci=True, mode="byte").save(
        root / f"encoding-{name}.png", scale=6
    )
