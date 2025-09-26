# 📘 Project Best Practices

## 1. Project Purpose
MitiHub is a lightweight, role-based platform for tree adoption and monitoring. It exposes a PHP (vanilla) JSON API (MySQL via PDO) and a static frontend built on the StartBootstrap SB Admin 2 theme with vanilla JavaScript. Users (admin, sponsor, school) authenticate via password or OTP, perform actions such as adoptions and monitoring logs, and admins manage approvals, species, announcements, and badges.

## 2. Project Structure
- Root
  - api/ — PHP entrypoints (JSON API)
    - bootstrap.php — shared bootstrap: CORS, JSON helpers, error handling, JWT + DB wiring, auth guards, input helpers
    - db.php — PDO connection, schema migrations, password helpers
    - jwt.php — minimal HS256 JWT implementation
    - auth.php — auth-related actions: register, request-otp, verify-otp, login, refresh, logout
    - admin.php — admin actions: users CRUD-like ops, approvals, species, badges, announcements
    - app.php — app domain actions: me, adopt, my-adoptions, submit-log, my-logs, leaderboard
    - setup.php — idempotent migration + seed for admin and species
  - js/
    - app/
      - api.js — API client with JWT storage, refresh flow, JSON helpers
      - auth.js — role-aware flows, redirects, login/OTP helpers, menu builder
      - i18n.js — simple in-browser i18n, data-i18n attribute updater
      - offline.js — offline queue and sync for monitoring logs
  - docs/
    - MITIHUB-README.md — additional documentation
    - mitihub.sql — DB reference
  - startbootstrap-sb-admin-2-master/ — theme assets (HTML pages, CSS/SCSS/JS, vendor)
    - *.html — UI pages (login.html, index.html, admin-approvals.html, sponsor.html, school.html, etc.)
    - scss/ — SB Admin 2 SCSS sources
    - css/, js/, vendor/ — compiled theme assets and vendor libs
    - package.json, gulpfile.js — optional asset toolchain for customizing the theme

Notes
- Frontend pages under startbootstrap-sb-admin-2-master reference app JS via relative paths (e.g., ../js/app/...). Keep path semantics when adding pages.
- API endpoints are single-file controllers using an action query parameter switch.
- Configuration via environment variables (MITIHUB_*). Defaults are provided for local dev.

