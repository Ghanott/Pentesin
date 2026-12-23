---
name: security_misconfiguration
description: OWASP-aligned security misconfiguration testing covering Top 10:2025 A02, API8:2023, and WSTG-CONF-01..13 (network/platform hardening, headers, CSP, HSTS, CORS, cookies, TLS, HTTP methods, backups, admin surfaces, cloud storage, DNS/email hygiene, and verbose errors)
---

# Security Misconfiguration (OWASP-Aligned)

Systematic configuration and deployment hardening assessment mapped to:
- **OWASP Top 10:2025:** `A02:2025 Security Misconfiguration` (moved from `A05:2021`; core CWEs include `CWE-16`, `CWE-200`, `CWE-611`, `CWE-942`)
- **OWASP API Security Top 10 (2023):** `API8:2023 Security Misconfiguration` (`CWE-16`, `CWE-444`, `CWE-942`)
- **OWASP WSTG v4.2:** `WSTG-CONF-01` through `WSTG-CONF-10` (plus repository extensions `CONF-11`..`CONF-13`) and related checks (`WSTG-CLNT-07`, `WSTG-CRYP-01`/`03`, `WSTG-SESS-02`, `WSTG-ERRH-01`/`02`, `WSTG-INFO-02`/`05`)

Cross-reference instead of duplicating deep playbooks:
- Secrets, DVCS dumps, source maps, and data leaks: `information_disclosure`
- Host header injection and CRLF: `header_injection`
- Dangling DNS / third-party service takeover: `subdomain_takeover`
- Cloud IAM / bucket / cluster specifics: `aws`, `azure`, `gcp`, `kubernetes`
- Framework defaults: `django`, `fastapi`, `nestjs`, `nextjs`
- Severity decisions: `severity_calibration`

## Standards Checklist

### 1. Network & Infrastructure Configuration (`WSTG-CONF-01`, `WSTG-INFO-02`)
- Identify exposed unnecessary ports/services, management consoles, internal dashboards, databases, and caches reachable from untrusted networks.
- Check reverse-proxy / load-balancer / CDN alignment: direct origin IP bypass, inconsistent TLS or header stripping, and `Server` / `X-Powered-By` / `X-AspNet-Version` banner leakage.
- Check passive DNS & email hygiene where in scope: `SPF` (missing, `+all`, `~all` vs `-all`), `DMARC` (missing or `p=none` vs `quarantine`/`reject`), `CAA`, and zone-transfer exposure only when authorized.
- Verify HTTP-to-HTTPS redirect behavior (no credentialed login or session endpoints served over cleartext HTTP).

### 2. Application Platform & Framework Defaults (`WSTG-CONF-02`, `API8:2023`)
- Detect debug/development modes in production: Laravel `APP_DEBUG=true` / Debugbar / Ignition, Django `DEBUG=True`, Flask/Werkzeug debugger, ASP.NET `customErrors Off`, PHP `display_errors=On`, Spring Boot Actuator exposure, GraphQL Playground/GraphiQL/introspection.
- Check sample/default pages, installer scripts (`/install`, `/setup`, `/wp-admin/install.php`), default welcome pages, and unhardened framework defaults.
- Verify unnecessary features are disabled: directory listing (`autoindex`), XML external entity processing (route active XML tests to `xxe`), server-side tracing, and verbose health/metrics endpoints (`/metrics`, `/actuator/env`, `/_profiler`).
- Check default/sample credentials manually only within safe authorization limits (no credential-stuffing or lockout-inducing brute force; route scoped checks to `weak_password_detection`).

### 3. File Extensions Handling & Sensitive Artifacts (`WSTG-CONF-03`, `WSTG-INFO-05`)
- Check whether non-executable extensions (`.inc`, `.bak`, `.old`, `.orig`, `.conf`, `.yml`, `.json`, `.log`, `.sql`, `.ini`, `.dist`) are served as plaintext rather than blocked.
- Inspect whether upload/static directories execute script extensions or expose unintended MIME types (missing `X-Content-Type-Options: nosniff`).
- Note unreferenced comments, internal hostnames, staging URLs, and build artifacts in HTML/JS responses.

### 4. Old, Backup & Unreferenced Files (`WSTG-CONF-04`)
- Single-request checks (avoid loud brute-force loops) for exposed config/repo/backup files:
  - VCS & environment: `/.env`, `/.env.backup`, `/.git/HEAD`, `/.git/config`, `/.svn/entries`, `/config.json`, `/phpinfo.php`, `/composer.lock`, `/package-lock.json`
  - Backup archives & editors: `<file>.bak`, `<file>.old`, `<file>~`, `.swp`, `/backup.zip`, `/dump.sql`, `/db.sql`
  - API specs left public unintentionally: `/swagger.json`, `/openapi.json`, `/v3/api-docs`, `/api-docs`
