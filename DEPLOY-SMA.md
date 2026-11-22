# Kanboard — tester-env Deployment Notes

Status: accepted app. Fork `sma-rl-dev/kanboard`, branch `tester-env-baseline`
on top of upstream tag `v1.2.58` (annotated tag object
`7b7e78c4dd893b6ef3d380c9d73a669c9993f3be` peels to commit
`9879571e13a6fb141515505d5961b174fa51cd39`). Source build, browser smoke,
deterministic reset, and deterministic seed all verified.

## What this is

Single PHP container built **from editable source** with the unchanged upstream
`Dockerfile` (alpine:3.24 + apk php85 + nginx + s6; `vendor/` is committed, so
there is no composer step). SQLite is the upstream default: schema version 128
is created on the first web request and seeds the `admin`/`admin` bcrypt row, so
there is no setup wizard. Data, plugins and the self-signed cert live on named
volumes; sessions are DB rows, so removing the volumes is a complete reset.

Fork-root tooling on `tester-env-baseline` (no application source is modified,
apart from the `.dockerignore` line that keeps these files out of the webroot):

- `tester-env` — CLI (deploy/seed/verify/reset/stop/status/logs/help).
- `docker-compose.tester-env.yml` — compose overlay: one `app` service with
  `build: .` and `VERSION` build arg, `PLUGIN_INSTALLER=false`, `TZ=UTC`, and
  only container port 80 published. Upstream's `docker-compose.sqlite.yml`
  (prebuilt `kanboard/kanboard:latest`, fixed `container_name kanboard`, host
  ports 80/443) is not used.
- `tester-env-seed.php` — deterministic fixture, piped into the running
  container over stdin and created through `/jsonrpc.php` procedures.
- `tester-env-seed.json` — static manifest of the seed requirements.
- `.dockerignore` — adds `tester-env*` so the CLI, seeder and manifest are not
  shipped into the app webroot.

## Quick start

```bash
./tester-env deploy    # build from this checkout, compose up, wait for /healthcheck.php
./tester-env seed      # 2 projects, 4 users, 22 tasks, subtasks/comments/attachment
./tester-env verify    # healthcheck + admin login + fixture counts/names/dates
./tester-env status    # container state, URL, healthcheck body
./tester-env logs      # follow app logs
./tester-env stop      # remove containers, preserve data volumes
./tester-env reset     # compose down -v + remove this run's volumes (image kept)
```

Deterministic sequence:

```bash
./tester-env reset && ./tester-env deploy && ./tester-env seed && ./tester-env verify
```

Verified on a clean cycle from this checkout (see "Evidence" below). A repeated
`seed` on a seeded install is a no-op ("Fixture already present"); `verify`
fails loudly on an unseeded install.

URL: `http://localhost:18115/`. From a runner browser container use the bridge
gateway, currently `http://host.docker.internal:18115/` or
`http://172.16.0.1:18115/`.

Login: `admin` / `admin` (inserted by `app/Schema/Sqlite.php` on first request).

## Image, run and origin scoping

- `IMAGE_TAG` (set by `scripts/rl-env` to a content-addressed tag) names the app
  image; manual runs get `tester-env-kanboard:dev`. `RUN_ID` is **never** part
  of the image name.
- `RUN_ID`/`--run-id` scopes only the compose project
  (`tester-env-kanboard[-<RUN_ID>]`), container names, the named volumes
  `kanboard-data`/`kanboard-plugins`/`kanboard-certs` and the host port.
- Default host port `18115` (`PORT`/`--port` to change) maps to container `80`;
  HTTPS 443 is not published. Deploy waits for `/healthcheck.php`, which runs
  `SELECT 1` and therefore also triggers the first-run schema create.

## Deterministic state

`./tester-env seed` pipes `tester-env-seed.php` into the app container
(`compose exec -T -e KANBOARD_SEED_MODE=seed app php`) and writes the whole
fixture through `/jsonrpc.php` with the app `api_token`, so it exercises the
real project/user/task/subtask/comment/file code paths instead of raw SQL.

- Users: `admin` (app-admin), Olivia Brown (`olivia`, app-manager), Marcus Chen
  (`marcus`, app-user), Priya Patel (`priya`, app-user) — password `kanboard`.
