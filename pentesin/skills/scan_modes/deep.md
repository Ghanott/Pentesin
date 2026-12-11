---
name: deep
description: Exhaustive black-box security assessment with full enumeration, deep parameter fuzzing, parser differentials, and exploit chaining
---

# Deep Testing Mode

Exhaustive black-box web and API assessment. Maximum attack-surface discovery, deep protocol/parser testing, and multi-step vulnerability chaining.

## Dynamic Work Plan Discipline (Deep Mode)

- Start by calling `list_work_plan` to read the initial scope-seeded work items (`origin="initial_scope"`).
- Keep the plan grounded in target facts: whenever recon or testing reveals concrete new surfaces (subdomains, endpoints, auth/session flows, upload/webhook handlers, hidden JS routes, API schemas), register focused follow-up work items with `add_work_plan_item(..., source_evidence=...)`.
- **Never populate generic vulnerability templates blindly.** Only add items justified by actual scope or observed target evidence.
- Keep **work plan** distinct from **coverage**: work plan tracks *work to execute* (`pending` / `in_progress` / `done` / `blocked` / `not_applicable` / `needs_follow_up`); `record_coverage` records the *security assessment conclusion* (`reported` / `no_issue_found` / `ruled_out` / `not_applicable` / `needs_follow_up`).
- Schedule work by passing `work_item_ids=[...]` to `create_agent`, monitor status via `view_agent_graph` and `list_work_plan`, and handle `[Work plan recovery]` notices whenever a subagent fails, stops, or completes without closing its item (review partial notes/coverage and reassign or close explicitly — never assume unfinished items are `done`).
- On every `update_work_plan_item` transition, record the responsible agent (`owner_agent_id`/`owner_agent_name`), clear `reason`, and evidence/ledger links (`evidence_ref`, `coverage_entry_id`, `finding_id`): `done` requires both `reason` and an evidence/coverage/finding ref; `blocked`, `not_applicable`, and `needs_follow_up` require `reason`.

## Phase 1: Exhaustive Reconnaissance & Discovery

- **Subdomain & Host Enumeration**: enumerate subdomains, virtual hosts, and open ports/services across the authorized scope
- **High-Signal Exposure & Schema Audit**: probe `/.env`, `/.git/HEAD`, `/swagger.json`, `/openapi.json`, `/v3/api-docs`, `/graphql`, `/actuator/*`, `/debug/*`, and extract hidden endpoints/keys from all client `.js` bundles and `*.js.map` files
- **Deep Content & Parameter Discovery**: run directory/route discovery (`ffuf`, `katana`), triage crawler logs with `triage_recon_data`, and mine hidden query/body/JSON parameters across GET/POST/PUT/PATCH/DELETE
- **Stack & Edge Fingerprinting**: map reverse proxies, CDN/WAF rules, caching layers, auth/session tokens, and role hierarchies

## Phase 2: Application & State Machine Modeling

Build a complete model of workflows and invariants:
- **User flows & state machines**: trace every transition (e.g., Created -> Verified -> Paid -> Fulfilled -> Refunded)
- **Trust boundaries**: identify gateway-to-microservice hops, internal APIs, webhook callbacks, and cross-tenant boundaries
- **Implicit assumptions**: identify client-side enforcement, hidden fields, unverified step tokens, and idempotency keys

## Phase 3: Comprehensive Vulnerability Testing

Decompose the target by component and vulnerability class, scaling subagents across discovered surfaces.

- **Injection & Execution**: SQLi (`sql_injection`), NoSQLi (`nosql_injection`), XSS (`xss`), SSTI (`ssti`), RCE/command injection (`rce`), XXE (`xxe`), argument injection (`argument_injection`), insecure deserialization (`insecure_deserialization`)
- **Authentication & Protocols**: JWT manipulation (`authentication_jwt`), OAuth/OIDC flow abuse (`oauth`), GraphQL introspection/batching/aliases (`graphql`), session fixation/reset poisoning, weak credentials (`weak_password_detection`)
- **Authorization & Isolation**: horizontal/vertical IDOR (`idor`), BFLA (`broken_function_level_authorization`), mass assignment (`mass_assignment`), HTTP method & content-type tampering
- **Parser, Framing & Edge Differentials**:
  - WAF evasion (`waf_bypass`): content-type switching, body padding, chunked transfer, NFKC unicode, double encoding
  - HTTP Parameter Pollution (`http_parameter_pollution`): gateway vs backend duplicate parameter precedence, array coercion, encoded delimiter injection (`%26`/`%23`)
  - Cross-component semantic drift (`semantic_confusion`) and HTTP request smuggling (`http_request_smuggling`)
- **Client & Browser Surfaces**: DOM XSS, postMessage/XS-Leaks (`browser_security`), prototype pollution (`prototype_pollution`), CORS exploitation, CSRF (`csrf`)
- **File, SSRF & Infrastructure**: upload polyglots/traversal (`insecure_file_uploads`, `path_traversal_lfi_rfi`), SSRF with cloud metadata/internal pivots (`ssrf`), subdomain takeover (`subdomain_takeover`), abandoned dependencies (`infrastructure_lifecycle`)
- **Business Logic & Concurrency**: single-packet / parallel race conditions (`race_conditions`), state skipping, currency/rounding arbitrage, quota/refund abuse (`business_logic`)
- **LLM / Agentic Surfaces (when present)**: load `llm_applications`, `llm_prompt_injection`, and `agentic_system_security`

## Phase 4: Persistent Evasion & Chaining

- Treat every low/medium primitive (info disclosure, open redirect, HPP, CORS, unauthenticated schema) as a pivot; invoke `suggest_exploit_chains` to query actionable Target B & C hypothesis candidates.
- When initial payloads fail or hit `403`/`406`, pivot representations (JSON <-> form <-> multipart, HPP splitting, alternate API versions `/api/v1` vs `/api/v2`).
- Validate end-to-end chains with working PoCs, combine them using `link_exploit_chain` to upgrade severity to High/Critical, attach proxy `http_exchange_ids`, and reconcile all surfaces in `record_coverage`.
