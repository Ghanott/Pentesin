"""Dynamic work plan ledger for deep-mode scans — mirrored to {state_dir}/work_plan.json.

The work plan tracks *what needs to be investigated* based on target scope and
observed evidence. It is intentionally separate from ``coverage.json``: work
items capture active/planned exploration tasks, while coverage records final
assessment conclusions for each surface and risk area.
"""

from __future__ import annotations

import asyncio
import json
import logging
import tempfile
import threading
import uuid
from datetime import UTC, datetime
from pathlib import Path
from typing import Any
from urllib.parse import urlsplit

from agents import RunContextWrapper, function_tool


logger = logging.getLogger(__name__)


class WorkPlanRecoveryError(RuntimeError):
    """Raised when unclosed ``in_progress`` work items fail to persist recovery."""

    def __init__(
        self,
        *,
        agent_id: str,
        items: list[dict[str, str]],
        cause: Exception,
    ) -> None:
        self.agent_id = agent_id
        self.items = items
        self.cause = cause
        ids = ", ".join(item["item_id"] for item in items)
        super().__init__(
            f"Failed to persist recovery to needs_follow_up for agent {agent_id} "
            f"(stuck in_progress: {ids}): {cause}"
        )


WORK_PLAN_FILENAME = "work_plan.json"
WORK_PLAN_SCHEMA_VERSION = 1

VALID_STATUSES: tuple[str, ...] = (
    "pending",
    "in_progress",
    "done",
    "blocked",
    "not_applicable",
    "needs_follow_up",
)
STATUS_ALIASES: dict[str, str] = {
    "belum_dikerjakan": "pending",
    "sedang_dikerjakan": "in_progress",
    "selesai": "done",
    "terhambat": "blocked",
    "tidak_berlaku": "not_applicable",
    "perlu_tindak_lanjut": "needs_follow_up",
}
STATUS_LABELS: dict[str, dict[str, str]] = {
    "pending": {"id": "Belum Dikerjakan", "en": "Pending"},
    "in_progress": {"id": "Sedang Dikerjakan", "en": "In Progress"},
    "done": {"id": "Selesai", "en": "Done"},
    "blocked": {"id": "Terhambat", "en": "Blocked"},
    "not_applicable": {"id": "Tidak Berlaku", "en": "Not Applicable"},
    "needs_follow_up": {"id": "Perlu Tindak Lanjut", "en": "Needs Follow-Up"},
}
_STATUSES_REQUIRING_REASON: frozenset[str] = frozenset(
    {"done", "blocked", "not_applicable", "needs_follow_up"}
)
OPEN_STATUSES: frozenset[str] = frozenset(
    {"pending", "in_progress", "blocked", "needs_follow_up"}
)
VALID_ORIGINS: tuple[str, ...] = ("initial_scope", "discovered", "follow_up")
VALID_PRIORITIES: tuple[str, ...] = ("high", "normal", "low")

_PRIORITY_RANK = {"high": 0, "normal": 1, "low": 2}
_WORK_PLAN_STORAGE: dict[str, dict[str, Any]] = {}
_WORK_PLAN_LOCK = threading.RLock()
_work_plan_path: Path | None = None
_ITEM_ID_GENERATION_ATTEMPTS = 1024


def _now_utc() -> str:
    return datetime.now(UTC).strftime("%Y-%m-%d %H:%M:%S UTC")


def _normalize_token(raw: str, valid: tuple[str, ...], field: str) -> tuple[str | None, str | None]:
    normalized = raw.strip().lower().replace("-", "_").replace(" ", "_")
    if field == "status" and normalized in STATUS_ALIASES:
        normalized = STATUS_ALIASES[normalized]
    if normalized not in valid:
        return None, f"Invalid {field}: {raw!r}. Must be one of: {list(valid)}"
    return normalized, None


def _caller_identity(ctx: RunContextWrapper) -> tuple[str | None, str | None]:
    """Return the (agent_id, agent_name) of the agent invoking this tool."""
    inner = ctx.context if isinstance(ctx.context, dict) else {}
    raw_agent_id = inner.get("agent_id")
    agent_id = raw_agent_id if isinstance(raw_agent_id, str) else None
    agent_name: str | None = None
    coordinator = inner.get("coordinator")
    if agent_id is not None and coordinator is not None:
        names = getattr(coordinator, "names", {})
        if isinstance(names, dict):
            raw_agent_name = names.get(agent_id)
            agent_name = raw_agent_name if isinstance(raw_agent_name, str) else None
    return agent_id, agent_name


def _generate_item_id(reserved: set[str] | None = None) -> str | None:
    """Allocate an unused short id. Callers must hold ``_WORK_PLAN_LOCK``."""
    taken = _WORK_PLAN_STORAGE.keys() | (reserved or set())
    for _ in range(_ITEM_ID_GENERATION_ATTEMPTS):
        item_id = f"wp_{uuid.uuid4().hex[:6]}"
        if item_id not in taken:
            return item_id
    return None