- Projects: `Mobile App Launch` (#1, MAL, owner Olivia) and `Platform
  Migration` (#2, PLT, owner Marcus); admin is project-manager on both so the
  admin dashboard lists them.
- Board: default columns Backlog/Ready/Work in progress/Done, 12 open MAL tasks
  (3/3/3/3) and 8 open PLT tasks (3/2/2/1); second swimlanes `Customer-facing`
  (MAL, 5 tasks) and `Data services` (PLT, 3), so board swimlane totals read
  `Default swimlane (7)` / `Customer-facing (5)` and `Default swimlane (5)` /
  `Data services (3)`.
- Categories Bug/Feature/Tech debt (MAL) and Discovery/Implementation/
  Documentation (PLT); tags `regression`/`ios`/`android` and
  `postgres`/`billing`.
- 22 tasks (20 open + 2 closed: `Upgrade crash reporting SDK`, `Fix typo in
  welcome email`) with fixed assignees, priorities 0-3, colors, scores, due
  dates (overdue 2026-11-12 and 2026-11-15, future 2026-12-04 .. 2027-01) and
  time estimates on 6 tasks. 9 subtasks on 4 tasks, 8 comments, one text
  attachment `onboarding-checklist.txt` on task #7.
- After the API writes, one PDO pass pins every `time()` column (task id N at
  2026-10-20T09:00Z + (N-1)*12h, comments 12h apart, activity rows 30min apart),
  project `last_modified`, date-only due dates to UTC midnight, the attachment
  row date and object path, the random `webhook_token`/`api_token` and the
  bcrypt hashes. `verify` re-checks those values and deletes the
  `last_login`/session rows its own admin probe creates.

Known gap, not a blocker: the `api_token` seed path records no per-user events,
so the project Activity page is empty. Add events only if a scenario needs them.

## Writing scenarios against this app

- The board renders per-swimlane counts; project dashboards read
  `Backlog 3 / Ready 3 / Work in progress 3 / Done 3` (MAL) and `3/2/2/1` (PLT).
- Advanced search (`/search`) with the TaskLexer query language is a good
  assertion surface: `status:closed` returns the two closed tasks.
- Absolute-date assertions are safe (all pinned). Avoid `newest`/relative-time
  oracles beyond the pinned order.
- Keep `PLUGIN_INSTALLER=false` and never open the plugin directory page: it
  fetches `https://kanboard.org/plugins.json`.
- Analytics `cfd`/`burndown`/`leadAndCycleTime` read `project_daily_*` rows that
  only `php cli cronjob` builds; the other analytics pages are live queries.
- A mutant that touches `assets/js/` needs `php cli js` (and `php cli css` for
  styles) to regenerate the committed `app.min.js`, or the browser keeps the old
  bundle. PHP mutants need no such step.
- The image builds `alpine:3.24` and unpinned apk packages, so it floats; a
  cold build is the only heavy step (~6 s apk layer + ~2 s ADD/export here) and
  a source edit rebuilds in ~2-3 s because `ADD .` is the only source-keyed
  layer.

## Evidence

- Source build (2026-11-22): `docker build --build-arg VERSION=v1.2.58 -t
  tester-env-kanboard:dev .` from the clean v1.2.58 checkout, unchanged
  Dockerfile; container healthy on `/healthcheck.php`
  (`{"status":200,"message":"Database connection is OK"}`).
- Browser smoke (2026-11-22, `browser-checker`): signed in admin/admin, created
  `Smoke Project` and task `Smoke task` in Backlog, dragged it to Ready — board
  counts updated.
- Reset: `./tester-env reset` removes containers and the three volumes (image
  kept); a following `deploy` came up from cache in 5.4 s with `/healthcheck.php`
  200 and admin/admin re-verified.
- Seed determinism: two independent `reset -> deploy -> seed` cycles and one
  `reset -> deploy -> seed -> verify` cycle produced byte-identical canonical
  dumps of every app table
  (sha256 `0d8be98da49d23bdfccaba1fe5a716c680ea4ee487f34d9c4d3192e254cce939`);
  reset+deploy+seed+verify totals ~9.3 s on a warm image cache.
- Re-proven from this fork checkout after fork integration: see the
  `fork_submodule` stage in the corpus tracker.