- Route deep content reconstruction and secret analysis to `information_disclosure`.

### 5. Admin & Observability Interfaces (`WSTG-CONF-05`)
- Check whether admin panels, CMS logins, database GUIs (phpMyAdmin, Adminer, H2 console), CI/CD consoles, and observability UIs (Grafana, Kibana, Prometheus, Jaeger, Horizon, Telescope) are internet-reachable without network restriction or MFA.
- Distinguish intentionally public login pages (report only concrete hardening gaps, e.g., missing rate limiting or weak session controls) from exposed unauthenticated admin/metrics functionality.

### 6. HTTP Methods & Verb Handling (`WSTG-CONF-06`)
- Test `OPTIONS` / `TRACE` / `PUT` / `DELETE` / `PATCH` / `HEAD` safely on representative endpoints (never mutate production records; use authorized test objects for write verbs).
- Check method-override headers (`X-HTTP-Method-Override`, `X-Method-Override`, `_method`) for unintended routing or authorization bypass (coordinate with `broken_function_level_authorization`).
- Confirm `TRACE` does not reflect sensitive request headers (e.g., `Cookie`, `Authorization`).

### 7. HTTP Security Headers, HSTS & CSP (`WSTG-CONF-07`, `WSTG-CONF-12`)
- **HSTS (`Strict-Transport-Security`):** check presence on HTTPS responses, adequate `max-age`, `includeSubDomains` appropriateness, and `preload` alignment. Ignore HSTS absence on plain HTTP responses that only redirect to HTTPS.
- **CSP (`Content-Security-Policy`):** inspect for missing header or weak directives (`default-src *`, `'unsafe-inline'`, `'unsafe-eval'`, overly broad `script-src` / `object-src`, missing `frame-ancestors`). Check `Report-Only` vs enforced header.
- **Clickjacking:** `X-Frame-Options` (`DENY`/`SAMEORIGIN`) or CSP `frame-ancestors` on HTML state-changing pages (not required on pure JSON APIs).
- **Content/Referrer/Isolation headers:** `X-Content-Type-Options: nosniff`, `Referrer-Policy` (avoid leaking tokens/paths via `Referer`), `Permissions-Policy`, and where applicable `COOP`/`CORP`/`Cache-Control: no-store` on authenticated sensitive responses.

### 8. Cross-Origin & Cross-Domain Policy (`WSTG-CONF-08`, `WSTG-CLNT-07`, `API8:2023`)
- Legacy RIA files: `/crossdomain.xml`, `/clientaccesspolicy.xml` (flag overly broad `*` trust if present).
- **CORS verification (strict proof rules):**
  - Probe with valid RFC 6454 serialized `Origin` values: arbitrary external origin (`https://attacker.example`), `null`, prefix/suffix/subdomain variants (`https://target.tld.attacker.example`, `https://eviltarget.tld`).
  - Inspect `Access-Control-Allow-Origin` (`ACAO`), `Access-Control-Allow-Credentials` (`ACAC`), `Access-Control-Allow-Methods`, `Access-Control-Allow-Headers`, `Access-Control-Expose-Headers`, and `Vary: Origin`.
  - **Validity gate:** `ACAO: *` combined with `ACAC: true` is rejected by browsers (never claim credentialed cross-origin read from that combination alone). Reflected `Origin` without `ACAC: true` on non-sensitive public data is low/informational; credentialed read of sensitive authenticated data requires demonstrating matching `ACAO == Origin` + `ACAC: true` on a sensitive response.
  - Check preflight (`OPTIONS`) consistency and cacheability.

### 9. File Permissions, Cloud Storage & Path Confusion (`WSTG-CONF-09`, `WSTG-CONF-11`, `WSTG-CONF-13`)
- **File permissions / static mounts:** confirm web root does not serve sensitive OS/app config files, private keys, or writable shared directories.
- **Subdomain takeover (`WSTG-CONF-10`):** delegate dangling DNS verification to `subdomain_takeover`.
- **Cloud storage (`WSTG-CONF-11`):** check public read/list/write misconfigurations on S3/GCS/Azure blob URLs discovered in responses (read-only verification only; never dump private user data).
- **Path confusion (`WSTG-CONF-13`):** check trailing slashes, encoded slashes (`%2f`), dot segments, case normalization, and static-vs-dynamic extension caching (`Web Cache Deception` cues) across proxy and app layers (pair with `semantic_confusion` when parser drift appears).

### 10. TLS / Transport Cryptography (`WSTG-CRYP-01`, `WSTG-CRYP-03`)
- Inspect TLS certificate validity (expiry, CN/SAN match, chain trust, self-signed on public hosts).
- Check supported protocol versions and ciphers (flag deprecated SSLv3, TLS 1.0, TLS 1.1, RC4/3DES/null/export ciphers when observable).
- Check mixed content and sensitive data (credentials, tokens, PII) transmitted in URL query strings or over unencrypted HTTP.

