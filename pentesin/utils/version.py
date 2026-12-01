"""Package version lookup."""

from __future__ import annotations

from importlib.metadata import PackageNotFoundError, version


def get_package_version() -> str:
    """Read Pentesin's installed package version."""
    try:
        return version("pentesin-agent")
    except PackageNotFoundError:
        return "unknown"