def _atomic_write_json(path: Path, payload: str) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    tmp_path: Path | None = None
    try:
        with tempfile.NamedTemporaryFile(
            mode="w",
            encoding="utf-8",
            dir=str(path.parent),
            prefix=f".{path.name}.",
            suffix=".tmp",
            delete=False,
        ) as tmp:
            tmp_path = Path(tmp.name)
            tmp.write(payload)
        tmp_path.replace(path)
    except Exception:
        if tmp_path is not None:
            tmp_path.unlink(missing_ok=True)
        raise


def _persist_storage_locked(storage: dict[str, dict[str, Any]]) -> None:
    """Mirror ``storage`` to disk atomically, raising if persistence fails."""
    path = _work_plan_path
    if path is None:
        return
    try:
        payload = json.dumps(storage, ensure_ascii=False, default=str)
        _atomic_write_json(path, payload)
    except Exception:
        logger.exception("work_plan persist to %s failed", path)
        raise


def hydrate_work_plan_from_disk(state_dir: Path) -> None:
    """Load persisted work plan state from ``{state_dir}/work_plan.json``."""
    global _work_plan_path  # noqa: PLW0603
    _work_plan_path = state_dir / WORK_PLAN_FILENAME
    with _WORK_PLAN_LOCK:
        _WORK_PLAN_STORAGE.clear()
        if not _work_plan_path.exists():
            return
        try:
            data = json.loads(_work_plan_path.read_text(encoding="utf-8"))
        except (OSError, json.JSONDecodeError):
            logger.exception(
                "work_plan.json at %s is unreadable; starting with empty work plan",
                _work_plan_path,
            )
            return
        if isinstance(data, dict) and isinstance(data.get("items"), list):
            for entry in data["items"]:
                if isinstance(entry, dict) and isinstance(entry.get("item_id"), str):
                    iid = entry["item_id"]
                    _WORK_PLAN_STORAGE[iid] = dict(entry)
        elif isinstance(data, dict):
            _WORK_PLAN_STORAGE.update(
                {
                    iid: dict(entry)
                    for iid, entry in data.items()
                    if isinstance(iid, str) and isinstance(entry, dict)
                }
            )
        logger.info(
            "work_plan hydrated from %s (%d item(s))",
            _work_plan_path,
            len(_WORK_PLAN_STORAGE),
        )


def get_work_plan_items() -> list[dict[str, Any]]:
    """Return every work plan item sorted by creation timestamp, then insertion order."""
    with _WORK_PLAN_LOCK:
        indexed = [
            (idx, {**entry, "item_id": iid})
            for idx, (iid, entry) in enumerate(_WORK_PLAN_STORAGE.items())
        ]
    indexed.sort(
        key=lambda pair: (
            str(pair[1].get("created_at", "")),
            _PRIORITY_RANK.get(str(pair[1].get("priority", "normal")), 9),
            pair[0],
        )
    )
    return [item for _, item in indexed]


def status_counts() -> dict[str, int]:
    """Count work plan items per canonical status."""
    counts: dict[str, int] = {}
    for item in get_work_plan_items():
        status = str(item.get("status", "pending")).lower()
        counts[status] = counts.get(status, 0) + 1
    return {status: counts[status] for status in VALID_STATUSES if status in counts}


def open_work_plan_items() -> list[dict[str, Any]]:
    """Return work plan items whose status is still open."""
    return [item for item in get_work_plan_items() if str(item.get("status", "")) in OPEN_STATUSES]


_ASSIGNABLE_STATUSES = frozenset({"pending", "blocked", "needs_follow_up"})


def _check_assignable_item(iid: str, existing: dict[str, Any] | None) -> str | None:
    if existing is None:
        return f"Unknown work_item_id: {iid}"
    previous_status = str(existing.get("status", "pending"))
    if previous_status == "in_progress":
        holder = (
            existing.get("owner_agent_name")
            or existing.get("owner_agent_id")
            or "another agent"
        )
        holder_id = existing.get("owner_agent_id") or "-"
        return (
            f"Work item {iid} is already in_progress (owned by '{holder}' ({holder_id})); "
            "recover or move it to needs_follow_up before reassigning"
        )
    if previous_status in {"done", "not_applicable"}:
        return f"Work item {iid} is already terminal ({previous_status})"
    if previous_status not in _ASSIGNABLE_STATUSES:
        return f"Work item {iid} cannot be assigned from status '{previous_status}'"
    return None


