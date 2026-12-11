import pytest

from pentesin.report.coverage import COVERAGE_SCHEMA_VERSION
from pentesin.report.coverage_compare import compare_coverage


def test_compare_coverage_keeps_case_and_marks_partial_runs():
    scope = {"targets": ["https://example.invalid"]}
    before = {
        "schema_version": COVERAGE_SCHEMA_VERSION,
        "scope": scope,
        "completeness": {"complete": True},
        "entries": [
            {"surface": "GET /Orders", "risk_area": "access control", "outcome": "ruled_out"},
            {"surface": "GET /orders", "risk_area": "access control", "outcome": "no_issue_found"},
            {"surface": "GET /other", "risk_area": "access control", "outcome": "needs_follow_up"},
        ],
    }
    after = {
        **before,
        "completeness": {"complete": False},
        "entries": [
            {**before["entries"][1], "outcome": "needs_follow_up"},
            before["entries"][2],
            {"surface": "GET /summary", "risk_area": "access control", "outcome": "not_applicable"},
        ],
    }

    result = compare_coverage(before, after)

    assert result["before_completeness"] is True
    assert result["after_completeness"] is False
    assert result["coverage_differences"] == [
        {
            "surface": "GET /Orders",
            "risk_area": "access control",
            "before": {"row": 1, "outcome": "ruled_out"},
            "after": None,
        },
        {
            "surface": "GET /orders",
            "risk_area": "access control",
            "before": {"row": 2, "outcome": "no_issue_found"},
            "after": {"row": 1, "outcome": "needs_follow_up"},
        },
        {
            "surface": "GET /summary",
            "risk_area": "access control",
            "before": None,
            "after": {"row": 3, "outcome": "not_applicable"},
        },
    ]
    with pytest.raises(ValueError, match="same targets"):
        compare_coverage(before, {**after, "scope": {"targets": ["https://other.invalid"]}})
    with pytest.raises(ValueError, match="duplicates"):
        compare_coverage(before, {**after, "entries": after["entries"] * 2})
