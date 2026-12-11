from __future__ import annotations

import asyncio
import types
from typing import Any

import pytest
from agents import ModelSettings

import pentesin.tools.notes.tools as notes_tools
import pentesin.tools.todo.tools as todo_tools
from pentesin.core import runner
from pentesin.core.agents import AgentCoordinator
from pentesin.core.hooks import BudgetExceededError
from pentesin.runtime import session_manager
from pentesin.tools.work_plan.tools import (
    WORK_PLAN_FILENAME,
    assign_work_items_to_agent,
    get_work_plan_items,
    seed_initial_work_plan,
)


def _wire_runner(monkeypatch: pytest.MonkeyPatch, tmp_path: Any) -> None:
    monkeypatch.setattr(runner, "run_dir_for", lambda _scan_id: tmp_path)
    monkeypatch.setattr(runner, "runtime_state_dir", lambda _run_dir: tmp_path)
    monkeypatch.setattr(runner, "setup_scan_logging", lambda _run_dir: lambda: None)
    monkeypatch.setattr(runner, "set_scan_id", lambda _scan_id: None)

    settings = _settings()
    monkeypatch.setattr(runner, "load_settings", lambda: settings)
    monkeypatch.setattr(runner, "configure_sdk_model_defaults", lambda _s: None)
    monkeypatch.setattr(runner, "uses_chat_completions_tool_schema", lambda _m, _s: False)
    monkeypatch.setattr(todo_tools, "hydrate_todos_from_disk", lambda _d: None)
    monkeypatch.setattr(notes_tools, "hydrate_notes_from_disk", lambda _d: None)

    async def _create_or_reuse(*_a: Any, **_k: Any) -> dict[str, Any]:
        return {"client": object(), "session": object(), "caido_client": None}

    async def _cleanup(*_a: Any, **_k: Any) -> None:
        return None

    monkeypatch.setattr(session_manager, "create_or_reuse", _create_or_reuse)
    monkeypatch.setattr(session_manager, "cleanup", _cleanup)
    monkeypatch.setattr(runner, "build_root_task", lambda _c: "task")
    monkeypatch.setattr(runner, "build_scope_context", lambda _c: "")
    monkeypatch.setattr(runner, "make_model_settings", lambda *_a, **_k: ModelSettings())
    monkeypatch.setattr(runner, "build_pentesin_agent", lambda **_k: object())
    monkeypatch.setattr(runner, "make_child_factory", lambda **_k: lambda **_kk: object())
    monkeypatch.setattr(runner, "open_agent_session", lambda _root_id, _db: object())


def _settings() -> Any:
    return types.SimpleNamespace(
        llm=types.SimpleNamespace(
            model="openai/gpt-4o",
            reasoning_effort="high",
            force_required_tool_choice=False,
            timeout=300,
            prompt_cache=True,
            extra_headers=None,
            extra_body=None,
        ),
        runtime=types.SimpleNamespace(max_context_images=3),
    )


@pytest.mark.asyncio
async def test_a_live_child_is_settled_before_sessions_close(
    monkeypatch: pytest.MonkeyPatch, tmp_path: Any
) -> None:
    _wire_runner(monkeypatch, tmp_path)
    coordinator = AgentCoordinator()
    child_started = asyncio.Event()
    child_task: dict[str, asyncio.Task[None]] = {}

    async def _root_finishes(**kwargs: Any) -> None:
        root_id = kwargs["agent_id"]

        async def _child_mid_turn() -> None:
            child_started.set()
            await asyncio.sleep(3600)

        await coordinator.register("child", "Child", parent_id=root_id)
        task = asyncio.create_task(_child_mid_turn())
        child_task["t"] = task
        await coordinator.attach_runtime("child", task=task)
        await child_started.wait()

    monkeypatch.setattr(runner, "run_agent_loop", _root_finishes)

    await runner.run_pentesin_scan(
        scan_config={"targets": [], "scan_mode": "deep"},
        scan_id="scan-test",
        image="img",
        coordinator=coordinator,
    )

    task = child_task["t"]
    assert task.done(), "the child task was left running past scan teardown"
    assert task.cancelled(), "the child was not cancelled cleanly on a finish"