def assign_work_items_to_agent(
    *,
    item_ids: list[str],
    owner_agent_id: str,
    owner_agent_name: str,
    reason: str = "",
    caller_agent_id: str | None = None,
    caller_agent_name: str | None = None,
) -> dict[str, Any]:
    """Atomically claim assignable work items for a spawned subagent as ``in_progress``."""
    raw_items = list(item_ids)
    if any(not isinstance(iid, str) or not iid.strip() for iid in raw_items):
        return {
            "success": False,
            "assigned_ids": [],
            "assigned_items": [],
            "errors": ["work_item_ids must contain non-empty item id strings"],
        }
    cleaned = list(dict.fromkeys(iid.strip() for iid in raw_items))
    if not cleaned:
        return {"success": True, "assigned_ids": [], "assigned_items": [], "errors": []}

    with _WORK_PLAN_LOCK:
        staged = {iid: dict(entry) for iid, entry in _WORK_PLAN_STORAGE.items()}
        errors = [
            err
            for iid in cleaned
            if (err := _check_assignable_item(iid, staged.get(iid))) is not None
        ]
        if errors:
            return {
                "success": False,
                "assigned_ids": [],
                "assigned_items": [],
                "errors": errors,
            }

        now = _now_utc()
        assign_reason = (
            reason.strip() or f"Assigned to subagent '{owner_agent_name}' ({owner_agent_id})"
        )
        updated_by = caller_agent_name or caller_agent_id or "coordinator"
        pre_snapshots: dict[str, dict[str, Any]] = {}
        assigned_items: list[dict[str, str]] = []

        for iid in cleaned:
            existing = staged[iid]
            pre_snapshots[iid] = dict(existing)
            updated = dict(existing)
            raw_hist = updated.get("history")
            history = list(raw_hist) if isinstance(raw_hist, list) else []
            history.append(
                {
                    "from_status": str(existing.get("status", "pending")),
                    "to_status": "in_progress",
                    "reason": assign_reason,
                    "owner_agent_name": owner_agent_name,
                    "updated_by": updated_by,
                    "timestamp": now,
                }
            )
            updated["history"] = history
            updated["status"] = "in_progress"
            updated["owner_agent_id"] = owner_agent_id
            updated["owner_agent_name"] = owner_agent_name
            updated["reason"] = assign_reason
            updated["updated_at"] = now
            staged[iid] = updated
            assigned_items.append(
                {
                    "item_id": iid,
                    "surface": str(updated.get("surface", "")),
                    "title": str(updated.get("title", "")),
                }
            )

        try:
            _persist_storage_locked(staged)
        except (OSError, TypeError, ValueError) as exc:
            return {
                "success": False,
                "assigned_ids": [],
                "assigned_items": [],
                "errors": [f"Failed to persist work item assignment: {exc}"],
            }
        for iid in cleaned:
            _WORK_PLAN_STORAGE[iid] = staged[iid]

    return {
        "success": True,
        "assigned_ids": cleaned,
        "assigned_items": assigned_items,
        "errors": [],
        "snapshots": pre_snapshots,
    }


def reconcile_spawned_work_items(
    *,
    item_ids: list[str],
    expected_owner_id: str,
    actual_owner_id: str | None,
    actual_owner_name: str,
    rollback_snapshots: dict[str, dict[str, Any]],
) -> dict[str, Any]:
    """Finalize pre-claimed items with ``actual_owner_id``, or roll back on spawn failure."""
    if not item_ids or actual_owner_id == expected_owner_id:
        return {"success": True}

    with _WORK_PLAN_LOCK:
        staged = {iid: dict(entry) for iid, entry in _WORK_PLAN_STORAGE.items()}
        now = _now_utc()
        changed: list[str] = []
        for iid in item_ids:
            current = staged.get(iid)
            if current is None or current.get("owner_agent_id") != expected_owner_id:
                continue
            if actual_owner_id is None:
                snap = rollback_snapshots.get(iid)
                if snap is not None:
                    staged[iid] = dict(snap)
                    changed.append(iid)
            else:
                updated = dict(current)
                updated["owner_agent_id"] = actual_owner_id
                updated["owner_agent_name"] = actual_owner_name
                updated["reason"] = (
                    f"Assigned to subagent '{actual_owner_name}' ({actual_owner_id})"
                )
                updated["updated_at"] = now
                staged[iid] = updated
                changed.append(iid)

        if not changed:
            return {"success": True}

        try:
            _persist_storage_locked(staged)
        except (OSError, TypeError, ValueError) as exc:
            return {
                "success": False,
                "error": f"Failed to persist work item spawn reconciliation: {exc}",
            }
        for iid in changed:
            _WORK_PLAN_STORAGE[iid] = staged[iid]

    return {"success": True}


