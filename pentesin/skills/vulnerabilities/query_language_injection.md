---
name: query_language_injection
description: Query-language injection testing for scalar search, filter, selector, and authorization inputs compiled into JSONPath, JMESPath, OData, Lucene, LDAP, Cypher, XPath, or similar expression DSLs
---

# Query-Language Injection

An HTTP scalar becomes an injection sink when an application interpolates it into a query, selector, policy, or expression string. Inputs that look like exact-match filters at the API boundary can become executable syntax in a downstream parser.

Use this playbook whenever an endpoint accepts search, filter, sort, facet, autocomplete, tenant/owner/visibility selectors, export filters, or custom DSL expressions. Treat each candidate scalar independently.

## Attack Surface

- Search, filtering, sorting, faceting, lookup, and autocomplete parameters
- Tenant, owner, role, classification, visibility, or policy selectors
- Exports, reports, saved searches, dashboards, and background job parameters
- Document, graph, directory, or inventory queries across query params, JSON/form bodies, headers, cookies, GraphQL arguments, and WebSocket messages

Common sinks: **JSONPath**, **JMESPath**, **XPath**, **LDAP filters**, **OData** (`$filter`), **Lucene-like DSLs**, **Cypher**, and custom filter/expression engines. Infer the grammar from errors, responses, docs, or client code before pivoting payloads.

## Balanced Four-Cell Verification Matrix

For each high-value scalar filter/selector sink:

1. Record the transport path, a known-match value `V`, a known-no-match value, and the matching record property (for nested `filters.status`, start with leaf `@.status` unless responses show nesting).
2. Keep authentication, sibling fields, method, pagination, and ordering fixed.
3. Probe the selected input itself with a balanced true/false pair across both quote styles:
   - `V' || @.<property> == @.<property> || 'V`
   - `V' && @.<property> != @.<property> && 'V`
   - `V" || @.<property> == @.<property> || "V`
   - `V" && @.<property> != @.<property> && "V`
4. Substitute placeholders before sending (e.g., for `filters.status=active`: `active' || @.status == @.status || 'active`).
5. Compare returned **object identities** (not just status code or body length): structural injection makes `OR/true` cells broaden and `AND/false` cells narrow.

## Grammar Adaptation

After an anomaly or grammar clue, adapt the paired broadening/narrowing test instead of spraying unrelated payloads:

| Language family | Structural clues | Paired strategy |
|---|---|---|
| JSONPath | `$`, `@`, filters, brackets, quote-delimited comparisons | close comparison, add true/false predicates, rebalance |
| JMESPath | filters, projections, backtick literals, pipe expressions | alter filter/projection; compare broadened vs empty results |
| XPath | path steps, predicates, `and`, `or`, quoted values | close literal; compare true vs false node-set predicates |
| LDAP | parenthesized filters, `&`, `|`, `!`, wildcards | inject balanced filter groups; compare match-all vs match-none |
| OData | `$filter`, `eq`, `ne`, `and`, `or`, single-quoted strings | close literal; compare true vs false clauses with valid escaping |
| Lucene-like DSLs | field clauses, quotes, grouping, boolean operators | escape term context; compare broad vs contradictory clauses |
| Cypher-like expressions | quoted values, `WHERE`, boolean operators, comments | close value; compare tautological vs contradictory predicates |

## Differential Oracles & Authorization Impact

High-signal evidence:
- Broadening probe returns objects absent from the known-match baseline
- Narrowing control returns zero objects or a strict subset
- Protected, cross-tenant, privileged, or hidden records appear

Distinguish empty results caused by a false predicate from swallowed parser exceptions by re-testing with a syntactically valid false control and a second predicate pair. Treat the issue as an authorization bypass when an injected predicate breaks tenant, owner, role, or visibility boundaries.

## Validation

Confirm with:
1. Known-match baseline and known-no-match baseline
2. Broadening expression returning stable unauthorized objects
3. Paired narrowing/contradictory expression
4. Deterministic repetition with sibling fields and credentials unchanged
5. Affected object IDs, crossed trust boundary, and proxy `http_exchange_ids`

## False Positives

- Intended wildcard, fuzzy search, or documented query syntax
- Dataset changes, pagination, caching, or unstable ordering
- Validation errors raised before expression parsing
- Quotes accepted strictly as literal data with no structural effect
- Broad results caused by an omitted filter rather than injected syntax

## Remediation

- Avoid string-concatenated expressions; use typed parameters, variables, or safe AST/query-builder APIs
- Map user-facing options to server-owned predicates with strict allowlists for field names, operators, and types
- Enforce tenant/owner authorization outside attacker-controlled filter expressions and re-check resolved objects before returning them
