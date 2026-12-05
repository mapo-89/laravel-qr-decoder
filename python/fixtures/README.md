# Independent QR fixtures

These original fixtures were generated for this package with
[Segno 1.6.6](https://pypi.org/project/segno/1.6.6/), independently of the
zxing-cpp encoder/decoder, and are covered by this repository's MIT license.

- `self-test.png`: `qr-decoder-self-test`, error correction H, scale 6.
  Used by the read-only doctor command and by tests that add rotation, low
  contrast and a small logo without modifying the committed source fixture.
- `dense.png`: `https://example.com/payment?token=` followed by `a1b2c3d4`
  twelve times, error correction M, scale 1. Tests place it on a 4096 × 4096
  canvas to detect resolution loss and mixed-size ambiguity.

- `encoding-*.png`: text in UTF-8, ISO-8859-1, Shift-JIS and ISO-8859-5
  with explicit ECI designators. The generator and decoder tests list the
  expected text values.

Tests consume the committed images and need no generator or network access.
To regenerate, install `segno==1.6.6` in a development virtual environment and
run `python tests/fixtures/generate_images.py` from the repository root.
Inspect the resulting image diff before committing it.