def recover_work_items_for_agent(
    *,
    agent_id: str,
    agent_name: str | None = None,
    agent_status: str,
    detail: str = "",
) -> list[dict[str, str]]:
    """Move unclosed ``in_progress`` work items owned by a terminated agent to ``needs_follow_up``.

    Guarantees a failed, crashed, stopped, or carelessly completed subagent
    never leaves its work items silently marked ``done`` or orphaned as
    ``in_progress``.
    """
    if not agent_id:
        return []

    label = agent_name or agent_id
    reason_suffix = f": {' '.join(detail.split())[:220]}" if detail and detail.strip() else ""
    if agent_status == "completed":
        recovery_reason = (
            f"Subagent '{label}' ({agent_id}) ended without closing this item; "
            f"review outputs and coverage before marking done{reason_suffix}"
        )
    else:
        recovery_reason = (
            f"Subagent '{label}' ({agent_id}) terminated with status '{agent_status}'"
            f"{reason_suffix}; review saved work or reassign"
        )

    recovered: list[dict[str, str]] = []
    with _WORK_PLAN_LOCK:
        staged = {iid: dict(entry) for iid, entry in _WORK_PLAN_STORAGE.items()}
        now = _now_utc()
        for iid, existing in staged.items():
            if existing.get("owner_agent_id") != agent_id:
                continue
            if str(existing.get("status", "")) != "in_progress":
                continue
            updated = dict(existing)
            raw_hist = updated.get("history")
            history = list(raw_hist) if isinstance(raw_hist, list) else []
            history.append(
                {
                    "from_status": "in_progress",
                    "to_status": "needs_follow_up",
                    "reason": recovery_reason,
                    "owner_agent_name": agent_name or agent_id,
                    "updated_by": "system.recovery",
                    "timestamp": now,
                }
            )
            updated["history"] = history
            updated["status"] = "needs_follow_up"
            updated["last_owner_agent_id"] = agent_id
            updated["last_owner_agent_name"] = label
            updated["owner_agent_id"] = None
            updated["owner_agent_name"] = None
            updated["reason"] = recovery_reason
            updated["updated_at"] = now
            staged[iid] = updated
            recovered.append(
                {
                    "item_id": iid,
                    "title": str(updated.get("title", "")),
                    "surface": str(updated.get("surface", "")),
                    "reason": recovery_reason,
                }
            )

        if not recovered:
            return []

        try:
            _persist_storage_locked(staged)
        except (OSError, TypeError, ValueError) as exc:
            logger.exception("failed to persist recovered work items for agent %s", agent_id)
            raise WorkPlanRecoveryError(agent_id=agent_id, items=recovered, cause=exc) from exc

        for item in recovered:
            _WORK_PLAN_STORAGE[item["item_id"]] = staged[item["item_id"]]

    logger.info(
        "Recovered %d work plan item(s) for agent %s (%s) -> needs_follow_up",
        len(recovered),
        agent_id,
        agent_status,
    )
    return recovered


def build_work_plan_document(run_record: dict[str, Any]) -> dict[str, Any]:
    """Build the client/run artifact view of the dynamic work plan."""
    items = get_work_plan_items()
    counts = status_counts()
    open_count = sum(counts.get(status, 0) for status in OPEN_STATUSES)
    return {
        "schema_version": WORK_PLAN_SCHEMA_VERSION,
        "ledger_role": "work_plan",
        "ledger_purpose": (
            "Tracks dynamic investigation tasks and ownership; separate from coverage.json, "
            "which records final security assessment conclusions."
        ),
        "generated_at": _now_utc(),
        "run_id": run_record.get("run_id"),
        "run_name": run_record.get("run_name"),
        "scan_mode": run_record.get("scan_mode"),
        "status_labels": STATUS_LABELS,
        "summary": {
            "total": len(items),
            "open": open_count,
            "by_status": counts,
        },
        "items": items,
    }


def write_work_plan(run_dir: Path, document: dict[str, Any]) -> Path:
    """Persist ``work_plan.json`` into ``run_dir`` and return its path."""
    path = run_dir / WORK_PLAN_FILENAME
    _atomic_write_json(path, json.dumps(document, ensure_ascii=False, indent=2, default=str))
    logger.info(
        "Saved work plan artifact to: %s (%d item(s), %d open)",
        path,
        document.get("summary", {}).get("total", 0),
        document.get("summary", {}).get("open", 0),
    )
    return path


def _find_duplicate_locked(surface: str, title: str) -> tuple[str, dict[str, Any]] | None:
    """Locate an existing non-closed or identical surface+title item under lock."""
    target_surface = surface.strip().lower()
    target_title = title.strip().lower()
    for item_id, item in _WORK_PLAN_STORAGE.items():
        existing_surface = str(item.get("surface", "")).strip().lower()
        existing_title = str(item.get("title", "")).strip().lower()
        if existing_surface == target_surface and existing_title == target_title:
            return item_id, dict(item)
    return None


def _build_work_item_entry(
    *,
    title: str,
    surface: str,
    objective: str,
    source_evidence: str,
    priority: str,
    origin: str,
    discovered_by_id: str | None,
    discovered_by_name: str | None,
    now: str | None = None,
) -> dict[str, Any]:
    timestamp = now or _now_utc()
    entry: dict[str, Any] = {
        "title": title.strip(),
        "surface": surface.strip(),
        "objective": objective.strip(),
        "source_evidence": source_evidence.strip(),
        "origin": origin,
        "priority": priority,
        "status": "pending",
        "discovered_by": discovered_by_name or discovered_by_id or "agent",
        "owner_agent_id": None,
        "owner_agent_name": None,
        "reason": "",
        "evidence_refs": [],
        "coverage_entry_ids": [],
        "finding_ids": [],
        "history": [],
        "created_at": timestamp,
        "updated_at": timestamp,
    }
    if discovered_by_id:
        entry["discovered_by_agent_id"] = discovered_by_id
    return entry


