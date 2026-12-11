"""Compare two local coverage artifacts: python -m pentesin.report.coverage_compare BEFORE AFTER."""

from __future__ import annotations

import argparse
import json
from pathlib import Path
from typing import Any

from pentesin.report.coverage import COVERAGE_SCHEMA_VERSION, OUTCOME_LABELS


def _entries(document: dict[str, Any]) -> dict[tuple[str, str], dict[str, Any]]:
    entries = document.get("entries")
    if not isinstance(entries, list):
        raise ValueError("Coverage entries must be a list")

    indexed = {}
    for row, entry in enumerate(entries, start=1):
        if not isinstance(entry, dict):
            raise ValueError(f"Coverage entry {row} must be an object")
        surface, risk, outcome = (entry.get(key) for key in ("surface", "risk_area", "outcome"))
        if not all(isinstance(value, str) and value.strip() for value in (surface, risk, outcome)):
            raise ValueError(f"Coverage entry {row} needs a surface, risk area and outcome")
        if outcome not in OUTCOME_LABELS:
            raise ValueError(f"Coverage entry {row} has an unknown outcome")
        key = (surface.strip(), risk.strip())
        if key in indexed:
            raise ValueError(f"Coverage entry {row} duplicates a surface and risk area")
        indexed[key] = {"row": row, "outcome": outcome}
    return indexed


def compare_coverage(before: dict[str, Any], after: dict[str, Any]) -> dict[str, Any]:
    for document in (before, after):
        if not isinstance(document, dict) or document.get("schema_version") != COVERAGE_SCHEMA_VERSION:
            raise ValueError("Expected a supported coverage.json artifact")
    before_scope, after_scope = before.get("scope"), after.get("scope")
    if (
        not isinstance(before_scope, dict)
        or not isinstance(before_scope.get("targets"), list)
        or not before_scope["targets"]
        or before_scope != after_scope
    ):
        raise ValueError("Both runs must record the same targets, instructions and scope")

    left, right = _entries(before), _entries(after)
    differences = []
    for surface, risk in sorted(left.keys() | right.keys()):
        previous = left.get((surface, risk))
        current = right.get((surface, risk))
        if previous and current and previous["outcome"] == current["outcome"]:
            continue
        differences.append({"surface": surface, "risk_area": risk, "before": previous, "after": current})

    return {
        "before_completeness": _completeness(before),
        "after_completeness": _completeness(after),
        "coverage_differences": differences,
    }


def _completeness(document: dict[str, Any]) -> bool | None:
    completeness = document.get("completeness")
    value = completeness.get("complete") if isinstance(completeness, dict) else None
    return value if isinstance(value, bool) else None


def main() -> None:
    parser = argparse.ArgumentParser(description="Compare recorded coverage from two runs with the same scope.")
    parser.add_argument("before", type=Path, help="Path to the earlier coverage.json")
    parser.add_argument("after", type=Path, help="Path to the later coverage.json")
    args = parser.parse_args()
    try:
        comparison = compare_coverage(
            json.loads(args.before.read_text(encoding="utf-8")),
            json.loads(args.after.read_text(encoding="utf-8")),
        )
    except (OSError, ValueError) as exc:
        parser.error(str(exc))
    print(json.dumps(comparison, indent=2))


if __name__ == "__main__":
    main()
