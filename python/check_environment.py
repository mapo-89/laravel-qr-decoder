"""Read-only environment diagnostics for the Artisan doctor command."""

import json
import platform
import sys
from importlib.metadata import PackageNotFoundError, version
from importlib.util import find_spec
from pathlib import Path


class EnvironmentCheckError(Exception):
    pass


def check_prerequisites(base=False):
    if sys.version_info < (3, 12):
        raise EnvironmentCheckError("unsupported_python")
    if base:
        if find_spec("venv") is None or find_spec("ensurepip") is None:
            raise EnvironmentCheckError("missing_venv_support")
        return
    if sys.prefix == sys.base_prefix:
        raise EnvironmentCheckError("not_virtual_environment")
    if find_spec("pip") is None:
        raise EnvironmentCheckError("missing_pip")


def check_environment():
    if sys.version_info < (3, 12):
        raise EnvironmentCheckError("unsupported_python")
    root = Path(__file__).parent
    expected = dict(
        line.strip().split("==", 1)
        for line in (root / "requirements.txt").read_text().splitlines()
        if line.strip() and not line.startswith("#")
    )
    try:
        installed = {name: version(name) for name in expected}
    except PackageNotFoundError as error:
        raise EnvironmentCheckError("missing_dependency") from error
    if installed != expected:
        raise EnvironmentCheckError("incompatible_dependency")

    # Import and execute the real decoder, including its native dependency.
    from decode_qr import decode

    if decode(root / "fixtures" / "self-test.png") != "qr-decoder-self-test":
        raise EnvironmentCheckError("self_test_failed")
    return {"python": platform.python_version(), "dependencies": installed}


def main():
    sys.stdout.reconfigure(encoding="utf-8")
    try:
        if sys.argv[1:] == ["--check-base"]:
            check_prerequisites(base=True)
            result = {"ready": True}
        elif sys.argv[1:] == ["--check-install"]:
            check_prerequisites()
            result = {"ready": True}
        else:
            check_prerequisites()
            result = check_environment()
        print(json.dumps(result))
        return 0
    except EnvironmentCheckError as error:
        reason = str(error)
    except Exception:
        reason = "environment_failed"
    print(json.dumps({"error": reason}))
    return 1


if __name__ == "__main__":
    sys.exit(main())