def _add_item_impl(
    *,
    title: str,
    surface: str,
    objective: str,
    source_evidence: str,
    priority: str,
    origin: str,
    discovered_by_id: str | None,
    discovered_by_name: str | None,
) -> dict[str, Any]:
    errors: list[str] = []
    if not title.strip():
        errors.append("title cannot be empty")
    if not surface.strip():
        errors.append("surface cannot be empty - specify host, endpoint, flow, or component")
    if not objective.strip():
        errors.append("objective cannot be empty")
    if not source_evidence.strip():
        errors.append(
            "source_evidence is required - cite scope or observed evidence justifying this item"
        )

    norm_priority, prio_err = _normalize_token(priority, VALID_PRIORITIES, "priority")
    if prio_err:
        errors.append(prio_err)
    norm_origin, origin_err = _normalize_token(origin, VALID_ORIGINS, "origin")
    if origin_err:
        errors.append(origin_err)

    if errors or norm_priority is None or norm_origin is None:
        return {"success": False, "error": "Validation failed", "errors": errors}

    entry = _build_work_item_entry(
        title=title,
        surface=surface,
        objective=objective,
        source_evidence=source_evidence,
        priority=norm_priority,
        origin=norm_origin,
        discovered_by_id=discovered_by_id,
        discovered_by_name=discovered_by_name,
    )

    with _WORK_PLAN_LOCK:
        duplicate = _find_duplicate_locked(surface, title)
        if duplicate is not None:
            existing_id, existing = duplicate
            return {
                "success": True,
                "already_exists": True,
                "item_id": existing_id,
                "status": existing.get("status", "pending"),
                "message": (
                    f"Work item {existing_id} already exists for surface '{surface.strip()}'."
                ),
            }
        item_id = _generate_item_id()
        if item_id is None:
            return {"success": False, "error": "Could not allocate a work item id"}
        staged = {**_WORK_PLAN_STORAGE, item_id: entry}
        try:
            _persist_storage_locked(staged)
        except (OSError, TypeError, ValueError) as exc:
            return {"success": False, "error": f"Failed to persist work plan: {exc}"}
        _WORK_PLAN_STORAGE[item_id] = entry

    logger.info(
        "Work plan item added: id=%s origin=%s surface=%s",
        item_id,
        norm_origin,
        entry["surface"],
    )
    return {
        "success": True,
        "already_exists": False,
        "item_id": item_id,
        "status": "pending",
        "message": f"Added work item {item_id} for '{entry['surface']}'",
    }


def _append_unique_ref(existing: dict[str, Any], field: str, value: str | None) -> list[str]:
    raw_list = existing.get(field)
    ref_list = list(raw_list) if isinstance(raw_list, list) else []
    cleaned = (value or "").strip()
    if cleaned and cleaned not in ref_list:
        ref_list.append(cleaned)
    return ref_list


def _resolve_owner_fields(
    existing: dict[str, Any],
    *,
    normalized_status: str | None,
    owner_agent_id: str | None,
    owner_agent_name: str | None,
    caller_agent_id: str | None,
    caller_agent_name: str | None,
) -> tuple[str | None, str | None]:
    next_owner_id: str | None = (
        owner_agent_id.strip() or None
        if owner_agent_id is not None
        else existing.get("owner_agent_id")
    )
    next_owner_name: str | None = (
        owner_agent_name.strip() or None
        if owner_agent_name is not None
        else existing.get("owner_agent_name")
    )
    if (
        normalized_status == "in_progress"
        and owner_agent_id is None
        and owner_agent_name is None
        and next_owner_id is None
        and next_owner_name is None
    ):
        if caller_agent_id:
            next_owner_id = caller_agent_id
        if caller_agent_name:
            next_owner_name = caller_agent_name
    return next_owner_id, next_owner_name


def _validate_transition(
    existing: dict[str, Any],
    *,
    normalized_status: str | None,
    next_reason: str,
    next_owner_id: str | None,
    next_owner_name: str | None,
    caller_agent_id: str | None,
    caller_is_root: bool,
    caller_status: str | None,
    next_refs: list[str],
    next_cov_ids: list[str],
    next_finding_ids: list[str],
) -> list[str]:
    errors: list[str] = []
    if not caller_is_root and caller_status in {"stopped", "failed", "crashed"}:
        errors.append(
            f"Agent '{caller_agent_id}' is '{caller_status}' and cannot update work plan items"
        )
        return errors
    previous_status = str(existing.get("status", "pending"))
    prev_owner_id = existing.get("owner_agent_id")
    prev_owner_name = existing.get("owner_agent_name")
    owner_changed = next_owner_id != prev_owner_id or next_owner_name != prev_owner_name
    if previous_status == "in_progress" and not (
        caller_is_root or (caller_agent_id is not None and caller_agent_id == prev_owner_id)
    ):
        errors.append("Only the active owner or root agent may update an in_progress work item")
    if (
        previous_status == "in_progress"
        and normalized_status in (None, "in_progress")
        and owner_changed
    ):
        holder = prev_owner_name or prev_owner_id or "another agent"
        errors.append(
            f"Work item is already in_progress under '{holder}'; "
            "move it to needs_follow_up or recover the active owner before reassigning"
        )
    if normalized_status is None:
        return errors
    if normalized_status == "in_progress" and not (next_owner_id or next_owner_name):
        errors.append(
            "in_progress requires an assigned owner_agent_id or owner_agent_name"
        )
    if normalized_status in _STATUSES_REQUIRING_REASON and not next_reason:
        errors.append(
            f"reason is required when setting status to '{normalized_status}'"
        )
    if normalized_status == "done" and not (next_refs or next_cov_ids or next_finding_ids):
        errors.append(
            "done requires at least one evidence reference (evidence_ref, "
            "coverage_entry_id, or finding_id)"
        )
    return errors


