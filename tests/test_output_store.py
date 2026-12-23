"""Tests for per-tool-output bounding and sandbox-workspace spill."""

from __future__ import annotations

import re

from types import SimpleNamespace

import pytest

from pentesin.agents.factory import (
    _bound_exec_output,
    _bound_result,
    _maybe_append_root_delegation_nudge,
)
from pentesin.tools.output_store import (
    WORKSPACE_SPILL_DIR,
    bound_and_store,
    bound_text,
    configure_context_mode,
    configure_spill_writer,
    context_mode_output_limits,
)


@pytest.fixture(autouse=True)
def _clear_spill_writer() -> None:
    configure_spill_writer(None)
    configure_context_mode(enabled=False)


def test_small_output_passes_through_unchanged() -> None:
    text = "line 1\nline 2\nline 3"
    assert bound_text(text, max_lines=100, max_bytes=10_000) == text


def test_line_limit_keeps_head_and_tail() -> None:
    text = "\n".join(str(i) for i in range(1000))
    bounded = bound_text(text, max_lines=10, max_bytes=1_000_000)

    assert bounded.startswith("0\n1\n2\n3\n4")
    assert bounded.rstrip().endswith("999")
    assert "truncated" in bounded
    assert len(bounded.splitlines()) < 30


def test_byte_limit_enforced_on_single_long_line() -> None:
    text = "x" * 100_000
    bounded = bound_text(text, max_lines=2_000, max_bytes=1_000)

    assert "truncated" in bounded
    assert len(bounded.encode("utf-8")) <= 1_000


def test_multibyte_characters_not_split() -> None:
    text = "😀" * 50_000
    bounded = bound_text(text, max_lines=2_000, max_bytes=1_000)

    # Must remain valid UTF-8 (no mid-character cut).
    assert bounded == bounded.encode("utf-8").decode("utf-8")
    assert "truncated" in bounded


def test_notice_reports_dropped_counts() -> None:
    text = "\n".join("y" * 10 for _ in range(500))
    bounded = bound_text(text, max_lines=10, max_bytes=1_000_000)

    assert "lines" in bounded
    assert "bytes" in bounded


def test_dropped_line_count_accounts_for_byte_trimming() -> None:
    # Tight byte budget drops whole lines from head/tail; the notice must count them.
    text = "\n".join(f"line-{i}" for i in range(200))
    bounded = bound_text(text, max_lines=20, max_bytes=40)

    match = re.search(r"\[\.\.\. (\d+) lines", bounded)
    assert match is not None, bounded
    dropped = int(match.group(1))
    kept = [ln for ln in bounded.splitlines() if ln and "truncated" not in ln]
    assert dropped == 200 - len(kept)
    assert dropped > 200 - 20


async def test_bound_and_store_small_output_not_spilled(caplog: pytest.LogCaptureFixture) -> None:
    written: dict[str, str] = {}

    async def writer(output_id: str, text: str) -> str | None:
        written[output_id] = text
        return f"{WORKSPACE_SPILL_DIR}/{output_id}.txt"

    configure_spill_writer(writer)
    text = "just a few lines\nsecond line"
    with caplog.at_level("DEBUG", logger="pentesin.tools.output_store"):
        assert await bound_and_store(text, max_lines=100, max_bytes=10_000) == text
    assert written == {}
    assert "retention=untrimmed" in caplog.text


async def test_bound_and_store_spills_full_output_to_workspace(caplog: pytest.LogCaptureFixture) -> None:
    written: dict[str, str] = {}

    async def writer(output_id: str, text: str) -> str | None:
        written[output_id] = text
        return f"{WORKSPACE_SPILL_DIR}/{output_id}.txt"

    configure_spill_writer(writer)
    text = "\n".join(f"secret-line-{i}" for i in range(1000))
    with caplog.at_level("INFO", logger="pentesin.tools.output_store"):
        bounded = await bound_and_store(text, max_lines=10, max_bytes=1_000_000)

    assert WORKSPACE_SPILL_DIR in bounded
    assert "exec_command" in bounded
    assert "read_tool_output" not in bounded
    assert len(bounded.encode("utf-8")) < len(text.encode("utf-8"))
    assert list(written.values()) == [text]
    stored = next(iter(written.values()))
    assert stored.splitlines() == text.splitlines()
    # A buried line elided from the preview is still present in the spilled file.
    assert "secret-line-500" not in bounded
    assert "secret-line-500" in stored
    assert bounded.startswith("secret-line-0\n")
    assert bounded.endswith("secret-line-999")
    assert "retention=sandbox_copy omitted_lines=990" in caplog.text
    assert "secret-line-" not in caplog.text


async def test_workspace_notice_carries_the_returned_path() -> None:
    async def writer(output_id: str, _text: str) -> str | None:
        return f"{WORKSPACE_SPILL_DIR}/{output_id}.txt"

    configure_spill_writer(writer)
    text = "\n".join(f"line-{i}" for i in range(1000))
    bounded = await bound_and_store(text, max_lines=10, max_bytes=1_000_000)

    match = re.search(rf"{re.escape(WORKSPACE_SPILL_DIR)}/([0-9a-f]{{32}})\.txt", bounded)
    assert match is not None, bounded


async def test_no_writer_degrades_to_plain_preview(caplog: pytest.LogCaptureFixture) -> None:
    text = "\n".join(f"line-{i}" for i in range(1000))
    bounded = await bound_and_store(text, max_lines=10, max_bytes=1_000_000)

    assert "truncated" in bounded
    assert WORKSPACE_SPILL_DIR not in bounded
    assert "read_tool_output" not in bounded
    assert len(bounded.encode("utf-8")) <= 1_000_000
    assert "retention=preview_only reason=no_writer" in caplog.text