@pytest.mark.parametrize(("root_status", "logged"), [("completed", False), ("stopped", True)])
@pytest.mark.asyncio
async def test_missing_finish_is_logged_only_when_root_did_not_complete(
    monkeypatch: pytest.MonkeyPatch,
    tmp_path: Any,
    caplog: pytest.LogCaptureFixture,
    root_status: str,
    logged: bool,
) -> None:
    _wire_runner(monkeypatch, tmp_path)
    monkeypatch.setattr(runner, "is_web_search_configured", lambda: False)
    coordinator = AgentCoordinator()

    async def _root_ends_with_text(**kwargs: Any) -> Any:
        await coordinator.set_status(kwargs["agent_id"], root_status)
        return types.SimpleNamespace(final_output="The review is complete.")

    monkeypatch.setattr(runner, "run_agent_loop", _root_ends_with_text)

    await runner.run_pentesin_scan(
        scan_config={"targets": [], "scan_mode": "deep"},
        scan_id="scan-test",
        image="img",
        coordinator=coordinator,
    )

    assert ("ended without calling finish_scan" in caplog.text) is logged
    assert caplog.text.count("Web search unavailable for this scan") == 1


@pytest.mark.asyncio
async def test_teardown_recovers_in_progress_items_unless_interrupted_for_resume(
    monkeypatch: pytest.MonkeyPatch, tmp_path: Any
) -> None:
    _wire_runner(monkeypatch, tmp_path)
    coordinator = AgentCoordinator()
    child_started = asyncio.Event()

    async def _budget_exit(**kwargs: Any) -> None:
        root_id = kwargs["agent_id"]
        created = seed_initial_work_plan(
            {
                "scan_mode": "deep",
                "targets": [{"original": "https://a.test", "type": "web_application"}],
                "user_instructions": "Focus on auth",
            }
        )
        wp_root, wp_child = created[0], created[1]
        assign_work_items_to_agent(
            item_ids=[wp_root], owner_agent_id=root_id, owner_agent_name="Root Agent"
        )

        async def _child_sleeping() -> None:
            child_started.set()
            await asyncio.sleep(3600)

        await coordinator.register("child", "Child", parent_id=root_id)
        assign_work_items_to_agent(
            item_ids=[wp_child], owner_agent_id="child", owner_agent_name="Child"
        )
        task = asyncio.create_task(_child_sleeping())
        await coordinator.attach_runtime("child", task=task)
        await child_started.wait()
        raise BudgetExceededError("budget exhausted")

    monkeypatch.setattr(runner, "run_agent_loop", _budget_exit)
    await runner.run_pentesin_scan(
        scan_config={"targets": [], "scan_mode": "deep"},
        scan_id="scan-budget",
        image="img",
        coordinator=coordinator,
    )

    assert coordinator.statuses["child"] == "stopped"
    items = get_work_plan_items()
    assert len(items) == 2
    assert all(item["status"] == "needs_follow_up" for item in items)
    assert all(not item["owner_agent_id"] for item in items)

    # Cancelled scan (--resume path) must preserve running state and in_progress ownership.
    resume_dir = tmp_path / "resume_dir"
    resume_dir.mkdir(parents=True, exist_ok=True)
    _wire_runner(monkeypatch, resume_dir)
    resume_coord = AgentCoordinator()
    resume_started = asyncio.Event()

    async def _interrupted(**kwargs: Any) -> None:
        root_id = kwargs["agent_id"]
        created = seed_initial_work_plan(
            {
                "scan_mode": "deep",
                "targets": [{"original": "https://b.test", "type": "web_application"}],
            }
        )

        async def _child_sleeping() -> None:
            resume_started.set()
            await asyncio.sleep(3600)

        await resume_coord.register("child-r", "Resume Child", parent_id=root_id)
        assign_work_items_to_agent(
            item_ids=[created[0]], owner_agent_id="child-r", owner_agent_name="Resume Child"
        )
        task = asyncio.create_task(_child_sleeping())
        await resume_coord.attach_runtime("child-r", task=task)
        await resume_started.wait()
        raise asyncio.CancelledError

    monkeypatch.setattr(runner, "run_agent_loop", _interrupted)
    with pytest.raises(asyncio.CancelledError):
        await runner.run_pentesin_scan(
            scan_config={"targets": [], "scan_mode": "deep"},
            scan_id="scan-interrupt",
            image="img",
            coordinator=resume_coord,
        )

    assert (resume_dir / WORK_PLAN_FILENAME).exists()
    preserved = get_work_plan_items()
    assert len(preserved) == 1
    assert preserved[0]["status"] == "in_progress"
    assert preserved[0]["owner_agent_id"] == "child-r"