def _update_item_impl(
    *,
    item_id: str,
    status: str | None,
    reason: str,
    owner_agent_id: str | None,
    owner_agent_name: str | None,
    evidence_ref: str,
    coverage_entry_id: str | None,
    finding_id: str | None,
    caller_agent_id: str | None,
    caller_agent_name: str | None,
    caller_is_root: bool,
    caller_status: str | None = None,
) -> dict[str, Any]:
    key = (item_id or "").strip()
    if not key:
        return {"success": False, "error": "item_id cannot be empty"}

    normalized_status: str | None = None
    if status is not None and status.strip():
        normalized_status, err = _normalize_token(status, VALID_STATUSES, "status")
        if err:
            return {"success": False, "error": "Validation failed", "errors": [err]}

    with _WORK_PLAN_LOCK:
        existing = _WORK_PLAN_STORAGE.get(key)
        if existing is None:
            return {
                "success": False,
                "error": (
                    f"No work plan item {item_id!r}. "
                    "Call list_work_plan to inspect available items."
                ),
            }

        previous_status = str(existing.get("status", "pending"))
        next_owner_id, next_owner_name = _resolve_owner_fields(
            existing,
            normalized_status=normalized_status,
            owner_agent_id=owner_agent_id,
            owner_agent_name=owner_agent_name,
            caller_agent_id=caller_agent_id,
            caller_agent_name=caller_agent_name,
        )
        next_reason = reason.strip() if reason.strip() else str(existing.get("reason", "")).strip()
        next_refs = _append_unique_ref(existing, "evidence_refs", evidence_ref)
        next_cov_ids = _append_unique_ref(existing, "coverage_entry_ids", coverage_entry_id)
        next_finding_ids = _append_unique_ref(existing, "finding_ids", finding_id)

        errors = _validate_transition(
            existing,
            normalized_status=normalized_status,
            next_reason=next_reason,
            next_owner_id=next_owner_id,
            next_owner_name=next_owner_name,
            caller_agent_id=caller_agent_id,
            caller_is_root=caller_is_root,
            caller_status=caller_status,
            next_refs=next_refs,
            next_cov_ids=next_cov_ids,
            next_finding_ids=next_finding_ids,
        )
        if errors:
            return {"success": False, "error": "Validation failed", "errors": errors}

        now = _now_utc()
        updated = dict(existing)
        owner_changed = (
            next_owner_id != existing.get("owner_agent_id")
            or next_owner_name != existing.get("owner_agent_name")
        )
        status_changed = normalized_status is not None and normalized_status != previous_status
        if status_changed or owner_changed:
            effective_status = (
                normalized_status if normalized_status is not None else previous_status
            )
            raw_hist = existing.get("history")
            history = list(raw_hist) if isinstance(raw_hist, list) else []
            history.append(
                {
                    "from_status": previous_status,
                    "to_status": effective_status,
                    "reason": next_reason or "Owner updated",
                    "owner_agent_name": next_owner_name or next_owner_id,
                    "updated_by": caller_agent_name or caller_agent_id or "agent",
                    "timestamp": now,
                }
            )
            updated["history"] = history
            updated["status"] = effective_status

        updated["owner_agent_id"] = next_owner_id
        updated["owner_agent_name"] = next_owner_name
        updated["reason"] = next_reason
        updated["evidence_refs"] = next_refs
        updated["coverage_entry_ids"] = next_cov_ids
        updated["finding_ids"] = next_finding_ids
        updated["updated_at"] = now

        staged = {**_WORK_PLAN_STORAGE, key: updated}
        try:
            _persist_storage_locked(staged)
        except (OSError, TypeError, ValueError) as exc:
            return {"success": False, "error": f"Failed to persist work plan: {exc}"}
        _WORK_PLAN_STORAGE[key] = updated
        new_status = str(updated.get("status", previous_status))

    response: dict[str, Any] = {
        "success": True,
        "item_id": key,
        "previous_status": previous_status,
        "status": new_status,
        "status_label": STATUS_LABELS.get(new_status, {}).get("en", new_status),
        "owner_agent_name": next_owner_name,
        "evidence_refs": next_refs,
        "coverage_entry_ids": next_cov_ids,
        "finding_ids": next_finding_ids,
        "message": f"Work item {key} updated ({previous_status} -> {new_status}).",
    }
    if new_status == "done" and not next_cov_ids:
        response["coverage_reminder"] = (
            "Work plan tracks execution only; remember to record the verification outcome "
            "separately in coverage via record_coverage or update_coverage."
        )
    return response


def _extract_credential_labels(raw_credentials: Any) -> list[str]:
    if not isinstance(raw_credentials, list):
        return []
    labels: list[str] = []
    for idx, entry in enumerate(raw_credentials, start=1):
        label: str | None = None
        if isinstance(entry, dict):
            raw_label = entry.get("label") or entry.get("name") or entry.get("role")
            if isinstance(raw_label, str) and raw_label.strip():
                label = raw_label.strip()
        elif isinstance(entry, str) and entry.strip():
            head = entry.split("=", 1)[0].strip()
            if head and len(head) <= 64 and " " not in head:
                label = head
        labels.append(label or f"account_{idx}")
    return labels