### 11. Cookie & Session Configuration (`WSTG-SESS-02`)
- Check every authentication/session cookie for `Secure`, `HttpOnly`, and appropriate `SameSite` (`Lax`/`Strict`; note `None` requires `Secure`).
- Inspect `Domain` and `Path` scope (flag overly broad scopes only when they create real cross-subdomain exposure).
- Check whether logout and password change invalidate server-side session/refresh tokens (pair with `authentication_jwt`).
- Check cache headers (`Cache-Control: no-store, private`) on authenticated responses containing PII/tokens.

### 12. Error Handling, Logging Exposure & Rate-Limiting (`WSTG-ERRH-01`, `WSTG-ERRH-02`, `API8:2023`)
- Trigger safe malformed inputs (missing/wrong-type parameter, nonexistent route, invalid JSON) to verify generic error handling without stack traces, SQL queries, internal paths, or secret env dumps.
- Check API/web auth endpoints (login, OTP, password reset, registration, token refresh) for basic rate-limiting/anti-automation headers and behavior using a small bounded probe (never volume/DoS testing; test header spoofing trust boundary such as `X-Forwarded-For` without flooding).

## Testing Methodology

1. **Map stack & boundaries** — reuse recon output (`httpx`, `katana`, `nuclei`, `bbot`) before sending redundant probes; note reverse proxy/CDN vs origin and HTML vs JSON API surfaces.
2. **Baseline headers, TLS & cookies** — capture one unauthenticated and one authenticated response pair per host/app surface (`GET` HTML page + `GET` API endpoint).
3. **Configuration & exposure sweep** — run single-request high-signal probes and targeted `nuclei` (`exposure,config,backup,files,misconfig,panel,takeover,ssl`) while respecting rate/noise limits.
4. **CORS, HTTP methods & error probes** — test representative endpoints with safe `OPTIONS`/`Origin`/malformed inputs; never run destructive mutations on live data.
5. **Validate & deduplicate** — reproduce every lead through the proxy, capture `http_exchange_ids`, group repeated root causes per host/app (do not spam one finding per URL when one missing header policy causes them all).
6. **Calibrate severity honestly** — apply `severity_calibration` before reporting and record completed checks via `record_coverage`.

## Severity Calibration (Consistent Baseline)

Follow `severity_calibration` strictly — never inflate hardening nits:
- **Informational / Low:** missing security headers (HSTS, CSP, X-Frame-Options, Referrer-Policy, Permissions-Policy), server version banners, missing cookie `Secure`/`SameSite` on non-sensitive cookies, SPF/DMARC `p=none`, TLS config nits without proven downgrade exploit, CORS `*` without credentials on public non-sensitive endpoints, directory listing of public static assets, missing rate limit without proven account takeover/data dump.
- **Medium:** missing `HttpOnly`/`Secure` on session cookies in sensitive contexts (lower if mitigated), verbose stack traces exposing internal code paths/config structure, unintended public API schema exposing privileged endpoints, weak CORS reflecting arbitrary origins with `ACAC: true` on authenticated non-critical endpoints, unauthenticated debug/observability panels leaking operational metadata, missing rate limiting proven to enable enumeration or abuse within safe bounds.
- **High / Critical:** publicly readable `.env`, `.git` source/secrets, DB backups, or debuggers (e.g., Debugbar/Ignition/Actuator heapdump) exposing live credentials/keys; CORS allowing credentialed cross-origin read of sensitive user/admin data; unauthenticated admin console or write-capable cloud storage/management plane; exposed RCE-capable debug consoles.

## Validation & False Positives

- **Required proof:** exact `http_exchange_ids` showing request and response headers/body, target host in scope, and stated impact (redact live secrets/cookies/tokens in report prose).
- **Common false positives to drop:**
  - `nuclei` template hits matching behind `401`/`403`, generic SPA `200 OK` fallback HTML for `/.env`/`.git` (verify real file signature, e.g., `ref: refs/heads/` for `.git/HEAD` or `KEY=VALUE` for `.env`), or pure version-banner CVE guesses.
  - Missing `X-Frame-Options` / CSP reported on pure `application/json` API responses.
  - Missing `HSTS` flagged on plain HTTP redirect hops instead of HTTPS responses.
  - `ACAO: *` + `ACAC: true` claimed as a working browser credential theft (browsers block it).
  - Duplicate/conflicting headers or non-serialized `Origin` tests presented as CORS proof.
  - Intentional public documentation (`/openapi.json` on a public API) reported without proving sensitive/internal route exposure.
  - Over-broad "no rate limit" findings asserted after only 1–2 requests or ignoring CDN/WAF challenges.
