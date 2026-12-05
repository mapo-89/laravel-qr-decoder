import json
import os
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

import zxingcpp
from PIL import Image, ImageDraw, ImageEnhance, ImageOps


class DecodeQrTest(unittest.TestCase):
    payload = "https://example.com/qr-decoder?token=test-123"

    def setUp(self):
        self.directory = tempfile.TemporaryDirectory()
        self.addCleanup(self.directory.cleanup)
        self.path = Path(self.directory.name) / "image"

    @staticmethod
    def qr_image(payload):
        barcode = zxingcpp.create_barcode(payload, zxingcpp.BarcodeFormat.QRCode)
        return Image.fromarray(barcode.to_image(scale=6)).convert("RGB")

    def decode(self, json_mode=False, env=None):
        return subprocess.run(
            [sys.executable, str(Path(__file__).with_name("decode_qr.py"))]
            + (["--json"] if json_mode else [])
            + [str(self.path)],
            capture_output=True,
            text=True,
            timeout=15,
            encoding="utf-8",
            env=env,
        )

    def test_preserves_whitespace_and_unicode_even_with_non_utf8_parent(self):
        payload = "  ä 日本語\nsecond line\t  "
        self.qr_image(payload).save(self.path, format="PNG")
        env = dict(os.environ, PYTHONIOENCODING="cp1252")
        result = self.decode(json_mode=True, env=env)
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual(json.loads(result.stdout), {"text": payload})
        result = self.decode(env=env)
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual(result.stdout, payload + "\n")

    def test_decodes_independently_encoded_eci_character_sets(self):
        cases = {
            "utf8": "Grüße — 日本語 😀",
            "latin1": "Grüße café",
            "shift-jis": "日本語カナ",
            "cyrillic": "Привет мир",
        }
        for name, payload in cases.items():
            with self.subTest(encoding=name):
                self.path.write_bytes(
                    (
                        Path(__file__).parent / "fixtures" / f"encoding-{name}.png"
                    ).read_bytes()
                )
                result = self.decode(json_mode=True)
                self.assertEqual(result.returncode, 0, result.stderr)
                self.assertEqual(json.loads(result.stdout), {"text": payload})

    def test_preserves_control_characters_without_human_readable_substitution(self):
        for payload in ("A\x00B", "A\x1dB", "A<NUL>B", "\nQR\r\ntext\t "):
            with self.subTest(payload=payload):
                self.qr_image(payload).save(self.path, format="PNG")
                result = self.decode(json_mode=True)
                self.assertEqual(result.returncode, 0, result.stderr)
                self.assertEqual(json.loads(result.stdout), {"text": payload})

    def test_rejects_distinct_control_character_and_literal_payloads(self):
        first = self.qr_image("A\x00B")
        second = self.qr_image("A<NUL>B")
        image = Image.new(
            "RGB",
            (first.width + second.width + 40, max(first.height, second.height)),
            "white",
        )
        image.paste(first, (0, 0))
        image.paste(second, (first.width + 40, 0))
        image.save(self.path, format="PNG")
        result = self.decode(json_mode=True)
        self.assertEqual(result.returncode, 1)
        self.assertEqual(json.loads(result.stdout), {"error": "ambiguous_image"})

    def test_rejects_mixed_colored_and_standard_codes(self):
        standard = self.qr_image("standard-code")
        colored = ImageOps.colorize(
            self.qr_image("colored-code").convert("L"),
            black=(0, 0, 97),
            white=(255, 0, 0),
        )
        colored.save(self.path, format="PNG")
        result = self.decode(json_mode=True)
        self.assertEqual(json.loads(result.stdout), {"text": "colored-code"})
        image = Image.new(
            "RGB",
            (standard.width + colored.width + 40, max(standard.height, colored.height)),
            "white",
        )
        image.paste(standard, (0, 0))
        image.paste(colored, (standard.width + 40, 0))
        image.save(self.path, format="PNG")
        result = self.decode(json_mode=True)
        self.assertEqual(result.returncode, 1)
        self.assertEqual(json.loads(result.stdout), {"error": "ambiguous_image"})

    def test_rejects_animated_supported_formats(self):
        qr = self.qr_image(self.payload)
        blank = Image.new("RGB", qr.size, "white")
        for image_format in ("PNG", "WEBP"):
            with self.subTest(image_format=image_format):
                blank.save(
                    self.path,
                    format=image_format,
                    save_all=True,
                    append_images=[qr],
                    duration=300,
                    loop=0,
                )
                result = self.decode(json_mode=True)
                self.assertEqual(result.returncode, 1)
                self.assertEqual(
                    json.loads(result.stdout), {"error": "unsupported_animation"}
                )

    def test_accepts_a_whitespace_only_payload(self):
        self.qr_image("   ").save(self.path, format="PNG")
        result = self.decode(json_mode=True)
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual(json.loads(result.stdout), {"text": "   "})

    def test_decodes_independent_rotated_low_contrast_and_logo_fixtures(self):
        # This fixture was encoded with Segno, independently of zxing-cpp.
        with Image.open(Path(__file__).parent / "fixtures" / "self-test.png") as qr:
            base = qr.convert("RGB")
        logo = base.copy()
        center = logo.width // 2
        radius = 12
        draw = ImageDraw.Draw(logo)
        draw.rectangle(
            (center - radius, center - radius, center + radius, center + radius),
            fill="white",
        )
        draw.ellipse((center - 7, center - 7, center + 7, center + 7), fill="blue")
        fixtures = {
            "rotated": base.rotate(27, expand=True, fillcolor="white"),
            "low_contrast": ImageEnhance.Contrast(base).enhance(0.15),
            "logo": logo,
        }
        for name, image in fixtures.items():
            with self.subTest(fixture=name):
                image.save(self.path, format="PNG")
                result = self.decode(json_mode=True)
                self.assertEqual(result.returncode, 0, result.stderr)
                self.assertEqual(
                    json.loads(result.stdout), {"text": "qr-decoder-self-test"}
                )

    def test_keeps_small_codes_in_large_allowed_images(self):
        with Image.open(Path(__file__).parent / "fixtures" / "dense.png") as qr:
            image = Image.new("RGB", (4096, 4096), "white")
            image.paste(qr.convert("RGB"), (100, 100))
        image.save(self.path, format="PNG")
        result = self.decode(json_mode=True)
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual(
            json.loads(result.stdout),
            {"text": "https://example.com/payment?token=" + "a1b2c3d4" * 12},
        )

    def test_rejects_mixed_size_payloads_in_large_images(self):
        with Image.open(Path(__file__).parent / "fixtures" / "dense.png") as qr:
            image = Image.new("RGB", (4096, 4096), "white")
            image.paste(qr.convert("RGB"), (1000, 1000))
        image.paste(self.qr_image("large-payload"), (100, 100))
        image.save(self.path, format="PNG")
        result = self.decode(json_mode=True)
        self.assertEqual(result.returncode, 1)
        self.assertEqual(json.loads(result.stdout), {"error": "ambiguous_image"})

    def test_accepts_repeated_small_payloads_in_large_images(self):
        with Image.open(Path(__file__).parent / "fixtures" / "dense.png") as qr:
            image = Image.new("RGB", (4096, 4096), "white")
            image.paste(qr.convert("RGB"), (100, 100))
            image.paste(qr.convert("RGB"), (1000, 1000))
        image.save(self.path, format="PNG")
        result = self.decode(json_mode=True)
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual(
            json.loads(result.stdout),
            {"text": "https://example.com/payment?token=" + "a1b2c3d4" * 12},
        )

    def test_accepts_repeated_copies_of_the_same_payload(self):
        qr = self.qr_image(self.payload)
        image = Image.new("RGB", (qr.width * 2 + 40, qr.height), "white")
        image.paste(qr, (0, 0))
        image.paste(qr, (qr.width + 40, 0))
        image.save(self.path, format="PNG")
        result = self.decode(json_mode=True)
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual(json.loads(result.stdout), {"text": self.payload})

    def test_decodes_transparent_images_on_a_white_background(self):
        for mode in ("RGBA", "LA", "P"):
            with self.subTest(mode=mode):
                image = self.qr_image(self.payload).convert("RGBA")
                white = image.getchannel("R").point(
                    lambda pixel: 255 if pixel > 200 else 0
                )
                image.paste((0, 0, 0, 0), (0, 0, image.width, image.height), white)
                if mode == "LA":
                    image = image.convert("LA")
                elif mode == "P":
                    image = image.convert("P")
                image.save(self.path, format="PNG")
                result = self.decode(json_mode=True)
                self.assertEqual(result.returncode, 0, result.stderr)
                self.assertEqual(json.loads(result.stdout), {"text": self.payload})

    def test_rejects_distinct_payloads_that_only_differ_in_whitespace(self):
        first = self.qr_image("token")
        second = self.qr_image(" token ")
        image = Image.new(
            "RGB",
            (first.width + second.width + 40, max(first.height, second.height)),
            "white",
        )
        image.paste(first, (0, 0))
        image.paste(second, (first.width + 40, 0))
        image.save(self.path, format="PNG")
        result = self.decode(json_mode=True)
        self.assertEqual(result.returncode, 1)
        self.assertEqual(json.loads(result.stdout), {"error": "ambiguous_image"})
        self.assertEqual(result.stderr, "")

    def test_json_reports_invalid_images_without_disclosing_contents(self):
        self.path.write_bytes(b"private-image-content")
        result = self.decode(json_mode=True)
        self.assertEqual(result.returncode, 1)
        self.assertEqual(json.loads(result.stdout), {"error": "invalid_image"})
        self.assertEqual(result.stderr, "")

    def test_rejects_oversized_images_before_loading_pixels(self):
        # A header is sufficient: no large pixel allocation is needed for this check.
        import struct
        import zlib

        def chunk(kind, data):
            return (
                struct.pack(">I", len(data))
                + kind
                + data
                + struct.pack(">I", zlib.crc32(kind + data))
            )

        header = struct.pack(">IIBBBBB", 4097, 4096, 8, 2, 0, 0, 0)
        self.path.write_bytes(
            b"\x89PNG\r\n\x1a\n"
            + chunk(b"IHDR", header)
            + chunk(b"IDAT", b"")
            + chunk(b"IEND", b"")
        )
        result = self.decode(json_mode=True)
        self.assertEqual(result.returncode, 1)
        self.assertEqual(json.loads(result.stdout), {"error": "image_too_large"})

    def test_decodes_supported_image_formats(self):
        for image_format in ("PNG", "JPEG", "WEBP"):
            with self.subTest(image_format=image_format):
                self.qr_image(self.payload).save(self.path, format=image_format)
                result = self.decode()
                self.assertEqual(result.returncode, 0, result.stderr)
                self.assertEqual(result.stdout.strip(), self.payload)
                self.assertEqual(result.stderr, "")

    def test_decodes_image_with_exif_orientation(self):
        exif = Image.Exif()
        exif[274] = 6
        self.qr_image(self.payload).save(self.path, format="JPEG", exif=exif)
        result = self.decode()
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual(result.stdout.strip(), self.payload)

    def test_returns_empty_output_for_an_image_without_a_qr_code(self):
        Image.new("RGB", (128, 128), "white").save(self.path, format="PNG")
        result = self.decode()
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual(result.stdout.strip(), "")

    def test_rejects_images_with_different_qr_codes(self):
        first = self.qr_image(self.payload)
        second = self.qr_image("a-different-payload")
        image = Image.new(
            "RGB",
            (first.width + second.width + 40, max(first.height, second.height)),
            "white",
        )
        image.paste(first, (0, 0))
        image.paste(second, (first.width + 40, 0))
        image.save(self.path, format="PNG")
        result = self.decode()
        self.assertEqual(result.returncode, 1)
        self.assertEqual(result.stdout, "")
        self.assertEqual(result.stderr.strip(), "Unable to decode QR image.")

    def test_rejects_invalid_images(self):
        self.path.write_bytes(b"invalid image data")
        result = self.decode()
        self.assertEqual(result.returncode, 1)
        self.assertEqual(result.stdout, "")
        self.assertEqual(result.stderr.strip(), "Unable to decode QR image.")


if __name__ == "__main__":
    unittest.main()
