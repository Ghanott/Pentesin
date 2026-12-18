"""Tests for deep-mode dynamic work plan seeding, expansion, persistence, and separation."""

from __future__ import annotations

import json
from typing import TYPE_CHECKING, Any, cast

import pytest
from agents.tool import FunctionTool
from agents.tool_context import ToolContext

from pentesin.agents import factory
from pentesin.core.agents import AgentCoordinator
from pentesin.core.execution import notify_parent_on_terminal, respawn_subagents
from pentesin.report.state import ReportState
from pentesin.tools.agents_graph.tools import (
    agent_finish,
    create_agent,
    stop_agent,
    view_agent_graph,
)
from pentesin.tools.coverage.tools import get_coverage_entries, hydrate_coverage_from_disk
from pentesin.tools.work_plan import tools as wp_tools
from pentesin.tools.work_plan.tools import (
    WORK_PLAN_FILENAME,
    WorkPlanRecoveryError,
    add_work_plan_item,
    assign_work_items_to_agent,
    get_work_plan_items,
    hydrate_work_plan_from_disk,
    list_work_plan,
    recover_work_items_for_agent,
    seed_initial_work_plan,
    update_work_plan_item,
)


if TYPE_CHECKING:
    from pathlib import Path


@pytest.fixture
def isolated_work_plan(tmp_path: Path) -> Path:
    state_dir = tmp_path / "runtime"
    state_dir.mkdir(parents=True, exist_ok=True)
    hydrate_work_plan_from_disk(state_dir)
    hydrate_coverage_from_disk(state_dir)
    return state_dir


async def _call_tool(
    tool: FunctionTool,
    args: dict[str, Any],
    *,
    coordinator: AgentCoordinator | None = None,
    agent_id: str | None = None,
    **extra: Any,
) -> dict[str, Any]:
    inner: dict[str, Any] = dict(extra)
    if coordinator is not None:
        inner["coordinator"] = coordinator
    if agent_id is not None:
        inner["agent_id"] = agent_id
    ctx = ToolContext(
        context=inner,
        tool_name=tool.name,
        tool_call_id="wp-call-1",
        tool_arguments="{}",
    )
    raw = await tool.on_invoke_tool(ctx, json.dumps(args))
    return cast("dict[str, Any]", json.loads(raw))


def test_seed_initial_work_plan_deep_mode_uses_real_scope_and_redacts_secrets(
    isolated_work_plan: Path,
) -> None:
    config = {
        "scan_mode": "deep",
        "targets": [
            {
                "original": "https://operator:scope-secret@app.example.test?token=query-secret",
                "type": "web_application",
                "details": {},
            },
        ],
        "user_instructions": "Use this session. Cookie: sid=instruction-secret",
        "auth_credentials": ["admin_user=Bearer super-secret-jwt-value", "viewer=Cookie: sid=xyz"],
    }

    created = seed_initial_work_plan(config)

    assert len(created) == 3
    items = get_work_plan_items()
    surfaces = [item["surface"] for item in items]
    assert surfaces == ["https://app.example.test", "scan_instruction", "auth_sessions"]
    assert all(item["origin"] == "initial_scope" for item in items)
    assert all(item["source_evidence"].strip() for item in items)

    # Secrets from auth_credentials must never appear in the persisted work plan.
    persisted = (isolated_work_plan / WORK_PLAN_FILENAME).read_text(encoding="utf-8")
    assert "admin_user" in persisted
    assert "viewer" in persisted
    assert "super-secret-jwt-value" not in persisted
    assert "sid=xyz" not in persisted
    assert "instruction-secret" not in persisted
    assert "scope-secret" not in persisted
    assert "query-secret" not in persisted

    # Calling again is idempotent (resume / non-empty storage guard).
    assert seed_initial_work_plan(config) == []
    assert len(get_work_plan_items()) == 3


def test_seed_initial_work_plan_skips_non_deep_modes(isolated_work_plan: Path) -> None:
    created = seed_initial_work_plan(
        {
            "scan_mode": "standard",
            "targets": [{"original": "https://app.example.test", "type": "web_application"}],
        }
    )

    assert created == []
    assert get_work_plan_items() == []
    assert not (isolated_work_plan / WORK_PLAN_FILENAME).exists()