def _collect_initial_entries(scan_config: dict[str, Any]) -> list[dict[str, Any]]:
    now = _now_utc()
    entries: list[dict[str, Any]] = []

    targets = scan_config.get("targets") or []
    if isinstance(targets, list):
        for target in targets:
            if not isinstance(target, dict):
                continue
            target_label = str(
                target.get("original") or target.get("target") or target.get("url") or ""
            ).strip()
            if not target_label:
                continue
            if "://" in target_label or target_label.startswith("//"):
                try:
                    url = urlsplit(target_label)
                    target_label = url._replace(
                        netloc=url.netloc.rsplit("@", 1)[-1], query="", fragment=""
                    ).geturl()
                except ValueError:
                    target_label = "[invalid scope URL]"
            target_type = str(target.get("type") or "target").strip()
            entries.append(
                _build_work_item_entry(
                    title=f"Map initial attack surface and architecture for {target_label}",
                    surface=target_label,
                    objective=(
                        "Enumerate reachable endpoints, tech stack, trust boundaries, and "
                        f"state flows on {target_label}, and expand the plan with "
                        "evidence-backed items."
                    ),
                    source_evidence=f"Initial scan scope target ({target_type}): {target_label}",
                    priority="high",
                    origin="initial_scope",
                    discovered_by_id="system",
                    discovered_by_name="System Scope Seeder",
                    now=now,
                )
            )

    instruction = str(scan_config.get("user_instructions") or "").strip()
    if instruction:
        entries.append(
            _build_work_item_entry(
                title="Apply operator instructions and target focus constraints",
                surface="scan_instruction",
                objective="Follow the operator instructions supplied in the scan configuration.",
                source_evidence="User scan instruction supplied in run configuration",
                priority="high",
                origin="initial_scope",
                discovered_by_id="system",
                discovered_by_name="System Scope Seeder",
                now=now,
            )
        )

    cred_labels = _extract_credential_labels(scan_config.get("auth_credentials"))
    if cred_labels:
        labels_str = ", ".join(cred_labels)
        entries.append(
            _build_work_item_entry(
                title=f"Verify authenticated sessions and role boundaries ({labels_str})",
                surface="auth_sessions",
                objective=(
                    f"Validate supplied session/credential label(s) [{labels_str}] against live "
                    "auth endpoints and seed concrete authorization/flow tests from roles."
                ),
                source_evidence=(
                    f"{len(cred_labels)} credential entry/entries supplied in scan configuration"
                ),
                priority="high",
                origin="initial_scope",
                discovered_by_id="system",
                discovered_by_name="System Scope Seeder",
                now=now,
            )
        )

    return entries


def seed_initial_work_plan(scan_config: dict[str, Any]) -> list[str]:
    """Atomically create and persist initial scope work items for a fresh ``deep`` scan.

    Only uses information explicitly present in ``scan_config`` (targets, user
    instructions, and supplied credential labels). Never pre-populates generic
    vulnerability checklists. Persists the whole initial batch in one atomic
    write so an error cannot leave a partial/silent plan; raises
    ``RuntimeError`` if persistence fails.
    """
    mode = str(scan_config.get("scan_mode") or "deep").strip().lower()
    if mode != "deep":
        return []

    raw_entries = _collect_initial_entries(scan_config)
    if not raw_entries:
        return []

    with _WORK_PLAN_LOCK:
        if _WORK_PLAN_STORAGE:
            return []

        batch: dict[str, dict[str, Any]] = {}
        created_ids: list[str] = []
        seen_keys: set[tuple[str, str]] = set()
        for entry in raw_entries:
            dedupe_key = (entry["surface"].lower(), entry["title"].lower())
            if dedupe_key in seen_keys:
                continue
            seen_keys.add(dedupe_key)
            item_id = _generate_item_id(reserved=set(batch))
            if item_id is None:
                msg = "Initial work plan seeding failed: could not allocate work item id"
                raise RuntimeError(msg)
            batch[item_id] = entry
            created_ids.append(item_id)

        try:
            _persist_storage_locked(batch)
        except (OSError, TypeError, ValueError) as exc:
            msg = f"Initial work plan seeding failed: could not persist work plan ({exc})"
            raise RuntimeError(msg) from exc

        _WORK_PLAN_STORAGE.update(batch)

    return created_ids


@function_tool(timeout=30)
async def add_work_plan_item(
    ctx: RunContextWrapper,
    title: str,
    surface: str,
    objective: str,
    source_evidence: str,
    priority: str = "normal",
    origin: str = "discovered",
) -> str:
    """Add an evidence-backed work item to the shared deep-scan work plan.

    Use this whenever reconnaissance, crawling, error responses, or testing
    reveal a concrete new surface, endpoint, parameter flow, role boundary, or
    pivot target that deserves dedicated investigation. Never bulk-add generic
    vulnerability template checklists without citing target evidence.

    Args:
        title: Concise actionable work item title (e.g. "Test role isolation on /api/v1/admin").
        surface: Specific host, route, endpoint, workflow, or component observed in target.
        objective: What the assigned agent should test or verify and why it matters.
        source_evidence: Concrete observed fact or scope reference justifying this item.
        priority: Priority level — one of ``high``, ``normal``, or ``low``.
        origin: Provenance — ``discovered`` (default), ``follow_up``, or ``initial_scope``.
    """
    agent_id, agent_name = _caller_identity(ctx)
    result = await asyncio.to_thread(
        _add_item_impl,
        title=title,
        surface=surface,
        objective=objective,
        source_evidence=source_evidence,
        priority=priority,
        origin=origin,
        discovered_by_id=agent_id,
        discovered_by_name=agent_name,
    )
    return json.dumps(result, ensure_ascii=False, default=str)