async def test_writer_failure_degrades_to_plain_preview(caplog: pytest.LogCaptureFixture) -> None:
    async def failing_writer(_output_id: str, _text: str) -> str | None:
        return None

    configure_spill_writer(failing_writer)
    text = "\n".join(f"line-{i}" for i in range(1000))
    bounded = await bound_and_store(text, max_lines=10, max_bytes=1_000_000)

    assert "truncated" in bounded
    assert WORKSPACE_SPILL_DIR not in bounded
    assert len(bounded.encode("utf-8")) <= 1_000_000
    assert "retention=preview_only reason=write_failed" in caplog.text


async def test_workspace_preview_honours_byte_budget() -> None:
    # The workspace notice is longer than a plain notice; the preview reserves for it.
    async def writer(output_id: str, _text: str) -> str | None:
        return f"{WORKSPACE_SPILL_DIR}/{output_id}.txt"

    configure_spill_writer(writer)
    text = "\n".join("x" * 500 for _ in range(200))
    bounded = await bound_and_store(text, max_lines=2_000, max_bytes=2_000)

    assert WORKSPACE_SPILL_DIR in bounded
    assert len(bounded.encode("utf-8")) <= 2_000


async def test_context_mode_tightens_limits_and_auto_summarizes_recon_with_raw_spill() -> None:
    spilled: dict[str, str] = {}

    async def writer(output_id: str, full_text: str) -> str | None:
        path = f"{WORKSPACE_SPILL_DIR}/{output_id}.txt"
        spilled[path] = full_text
        return path

    configure_spill_writer(writer)
    configure_context_mode(enabled=True, max_lines=20, max_bytes=4_000)

    assert context_mode_output_limits(2_000, 50_000) == (20, 4_000)
    raw = "\n".join(
        [f"https://example.test/api/users?id={i}" for i in range(60)]
        + [f"https://example.test/static/img_{i}.png" for i in range(20)]
    )
    bounded = await bound_and_store(raw, max_lines=20, max_bytes=4_000)

    assert "### [Smart Recon] Attack Surface Summary" in bounded
    assert "Context Mode auto-summarized" in bounded
    assert len(spilled) == 1
    assert next(iter(spilled.values())) == raw
    assert next(iter(spilled.keys())) in bounded


async def test_context_mode_bounds_exec_output_preserving_header() -> None:
    spilled: dict[str, str] = {}

    async def writer(output_id: str, full_text: str) -> str | None:
        path = f"{WORKSPACE_SPILL_DIR}/{output_id}.txt"
        spilled[path] = full_text
        return path

    configure_spill_writer(writer)
    configure_context_mode(enabled=True, max_lines=15, max_bytes=2_000)

    urls = "\n".join(f"https://example.test/api/v1/items?id={i}" for i in range(80))
    exec_result = f"Chunk ID: abc123\nWall time: 0.4s\nProcess exited with code 0\nOutput:\n{urls}"
    bounded = await _bound_exec_output(exec_result)

    assert bounded.startswith("Chunk ID: abc123\nWall time: 0.4s\nProcess exited with code 0\nOutput:\n")
    assert "### [Smart Recon]" not in bounded
    assert "truncated" in bounded
    assert WORKSPACE_SPILL_DIR in bounded
    assert len(spilled) == 1
    assert next(iter(spilled.values())) == urls


def test_root_delegation_nudge_triggers_only_without_children() -> None:
    root_ctx = SimpleNamespace(
        context={
            "agent_id": "root1",
            "parent_id": None,
            "coordinator": SimpleNamespace(parent_of={"root1": None}),
        }
    )
    outputs = [_maybe_append_root_delegation_nudge(root_ctx, "ok") for _ in range(9)]
    assert all("Orchestration Note" not in out for out in outputs[:7])
    assert "Orchestration Note" in outputs[7]
    assert "Orchestration Note" not in outputs[8]

    with_child = SimpleNamespace(
        context={
            "agent_id": "root1",
            "parent_id": None,
            "coordinator": SimpleNamespace(parent_of={"root1": None, "child1": "root1"}),
        }
    )
    child_outputs = [_maybe_append_root_delegation_nudge(with_child, "ok") for _ in range(10)]
    assert all("Orchestration Note" not in out for out in child_outputs)


async def test_context_mode_skips_auto_summary_for_state_tools() -> None:
    spilled: dict[str, str] = {}

    async def writer(output_id: str, full_text: str) -> str | None:
        path = f"{WORKSPACE_SPILL_DIR}/{output_id}.txt"
        spilled[path] = full_text
        return path

    configure_spill_writer(writer)
    configure_context_mode(enabled=True, max_lines=10, max_bytes=1_500)

    urls = " ".join(f"https://example.test/api/u?id={i}" for i in range(60))
    payload = '{"note": "' + urls + '"}'
    note_result = await _bound_result(payload, tool_name="search_notes")
    assert note_result == payload

    large_cov = '{"entries": "' + ("x" * 20_000) + '"}'
    cov_result = await _bound_result(large_cov, tool_name="list_coverage")
    assert cov_result == large_cov

    web_result = await _bound_result(payload, tool_name="web_get_contents")
    assert "### [Smart Recon]" in web_result
    assert WORKSPACE_SPILL_DIR in web_result