@pytest.mark.asyncio
async def test_dynamic_work_plan_requires_evidence_dedupes_and_stays_separate_from_coverage(
    isolated_work_plan: Path,
) -> None:
    coordinator = AgentCoordinator()
    await coordinator.register("recon-1", "Recon Specialist", parent_id=None)

    missing_evidence = await _call_tool(
        add_work_plan_item,
        {
            "title": "Test GraphQL batching",
            "surface": "POST /graphql",
            "objective": "Check query batching limits",
            "source_evidence": "   ",
        },
        coordinator=coordinator,
        agent_id="recon-1",
    )
    assert missing_evidence["success"] is False
    assert "source_evidence" in " ".join(missing_evidence["errors"])

    added = await _call_tool(
        add_work_plan_item,
        {
            "title": "Audit exposed Supabase PostgREST tables",
            "surface": "https://proj.supabase.co/rest/v1/profiles",
            "objective": "Verify RLS policies under anon key discovered in JS bundle",
            "source_evidence": "Extracted SUPABASE_URL and anon JWT from /assets/index.js",
            "priority": "high",
        },
        coordinator=coordinator,
        agent_id="recon-1",
    )
    assert added["success"] is True
    assert added["already_exists"] is False
    item_id = added["item_id"]

    duplicate = await _call_tool(
        add_work_plan_item,
        {
            "title": "Audit exposed Supabase PostgREST tables",
            "surface": "https://proj.supabase.co/rest/v1/profiles",
            "objective": "Duplicate entry",
            "source_evidence": "Same JS bundle",
        },
        coordinator=coordinator,
        agent_id="recon-1",
    )
    assert duplicate["success"] is True
    assert duplicate["already_exists"] is True
    assert duplicate["item_id"] == item_id

    updated = await _call_tool(
        update_work_plan_item,
        {
            "item_id": item_id,
            "status": "in_progress",
            "reason": "Dispatched to Supabase RLS validator",
            "owner_agent_id": "sub-1",
            "owner_agent_name": "Supabase RLS Validator",
            "evidence_ref": "note:01",
        },
        coordinator=coordinator,
        agent_id="recon-1",
    )
    assert updated["success"] is True
    assert updated["status"] == "in_progress"

    listed = await _call_tool(list_work_plan, {"status": "in_progress"})
    assert listed["success"] is True
    assert listed["filtered_count"] == 1
    assert listed["open_count"] == 1
    assert listed["items"][0]["discovered_by"] == "Recon Specialist"
    assert listed["items"][0]["owner_agent_name"] == "Supabase RLS Validator"
    assert listed["items"][0]["evidence_refs"] == ["note:01"]

    # Adding and updating work items must never write rows into coverage ledger.
    assert get_coverage_entries() == []

    # Re-hydrating from disk recovers full plan state cleanly.
    hydrate_work_plan_from_disk(isolated_work_plan)
    reloaded = get_work_plan_items()
    assert len(reloaded) == 1
    assert reloaded[0]["item_id"] == item_id
    assert reloaded[0]["status"] == "in_progress"


