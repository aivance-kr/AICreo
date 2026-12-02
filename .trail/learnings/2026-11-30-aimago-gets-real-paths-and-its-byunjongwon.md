---
title: aimago gets real paths and its token from the AIMago clone; the AIMago unit owns the bind mounts
author: Byunjongwon
date: 2026-11-30
branch: feature/remove-aimago-dropin
cost: { minutes: 4, tokens: 132152 }
id: l-79d02b65
scope: repo
status: active
src: agent
touches:
  - docs/aimago-deploy.md
  - app/Config/Aimago.php
---

## Decided
- aimago's allowed roots and systemd bind mounts are owned by the AIMago repo (its runbook section 3.5 and systemd/aimago.service). AICreo keeps no systemd drop-in; the old template was removed.
- Every path handed to aimago must be the real path, not the symlink. On prod /home/aicreo/jblove links to /home/blumine/aicreo, and the unit hides /home (ProtectHome=tmpfs) and binds only the real paths.

## Tried and ruled out
- Reading the token from /opt/aimago/aimago.env: that file does not exist on prod. The token came back empty and every check returned 401 UNAUTHORIZED.

## Watch out
- If the aimago access log shows route "/v1/process;", the shell glued "; echo" onto the curl URL. Quote the URL and put echo on its own line.
- The app's own staging path is fine: CI4 builds WRITEPATH with realpath.

In the code:
- token: /home/aicreo/AIMago/aimago.env (AIMAGO_TOKEN), runs as aicreo:www-data
- runbook: docs/aimago-deploy.md uses APP=$(pwd -P)
- app config default: app/Config/Aimago.php stagingPath falls back to WRITEPATH . 'aimago-staging'
