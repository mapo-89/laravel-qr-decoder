import unittest
from unittest.mock import patch

import check_environment


class CheckEnvironmentTest(unittest.TestCase):
    def test_runs_the_real_self_test(self):
        result = check_environment.check_environment()
        self.assertIn("python", result)
        self.assertEqual(set(result["dependencies"]), {"pillow", "zxing-cpp"})

    def test_rejects_unsupported_python_before_loading_native_modules(self):
        with patch.object(check_environment.sys, "version_info", (3, 11, 0)):
            with self.assertRaisesRegex(
                check_environment.EnvironmentCheckError, "unsupported_python"
            ):
                check_environment.check_environment()

    def test_rejects_non_virtual_python_for_installation(self):
        with patch.object(
            check_environment.sys, "prefix", check_environment.sys.base_prefix
        ):
            with self.assertRaisesRegex(
                check_environment.EnvironmentCheckError, "not_virtual_environment"
            ):
                check_environment.check_prerequisites()

    def test_checks_base_python_before_installation(self):
        with patch.object(check_environment.sys, "version_info", (3, 11, 0)):
            with self.assertRaisesRegex(
                check_environment.EnvironmentCheckError, "unsupported_python"
            ):
                check_environment.check_prerequisites(base=True)
        with patch.object(check_environment, "find_spec", return_value=None):
            with self.assertRaisesRegex(
                check_environment.EnvironmentCheckError, "missing_venv_support"
            ):
                check_environment.check_prerequisites(base=True)

    def test_reports_missing_pip_in_virtual_environment(self):
        with (
            patch.object(check_environment.sys, "prefix", "/fixture/venv"),
            patch.object(check_environment, "find_spec", return_value=None),
        ):
            with self.assertRaisesRegex(
                check_environment.EnvironmentCheckError, "missing_pip"
            ):
                check_environment.check_prerequisites()

    def test_reports_missing_dependencies(self):
        with patch.object(
            check_environment,
            "version",
            side_effect=check_environment.PackageNotFoundError("pillow"),
        ):
            with self.assertRaisesRegex(
                check_environment.EnvironmentCheckError, "missing_dependency"
            ):
                check_environment.check_environment()

    def test_rejects_dependency_drift(self):
        with patch.object(check_environment, "version", return_value="0.0.0"):
            with self.assertRaisesRegex(
                check_environment.EnvironmentCheckError, "incompatible_dependency"
            ):
                check_environment.check_environment()

    def test_fails_when_the_decoder_cannot_read_the_self_test(self):
        with patch("decode_qr.decode", return_value=""):
            with self.assertRaisesRegex(
                check_environment.EnvironmentCheckError, "self_test_failed"
            ):
                check_environment.check_environment()