@function_tool(timeout=30)
async def update_work_plan_item(  # noqa: PLR0917
    ctx: RunContextWrapper,
    item_id: str,
    status: str | None = None,
    reason: str = "",
    owner_agent_id: str | None = None,
    owner_agent_name: str | None = None,
    evidence_ref: str = "",
    coverage_entry_id: str | None = None,
    finding_id: str | None = None,
) -> str:
    """Update status, assignee, reason, or evidence links of a work plan item.

    Work plan status tracks execution state separately from ``record_coverage``
    (which tracks security verification conclusions). Closing an item as
    ``done`` requires both ``reason`` and at least one evidence reference
    (``evidence_ref``, ``coverage_entry_id``, or ``finding_id``); ``blocked``,
    ``not_applicable``, and ``needs_follow_up`` require ``reason``.

    Args:
        item_id: Identifier of the work item (from ``list_work_plan`` or ``add_work_plan_item``).
        status: Optional new status — ``pending``, ``in_progress``, ``done``, ``blocked``,
            ``not_applicable``, or ``needs_follow_up`` (Indonesian aliases accepted).
        reason: Explanation for status transition, blocker, scope exclusion, or handoff.
        owner_agent_id: Optional id of the agent responsible for executing this item.
        owner_agent_name: Optional human-readable name of the responsible agent.
        evidence_ref: Optional command output, artifact, exchange, or note reference.
        coverage_entry_id: Optional id of the related entry in ``coverage.json``.
        finding_id: Optional id of a confirmed vulnerability report filed for this item.
    """
    caller_id, caller_name = _caller_identity(ctx)
    inner = ctx.context if isinstance(ctx.context, dict) else {}
    coordinator = inner.get("coordinator")
    parents = getattr(coordinator, "parent_of", {})
    statuses = getattr(coordinator, "statuses", {})
    caller_is_root = (
        caller_id is not None
        and isinstance(parents, dict)
        and caller_id in parents
        and parents[caller_id] is None
    )
    raw_status = (
        statuses.get(caller_id) if (caller_id is not None and isinstance(statuses, dict)) else None
    )
    caller_status = str(raw_status) if raw_status is not None else None
    result = await asyncio.to_thread(
        _update_item_impl,
        item_id=item_id,
        status=status,
        reason=reason,
        owner_agent_id=owner_agent_id,
        owner_agent_name=owner_agent_name,
        evidence_ref=evidence_ref,
        coverage_entry_id=coverage_entry_id,
        finding_id=finding_id,
        caller_agent_id=caller_id,
        caller_agent_name=caller_name,
        caller_is_root=caller_is_root,
        caller_status=caller_status,
    )
    return json.dumps(result, ensure_ascii=False, default=str)


@function_tool(timeout=30)
async def list_work_plan(
    ctx: RunContextWrapper,
    status: str | None = None,
    surface: str | None = None,
    owner_agent_id: str | None = None,
) -> str:
    """List items from the shared deep-scan work plan and current status counts.

    Root agents should inspect this at scan start to read the initial scope
    plan, track open items during scheduling, and expand it as new surfaces are
    discovered.

    Args:
        status: Optional status filter — ``pending``, ``in_progress``, ``done``,
            ``blocked``, ``not_applicable``, or ``needs_follow_up``.
        surface: Optional case-insensitive substring filter against item ``surface``.
        owner_agent_id: Optional agent id filter for items assigned to a specific agent.
    """
    _ = ctx
    norm_status: str | None = None
    if status is not None and status.strip():
        norm_status, err = _normalize_token(status, VALID_STATUSES, "status")
        if err:
            return json.dumps({"success": False, "error": err}, ensure_ascii=False)

    surface_needle = (
        surface.strip().lower() if isinstance(surface, str) and surface.strip() else None
    )
    owner_needle = (
        owner_agent_id.strip()
        if isinstance(owner_agent_id, str) and owner_agent_id.strip()
        else None
    )

    items = get_work_plan_items()
    filtered: list[dict[str, Any]] = []
    for item in items:
        if norm_status and item.get("status") != norm_status:
            continue
        if surface_needle and surface_needle not in str(item.get("surface", "")).lower():
            continue
        if owner_needle and item.get("owner_agent_id") != owner_needle:
            continue
        filtered.append(item)

    counts = status_counts()
    open_count = sum(counts.get(s, 0) for s in OPEN_STATUSES)
    return json.dumps(
        {
            "success": True,
            "items": filtered,
            "filtered_count": len(filtered),
            "total_count": len(items),
            "open_count": open_count,
            "status_counts": counts,
        },
        ensure_ascii=False,
        default=str,
    )