## 3. Test Strategy
Current state: No automated tests detected. Recommended approach:
- Test Frameworks
  - PHP: PHPUnit for unit/integration tests on api/*.php helpers (bootstrap, db, jwt) and endpoint behaviors (via HTTP or superglobals mocking).
  - JavaScript: Jest or Vitest for unit tests of js/app utilities (api.js, i18n.js, offline.js, auth.js logic). Playwright or Cypress for E2E flows.
- Folder Layout
  - tests/php/unit — jwt.php, db.php helpers, bootstrap helpers
  - tests/php/integration — endpoint tests (auth.php, app.php, admin.php) via HTTP against a test DB
  - tests/js/unit — api, i18n, offline, auth utilities
  - tests/e2e — login, role redirects, adoption flow, offline-to-online sync
- Mocking & Fixtures
  - Mock PDO using an in-memory DB or dedicated test schema. Seed with minimal fixtures.
  - For JWT, inject known secrets and freeze time for deterministic assertions.
  - For JS, mock fetch/localStorage/crypto and network failures.
- Coverage & Philosophy
  - Unit tests for pure helpers (jwt, i18n, storage, queue management).
  - Integration tests for critical endpoint behavior (auth lifecycle, role guarding, error shapes).
  - E2E smoke tests for happy paths per role. Target 70–80%+ coverage on critical code.

## 4. Code Style
- PHP
  - Use declare(strict_types=1) and follow PSR-12 formatting.
  - Keep endpoint controllers thin; add reusable helpers to bootstrap.php or dedicated includes.
  - Always use prepared statements with bound parameters (already followed).
  - Standard JSON envelope: { success: boolean, data?: any, error?: { message, ... } }. Use json_ok/json_fail and exit immediately afterward.
  - Validate input early; use require_method([...]) and sanitize_string() for untrusted fields.
  - Errors are converted to JSON via set_exception_handler and set_error_handler — do not echo/print outside helpers.
  - Secrets via env (MITIHUB_JWT_SECRET); never hardcode production secrets.
- JavaScript
  - Prefer async/await with fetch. Centralize network in MHAPI.request/json; rely on automatic refresh on 401.
  - Encapsulate globals under window.* namespaces (MHAPI, MHAuth, I18N, OfflineLogs) as already used.
  - Store tokens and locale in localStorage via the provided wrappers. Keep keys stable (mh_access, mh_refresh, mh_locale).
  - Add all user-visible text to i18n dictionaries; reference via data-i18n.
  - Keep functions small and side-effect aware. Avoid inline alerts in new code; prefer non-blocking UI feedback.
- Naming
  - PHP functions/vars: snake_case; constants: UPPER_SNAKE. Filenames: lowercase with underscores (auth.php, admin.php).
  - JS: lowerCamelCase for vars/functions, PascalCase for constructors, UPPER_SNAKE for constants. Filenames: kebab or lowerCamel consistent with current (api.js, auth.js).
  - i18n keys: lowercase snake or kebab; keep consistent across sw/en.
- Comments & Docs
  - Document non-trivial helpers with short docblocks (input validation, auth guards, migration steps).
  - Keep README/docs in docs/ for domain processes and API contracts.

## 5. Common Patterns
- Action-based routing: switch ($action) in api/*.php with require_method() constraints per case.
- Auth guards: require_auth([...roles]) / require_admin() / require_super_admin(). Token payload contains sub/email/role/exp.
- JSON envelope + immediate exit from json_ok/json_fail.
- DB migration: migrate() in db.php ensures tables exist and evolves schema idempotently.
- Role-based UI: MHAuth.buildMenu() and redirects via goToDashboard(role) and requireRole([...]).
- i18n: data-i18n attributes hydrated on DOMContentLoaded and localeChanged.
- Offline-first logging: OfflineLogs.enqueueLog + sync on online event.
- CORS: permissive origin reflection; OPTIONS preflight handled.

## 6. Do's and Don'ts
- Do
  - Use json_ok/json_fail exclusively for API responses; ensure no output before headers.
  - Validate input and HTTP method at the start of each action.
  - Enforce role checks with require_auth/require_admin for protected endpoints.
  - Use sanitize_string() for user-supplied strings; cast numbers explicitly.
  - Use prepared statements and handle unique constraints gracefully.
  - Keep JWT TTLs short; use refresh tokens stored server-side and revocable (already implemented).
  - Gate dev-only data (e.g., OTP dev_code) behind environment toggles; omit in production.
  - Store secrets and DB credentials in env vars (MITIHUB_*) and document them.
  - Maintain consistent data and error shapes for client robustness.
  - In the frontend, centralize API interactions via MHAPI; let it handle token refresh.
- Don't
  - Don’t echo/print from endpoints outside helpers; it breaks JSON and CORS.
  - Don’t trust client input; avoid dynamic SQL or unvalidated params.
  - Don’t store plaintext passwords; use hash_password/verify_password.
  - Don’t widen CORS with credentials='true' and '*' in production. Prefer explicit origins.
  - Don’t leak internal details in errors; keep messages user-safe.
  - Don’t hardcode relative paths that break when moving pages; respect existing ../js/app/... conventions within the theme dir.

## 7. Tools & Dependencies
- Backend
  - PHP 7.4+ (strict_types, typed exceptions) with PDO MySQL.
  - MySQL 5.7+/8.0+.
  - No Composer packages; jwt.php is a minimal custom HS256 implementation.
- Frontend
  - StartBootstrap SB Admin 2 theme (Bootstrap, vendor libs in theme vendor/).
  - Vanilla JS modules under js/app (no bundler required). Optional Node/Gulp for customizing SCSS in theme.
- Environment Variables
  - MITIHUB_DB_HOST, MITIHUB_DB_PORT, MITIHUB_DB_NAME, MITIHUB_DB_USER, MITIHUB_DB_PASS
  - MITIHUB_JWT_SECRET, JWT_TTL_SECONDS, JWT_REFRESH_TTL_SECONDS (constants present, env overrides preferred)
- Setup
  - Ensure MySQL is running and credentials are set.
  - Hit /api/setup.php (GET) once in dev to run migrations and seed default admin/species.
  - Serve the project root via a PHP-capable server (e.g., XAMPP). Frontend pages are under startbootstrap-sb-admin-2-master/.
  - If customizing SCSS, use the theme's package.json + gulpfile.js (under startbootstrap-sb-admin-2-master) to build assets.

## 8. Other Notes
- API evolution
  - Preserve the action-based routing pattern for simplicity; if adding many actions, consider splitting files by domain or adopting a micro-router while keeping the same JSON envelope.
  - Maintain backward-compatible field names in responses used by MHAuth and MHAPI (e.g., access_token, refresh_token, user.role/name).
- Roles & schema
  - db.migrate() may extend roles (super_admin, guardian). Keep role checks aligned with schema.
- Security
  - Set a strong MITIHUB_JWT_SECRET in production; rotate refresh tokens on use; set secure CORS policy.
  - Consider rate limiting for OTP endpoints and failed logins.
- i18n
  - Always add keys in both sw and en; avoid hardcoded strings in UI.
- Offline logs
  - Offline guid is attached by OfflineLogs; server stores offline_guid for idempotency opportunities.
- UI Theme
  - CSS class bg-login-image is used for login illustration (image at startbootstrap-sb-admin-2-master/img/bg-login-image.jpg). Keep class name if changing layout.