def test_work_plan_artifact_written_for_deep_mode_only(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    monkeypatch.chdir(tmp_path)
    state_dir = tmp_path / "pentesin_runs" / "deep-run" / "runtime"
    state_dir.mkdir(parents=True, exist_ok=True)
    hydrate_work_plan_from_disk(state_dir)
    seed_initial_work_plan(
        {
            "scan_mode": "deep",
            "targets": [{"original": "https://deep.example", "type": "web_application"}],
        }
    )

    deep_report = ReportState("deep-run")
    deep_report.set_scan_config({"scan_mode": "deep", "targets": []})
    deep_report.save_run_data()
    artifact_path = deep_report.get_run_dir() / WORK_PLAN_FILENAME
    assert artifact_path.is_file()
    doc = json.loads(artifact_path.read_text(encoding="utf-8"))
    assert doc["summary"]["total"] == 1
    assert doc["summary"]["open"] == 1

    std_report = ReportState("std-run")
    std_report.set_scan_config({"scan_mode": "standard", "targets": []})
    std_report.save_run_data()
    assert not (std_report.get_run_dir() / WORK_PLAN_FILENAME).exists()


def test_factory_registers_work_plan_tools_only_in_deep_mode_with_descriptions(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    from pentesin.config import loader  # noqa: PLC0415

    monkeypatch.delenv("PENTESIN_CONTEXT_WORK_PLAN", raising=False)
    monkeypatch.setattr(loader, "_cached", None)
    default_deep_root = factory.build_pentesin_agent(is_root=True, scan_mode="deep")
    expected = {"add_work_plan_item", "update_work_plan_item", "list_work_plan"}
    assert expected.isdisjoint({t.name for t in default_deep_root.tools})

    monkeypatch.setenv("PENTESIN_CONTEXT_WORK_PLAN", "true")
    monkeypatch.setattr(loader, "_cached", None)
    try:
        deep_root = factory.build_pentesin_agent(is_root=True, scan_mode="deep")
        deep_child = factory.build_pentesin_agent(is_root=False, scan_mode="deep")
        std_root = factory.build_pentesin_agent(is_root=True, scan_mode="standard")
    finally:
        monkeypatch.setattr(loader, "_cached", None)

    deep_root_names = [t.name for t in deep_root.tools]
    deep_child_names = [t.name for t in deep_child.tools]
    std_root_names = [t.name for t in std_root.tools]

    assert expected <= set(deep_root_names)
    assert expected <= set(deep_child_names)
    assert expected.isdisjoint(std_root_names)
    assert deep_root_names[-1] == "finish_scan"
    assert deep_child_names[-1] == "agent_finish"

    for tool in factory._WORK_PLAN_TOOLS:
        assert isinstance(tool, FunctionTool)
        for param_name, schema in tool.params_json_schema.get("properties", {}).items():
            desc = schema.get("description")
            assert isinstance(desc, str) and desc.strip(), (
                f"{tool.name}.{param_name} missing parameter description"
            )


@pytest.mark.asyncio
async def test_work_plan_enforces_status_contracts_aliases_history_and_cross_links(
    isolated_work_plan: Path,
) -> None:
    coordinator = AgentCoordinator()
    await coordinator.register("root", "Root Agent", parent_id=None)
    await coordinator.register("auth-1", "Auth Specialist", parent_id="root")

    added = await _call_tool(
        add_work_plan_item,
        {
            "title": "Test password reset flow",
            "surface": "POST /api/auth/reset",
            "objective": "Verify reset token entropy and account takeover risk",
            "source_evidence": "Discovered /api/auth/reset endpoint in auth bundle",
        },
        coordinator=coordinator,
        agent_id="root",
    )
    item_id = added["item_id"]

    # in_progress requires an assigned owner when caller has none.
    no_owner = await _call_tool(
        update_work_plan_item,
        {"item_id": item_id, "status": "in_progress"},
    )
    assert no_owner["success"] is False
    assert "owner" in " ".join(no_owner["errors"]).lower()

    # blocked / not_applicable / needs_follow_up require reason (ID aliases accepted).
    no_reason = await _call_tool(
        update_work_plan_item,
        {"item_id": item_id, "status": "terhambat"},
        coordinator=coordinator,
        agent_id="auth-1",
    )
    assert no_reason["success"] is False
    assert "reason" in " ".join(no_reason["errors"]).lower()

    # done requires reason + at least one evidence reference.
    no_proof_done = await _call_tool(
        update_work_plan_item,
        {"item_id": item_id, "status": "selesai", "reason": "Finished probing reset form"},
        coordinator=coordinator,
        agent_id="auth-1",
    )
    assert no_proof_done["success"] is False
    assert "evidence" in " ".join(no_proof_done["errors"]).lower()

    blocked = await _call_tool(
        update_work_plan_item,
        {
            "item_id": item_id,
            "status": "terhambat",
            "reason": "Requires SMTP inbox access for reset email",
            "owner_agent_id": "auth-1",
            "owner_agent_name": "Auth Specialist",
        },
        coordinator=coordinator,
        agent_id="auth-1",
    )
    assert blocked["success"] is True
    assert blocked["status"] == "blocked"

    # Closing as done without coverage link returns separation reminder; linking coverage clears it.
    done_res = await _call_tool(
        update_work_plan_item,
        {
            "item_id": item_id,
            "status": "selesai",
            "reason": "Confirmed predictable 4-digit reset code with rate-limit bypass",
            "evidence_ref": "exchange:req-42",
            "finding_id": "vuln-0007",
        },
        coordinator=coordinator,
        agent_id="auth-1",
    )
    assert done_res["success"] is True
    assert done_res["status"] == "done"
    assert "separately in coverage" in done_res["coverage_reminder"].lower()

    cov_linked = await _call_tool(
        update_work_plan_item,
        {
            "item_id": item_id,
            "status": "done",
            "coverage_entry_id": "cov-abc123",
        },
        coordinator=coordinator,
        agent_id="auth-1",
    )
    assert cov_linked["success"] is True
    assert cov_linked["coverage_entry_ids"] == ["cov-abc123"]
    assert cov_linked["finding_ids"] == ["vuln-0007"]
    assert "coverage_reminder" not in cov_linked

    reloaded = get_work_plan_items()[0]
    assert [h["to_status"] for h in reloaded["history"]] == ["blocked", "done"]
    assert reloaded["history"][0]["owner_agent_name"] == "Auth Specialist"
    assert get_coverage_entries() == []
    assert (isolated_work_plan / WORK_PLAN_FILENAME).is_file()


@pytest.mark.asyncio
@pytest.mark.usefixtures("isolated_work_plan")
async def test_work_plan_persistence_failure_returns_error_and_rolls_back_memory(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    seed_initial_work_plan(
        {
            "scan_mode": "deep",
            "targets": [{"original": "https://app.example.test", "type": "web_application"}],
        }
    )
    existing_items = get_work_plan_items()
    assert len(existing_items) == 1
    seeded_id = existing_items[0]["item_id"]

    def _boom(_path: Path, _payload: str) -> None:
        raise OSError("disk full")

    monkeypatch.setattr(wp_tools, "_atomic_write_json", _boom)

    failed_add = await _call_tool(
        add_work_plan_item,
        {
            "title": "Test ephemeral item",
            "surface": "/api/ephemeral",
            "objective": "Should not stay in memory if write fails",
            "source_evidence": "Observed /api/ephemeral",
        },
    )
    assert failed_add["success"] is False
    assert "persist" in failed_add["error"].lower()
    assert len(get_work_plan_items()) == 1

    failed_update = await _call_tool(
        update_work_plan_item,
        {
            "item_id": seeded_id,
            "status": "blocked",
            "reason": "Upstream 503",
        },
    )
    assert failed_update["success"] is False
    assert "persist" in failed_update["error"].lower()
    assert get_work_plan_items()[0]["status"] == "pending"
    assert get_work_plan_items()[0]["reason"] == ""


def test_seed_initial_work_plan_failure_is_atomic_and_raises(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    state_dir = tmp_path / "seed-fail"
    state_dir.mkdir(parents=True, exist_ok=True)
    hydrate_work_plan_from_disk(state_dir)

    def _boom(_path: Path, _payload: str) -> None:
        raise OSError("read-only filesystem")

    monkeypatch.setattr(wp_tools, "_atomic_write_json", _boom)

    with pytest.raises(RuntimeError, match="Initial work plan seeding failed"):
        seed_initial_work_plan(
            {
                "scan_mode": "deep",
                "targets": [{"original": "https://app.example.test", "type": "web_application"}],
                "user_instructions": "Focus on auth",
                "auth_credentials": ["admin=Bearer secret"],
            }
        )

    assert get_work_plan_items() == []
    assert not (state_dir / WORK_PLAN_FILENAME).exists()


@pytest.mark.asyncio
async def test_create_agent_assigns_work_items_and_rejects_unknown_ids(
    isolated_work_plan: Path,
) -> None:
    del isolated_work_plan

    async def _call_wp(payload: dict[str, Any]) -> dict[str, Any]:
        ctx = ToolContext(
            context={"agent_id": "root", "agent_name": "Root"},
            tool_name="add_work_plan_item",
            tool_call_id="wp-call",
            tool_arguments="{}",
        )
        raw = await add_work_plan_item.on_invoke_tool(ctx, json.dumps(payload))
        return cast("dict[str, Any]", json.loads(raw))

    await _call_wp(
        {
            "title": "Check auth bypass",
            "surface": "/api/auth",
            "objective": "Verify token enforcement",
            "source_evidence": "Scope URL /api/auth",
            "priority": "high",
            "origin": "discovered",
        }
    )
    await _call_wp(
        {
            "title": "Check IDOR on users",
            "surface": "/api/users",
            "objective": "Verify object ownership",
            "source_evidence": "Scope URL /api/users",
            "priority": "normal",
            "origin": "discovered",
        }
    )
    items = get_work_plan_items()
    item_a_id, item_b_id = items[0]["item_id"], items[1]["item_id"]

    coordinator = AgentCoordinator()
    await coordinator.register("root", "Root Agent", parent_id=None)
    captured: dict[str, Any] = {}

    async def _spawner(**kwargs: Any) -> dict[str, Any]:
        captured.update(kwargs)
        await coordinator.register("child-1", "Auth Hunter", parent_id="root")
        return {"success": True, "agent_id": "child-1", "name": "Auth Hunter"}

    root_ctx = ToolContext(
        context={
            "coordinator": coordinator,
            "agent_id": "root",
            "spawn_child_agent": _spawner,
        },
        tool_name="create_agent",
        tool_call_id="call-create",
        tool_arguments="{}",
    )

    bad = json.loads(
        await create_agent.on_invoke_tool(
            root_ctx,
            json.dumps(
                {
                    "name": "Auth Hunter",
                    "task": "Test auth",
                    "work_item_ids": ["wp-does-not-exist"],
                }
            ),
        )
    )
    assert bad["success"] is False
    assert captured == {}

    ok = json.loads(
        await create_agent.on_invoke_tool(
            root_ctx,
            json.dumps(
                {
                    "name": "Auth Hunter",
                    "task": "Test /api/auth carefully",
                    "work_item_ids": [item_a_id],
                }
            ),
        )
    )
    assert ok["success"] is True
    assert "[Assigned Work Plan Items]" in str(captured["task"])
    assert item_a_id in str(captured["task"])

    updated = {item["item_id"]: item for item in get_work_plan_items()}
    assert updated[item_a_id]["status"] == "in_progress"
    assert updated[item_a_id]["owner_agent_id"] == "child-1"
    assert updated[item_b_id]["status"] == "pending"

    graph_ctx = ToolContext(
        context={"coordinator": coordinator, "agent_id": "root"},
        tool_name="view_agent_graph",
        tool_call_id="call-graph",
        tool_arguments="{}",
    )
    graph = json.loads(await view_agent_graph.on_invoke_tool(graph_ctx, "{}"))
    assert graph["work_plan"]["total"] == 2
    assert graph["work_plan"]["status_counts"]["in_progress"] == 1
    assert graph["work_plan"]["status_counts"]["pending"] == 1
    assert graph["work_plan"]["pending_ids"] == [item_b_id]
    assert f"items={item_a_id}" in graph["graph_structure"]


@pytest.mark.asyncio
async def test_subagent_failure_crash_stop_and_incomplete_finish_recover_items(
    isolated_work_plan: Path,
) -> None:
    del isolated_work_plan

    for idx in range(1, 5):
        ctx = ToolContext(
            context={"agent_id": "root", "agent_name": "Root"},
            tool_name="add_work_plan_item",
            tool_call_id=f"wp-{idx}",
            tool_arguments="{}",
        )
        await add_work_plan_item.on_invoke_tool(
            ctx,
            json.dumps(
                {
                    "title": f"Task {idx}",
                    "surface": f"/api/v{idx}",
                    "objective": f"Test endpoint {idx}",
                    "source_evidence": f"Observed /api/v{idx}",
                    "priority": "normal",
                    "origin": "discovered",
                }
            ),
        )
    ids = [item["item_id"] for item in get_work_plan_items()]
    wp1, wp2, wp3, wp4 = ids

    coordinator = AgentCoordinator()
    await coordinator.register("root", "Root Agent", parent_id=None)
    for aid, name in [
        ("child-fail", "Failer"),
        ("child-crash", "Crasher"),
        ("child-stop", "Stopper"),
        ("child-finish", "Finisher"),
        ("child-rescue", "Rescuer"),
    ]:
        await coordinator.register(aid, name, parent_id="root")

    assign_work_items_to_agent(
        item_ids=[wp1], owner_agent_id="child-fail", owner_agent_name="Failer"
    )
    assign_work_items_to_agent(
        item_ids=[wp2], owner_agent_id="child-crash", owner_agent_name="Crasher"
    )
    assign_work_items_to_agent(
        item_ids=[wp3], owner_agent_id="child-stop", owner_agent_name="Stopper"
    )
    assign_work_items_to_agent(
        item_ids=[wp4], owner_agent_id="child-finish", owner_agent_name="Finisher"
    )

    await coordinator.set_status("child-fail", "failed", error="upstream 502")
    await notify_parent_on_terminal(coordinator, "child-fail", "failed")
    await coordinator.set_status("child-crash", "crashed", error="Worker exited")
    await notify_parent_on_terminal(coordinator, "child-crash", "crashed")

    stop_ctx = ToolContext(
        context={"coordinator": coordinator, "agent_id": "root"},
        tool_name="stop_agent",
        tool_call_id="call-stop",
        tool_arguments="{}",
    )
    stop_res = json.loads(
        await stop_agent.on_invoke_tool(
            stop_ctx,
            json.dumps({"target_agent_id": "child-stop", "reason": "manual stop"}),
        )
    )
    assert stop_res["recovered_work_item_ids"] == [wp3]

    finish_ctx = ToolContext(
        context={"coordinator": coordinator, "agent_id": "child-finish", "parent_id": "root"},
        tool_name="agent_finish",
        tool_call_id="call-finish",
        tool_arguments="{}",
    )
    finish_res = json.loads(
        await agent_finish.on_invoke_tool(
            finish_ctx,
            json.dumps({"result_summary": "stopped early", "success": True}),
        )
    )
    assert finish_res["recovered_work_item_ids"] == [wp4]

    by_id = {item["item_id"]: item for item in get_work_plan_items()}
    for wid in (wp1, wp2, wp3, wp4):
        assert by_id[wid]["status"] == "needs_follow_up"
        assert not by_id[wid]["owner_agent_id"]

    assert by_id[wp1]["last_owner_agent_id"] == "child-fail"
    root_msgs = "\n".join(msg["content"] for msg in coordinator.runtimes["root"].mailbox)
    assert "[Work plan recovery]" in root_msgs
    assert wp1 in root_msgs
    assert wp2 in root_msgs

    assign_work_items_to_agent(
        item_ids=[wp1],
        owner_agent_id="child-rescue",
        owner_agent_name="Rescuer",
        reason="Reassigned after failure",
    )
    reassigned = next(item for item in get_work_plan_items() if item["item_id"] == wp1)
    assert reassigned["status"] == "in_progress"
    assert reassigned["owner_agent_id"] == "child-rescue"


@pytest.mark.asyncio
async def test_single_owner_enforcement_rejects_concurrent_assignment_and_hijack(
    isolated_work_plan: Path,
) -> None:
    del isolated_work_plan
    for idx in (1, 2):
        await _call_tool(
            add_work_plan_item,
            {
                "title": f"Endpoint check {idx}",
                "surface": f"/api/item-{idx}",
                "objective": f"Test endpoint {idx}",
                "source_evidence": f"Scope /api/item-{idx}",
            },
        )
    wp1, wp2 = [item["item_id"] for item in get_work_plan_items()]

    first = assign_work_items_to_agent(
        item_ids=[wp1], owner_agent_id="child-1", owner_agent_name="Hunter One"
    )
    assert first["success"] is True

    # Reject partial batch cleanly when any item is already in_progress: wp2 stays pending.
    coordinator = AgentCoordinator()
    await coordinator.register("root", "Root Agent", parent_id=None)
    await coordinator.register("child-1", "Hunter One", parent_id="root")
    spawned = {"count": 0}

    async def _spawner(**_kwargs: Any) -> dict[str, Any]:
        spawned["count"] += 1
        return {"success": True, "agent_id": "child-2"}

    dup = await _call_tool(
        create_agent,
        {"name": "Hunter Two", "task": "Duplicate", "work_item_ids": [wp2, wp1]},
        coordinator=coordinator,
        agent_id="root",
        spawn_child_agent=_spawner,
    )
    assert dup["success"] is False
    assert spawned["count"] == 0
    by_id = {item["item_id"]: item for item in get_work_plan_items()}
    assert by_id[wp1]["owner_agent_id"] == "child-1"
    assert by_id[wp2]["status"] == "pending"

    # Reject changing owner directly via update_work_plan_item while still in_progress.
    steal = await _call_tool(
        update_work_plan_item,
        {
            "item_id": wp1,
            "status": "in_progress",
            "owner_agent_id": "child-2",
            "owner_agent_name": "Hunter Two",
            "reason": "Steal active work",
        },
        coordinator=coordinator,
        agent_id="root",
    )
    assert steal["success"] is False
    assert "already in_progress" in " ".join(steal["errors"])

    await coordinator.register("child-2", "Hunter Two", parent_id="root")
    for status in ("done", "needs_follow_up"):
        denied = await _call_tool(
            update_work_plan_item,
            {"item_id": wp1, "status": status, "reason": "Reviewed", "evidence_ref": "note:1"},
            coordinator=coordinator,
            agent_id="child-2",
        )
        assert denied["success"] is False
        assert get_work_plan_items()[0]["status"] == "in_progress"

    root_update = await _call_tool(
        update_work_plan_item,
        {"item_id": wp1, "status": "needs_follow_up", "reason": "Needs review"},
        coordinator=coordinator,
        agent_id="root",
    )
    assert root_update["success"] is True


@pytest.mark.asyncio
async def test_create_agent_persists_before_spawn_and_rolls_back_on_failure(
    isolated_work_plan: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    await _call_tool(
        add_work_plan_item,
        {
            "title": "Check pre-spawn ordering",
            "surface": "/api/order",
            "objective": "Verify ledger updates before execution",
            "source_evidence": "Scope /api/order",
        },
    )
    wp_id = get_work_plan_items()[0]["item_id"]

    coordinator = AgentCoordinator()
    await coordinator.register("root", "Root Agent", parent_id=None)

    # 1. If persisting work items fails, spawner must NEVER run.
    spawned = {"count": 0}

    async def _never_called(**_kwargs: Any) -> dict[str, Any]:
        spawned["count"] += 1
        return {"success": True, "agent_id": "child-x"}

    def _boom_persist(_staged: dict[str, dict[str, Any]]) -> None:
        raise OSError("disk read-only")

    monkeypatch.setattr(wp_tools, "_persist_storage_locked", _boom_persist)
    persist_fail = await _call_tool(
        create_agent,
        {"name": "Worker", "task": "Run check", "work_item_ids": [wp_id]},
        coordinator=coordinator,
        agent_id="root",
        spawn_child_agent=_never_called,
    )
    assert persist_fail["success"] is False
    assert spawned["count"] == 0
    assert get_work_plan_items()[0]["status"] == "pending"

    monkeypatch.undo()

    # 2. If spawner raises after pre-claim, item rolls back cleanly to pending.
    async def _failing_spawner(**_kwargs: Any) -> dict[str, Any]:
        raise RuntimeError("runner spawn error")

    spawn_fail = await _call_tool(
        create_agent,
        {"name": "Worker", "task": "Run check", "work_item_ids": [wp_id]},
        coordinator=coordinator,
        agent_id="root",
        spawn_child_agent=_failing_spawner,
    )
    assert spawn_fail["success"] is False
    restored = get_work_plan_items()[0]
    assert restored["status"] == "pending"
    assert not restored["owner_agent_id"]

    # 3. At the moment spawner runs, disk already holds child_id as in_progress owner.
    observed_disk_owner: dict[str, Any] = {}

    async def _real_style_spawner(**kwargs: Any) -> dict[str, Any]:
        raw_disk = json.loads((isolated_work_plan / WORK_PLAN_FILENAME).read_text(encoding="utf-8"))
        observed_disk_owner.update(raw_disk[wp_id])
        cid = str(kwargs["child_id"])
        await coordinator.register(cid, "Worker", parent_id="root")
        return {"success": True, "agent_id": cid, "name": "Worker"}

    ok = await _call_tool(
        create_agent,
        {"name": "Worker", "task": "Run check", "work_item_ids": [wp_id]},
        coordinator=coordinator,
        agent_id="root",
        spawn_child_agent=_real_style_spawner,
    )
    assert ok["success"] is True
    assert observed_disk_owner["status"] == "in_progress"
    assert observed_disk_owner["owner_agent_id"] == ok["agent_id"]


@pytest.mark.asyncio
async def test_recovery_persist_failure_surfaces_errors_and_respawn_notifies_parent(
    isolated_work_plan: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    for idx in (1, 2, 3):
        await _call_tool(
            add_work_plan_item,
            {
                "title": f"Recovery item {idx}",
                "surface": f"/api/rec-{idx}",
                "objective": f"Test recovery {idx}",
                "source_evidence": f"Scope /api/rec-{idx}",
            },
        )
    wp_notify, wp_finish, wp_stop = [item["item_id"] for item in get_work_plan_items()]

    coordinator = AgentCoordinator()
    await coordinator.register("root", "Root Agent", parent_id=None)
    await coordinator.attach_runtime("root")
    for cid in ("c-notify", "c-finish", "c-stop", "c-respawn"):
        await coordinator.register(cid, f"Agent {cid}", parent_id="root")

    assign_work_items_to_agent(
        item_ids=[wp_notify], owner_agent_id="c-notify", owner_agent_name="Agent c-notify"
    )
    assign_work_items_to_agent(
        item_ids=[wp_finish], owner_agent_id="c-finish", owner_agent_name="Agent c-finish"
    )
    assign_work_items_to_agent(
        item_ids=[wp_stop], owner_agent_id="c-stop", owner_agent_name="Agent c-stop"
    )

    def _boom_persist(_staged: dict[str, dict[str, Any]]) -> None:
        raise OSError("disk full")

    monkeypatch.setattr(wp_tools, "_persist_storage_locked", _boom_persist)

    with pytest.raises(WorkPlanRecoveryError) as exc_info:
        recover_work_items_for_agent(
            agent_id="c-notify", agent_name="Agent c-notify", agent_status="failed"
        )
    assert [it["item_id"] for it in exc_info.value.items] == [wp_notify]

    await coordinator.set_status("c-notify", "failed", error="boom")
    await notify_parent_on_terminal(coordinator, "c-notify", "failed")

    finish_res = await _call_tool(
        agent_finish,
        {"result_summary": "stopped early", "success": True},
        coordinator=coordinator,
        agent_id="c-finish",
        parent_id="root",
    )
    assert finish_res["work_plan_recovery_failed"] is True
    assert finish_res["unrecovered_work_item_ids"] == [wp_finish]

    stop_res = await _call_tool(
        stop_agent,
        {"target_agent_id": "c-stop", "reason": "cancel"},
        coordinator=coordinator,
        agent_id="root",
    )
    assert stop_res["work_plan_recovery_failed"] is True
    assert stop_res["recovery_errors"][0]["item_ids"] == [wp_stop]

    mailbox_text = "\n".join(msg["content"] for msg in coordinator.runtimes["root"].mailbox)
    assert "[Work plan recovery FAILED]" in mailbox_text
    assert wp_notify in mailbox_text
    assert wp_finish in mailbox_text

    # Re-enable disk persistence and verify respawn failure sends parent notification.
    monkeypatch.undo()
    await _call_tool(
        add_work_plan_item,
        {
            "title": "Respawn tracked item",
            "surface": "/api/respawn",
            "objective": "Resume crash test",
            "source_evidence": "Scope /api/respawn",
        },
    )
    wp_respawn = get_work_plan_items()[-1]["item_id"]
    assign_work_items_to_agent(
        item_ids=[wp_respawn], owner_agent_id="c-respawn", owner_agent_name="Agent c-respawn"
    )
    await coordinator.set_status("c-respawn", "running")

    def _failing_factory(**_kwargs: Any) -> Any:
        raise RuntimeError("corrupt session")

    await respawn_subagents(
        coordinator=coordinator,
        factory=_failing_factory,
        agents_db_path=isolated_work_plan / "agents.db",
        sessions_to_close=[],
        run_config=cast("Any", object()),
        max_turns=5,
        interactive=False,
        parent_ctx={"agent_id": "root"},
        root_id="root",
    )
    assert coordinator.statuses["c-respawn"] == "crashed"
    respawn_item = next(it for it in get_work_plan_items() if it["item_id"] == wp_respawn)
    assert respawn_item["status"] == "needs_follow_up"
    updated_mailbox = "\n".join(msg["content"] for msg in coordinator.runtimes["root"].mailbox)
    assert "[Work plan recovery]" in updated_mailbox
    assert wp_respawn in updated_mailbox


@pytest.mark.asyncio
async def test_stopped_agent_cannot_overwrite_recovered_items_and_orphans_notify_items(
    isolated_work_plan: Path,
) -> None:
    del isolated_work_plan
    for idx in (1, 2):
        await _call_tool(
            add_work_plan_item,
            {
                "title": f"Guarded item {idx}",
                "surface": f"/api/guard-{idx}",
                "objective": f"Test guard {idx}",
                "source_evidence": f"Scope /api/guard-{idx}",
            },
        )
    wp_orphan, wp_quiet = [item["item_id"] for item in get_work_plan_items()]

    coordinator = AgentCoordinator()
    await coordinator.register("root", "Root Agent", parent_id=None)
    await coordinator.register("mid", "Middle Lead", parent_id="root")
    await coordinator.attach_runtime("root")
    await coordinator.attach_runtime("mid")
    await coordinator.register("grandchild", "Leaf Worker", parent_id="mid")
    await coordinator.register("quiet", "Quiet Worker", parent_id="root")

    assign_work_items_to_agent(
        item_ids=[wp_orphan], owner_agent_id="grandchild", owner_agent_name="Leaf Worker"
    )
    assign_work_items_to_agent(
        item_ids=[wp_quiet], owner_agent_id="quiet", owner_agent_name="Quiet Worker"
    )

    # Root stops an orphaned grandchild whose direct parent is "mid".
    stop_res = await _call_tool(
        stop_agent,
        {"target_agent_id": "grandchild", "reason": "handoff"},
        coordinator=coordinator,
        agent_id="root",
    )
    assert stop_res["recovered_work_item_ids"] == [wp_orphan]

    # Middle parent ("mid") must still receive the recovered item details.
    mid_mailbox = "\n".join(msg["content"] for msg in coordinator.runtimes["mid"].mailbox)
    assert "[Work plan recovery]" in mid_mailbox
    assert wp_orphan in mid_mailbox

    # Stopped leaf finishing an after_turn tool call cannot mark recovered item done.
    stale_update = await _call_tool(
        update_work_plan_item,
        {
            "item_id": wp_orphan,
            "status": "done",
            "reason": "Stale late turn update",
            "evidence_ref": "exchange:late",
        },
        coordinator=coordinator,
        agent_id="grandchild",
    )
    assert stale_update["success"] is False
    assert "stopped" in " ".join(stale_update["errors"])
    assert next(it for it in get_work_plan_items() if it["item_id"] == wp_orphan)["status"] == (
        "needs_follow_up"
    )

    # agent_finish(report_to_parent=False) falls back to terminal notice WITH recovered items.
    await _call_tool(
        agent_finish,
        {"result_summary": "exited quietly", "report_to_parent": False},
        coordinator=coordinator,
        agent_id="quiet",
        parent_id="root",
    )
    root_mailbox = "\n".join(msg["content"] for msg in coordinator.runtimes["root"].mailbox)
    assert "[Work plan recovery]" in root_mailbox
    assert wp_quiet in root_mailbox
