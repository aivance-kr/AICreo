---
title: "aimago image processing covers every image upload, and stays off unless an API key is set"
author: Byunjongwon
date: 2026-11-30
branch: feature/aimago-media-upload
cost: { minutes: 2, tokens: 33734 }
id: l-a7a2003a
scope: repo
status: active
replaces: l-3c2cb95f
src: agent
touches:
  - app/Libraries/AimagoImageProcessor.php
  - app/Libraries/MediaUploader.php
  - app/Libraries/AimagoClient.php
  - app/Config/Aimago.php
  - tests/feature/AimagoLiveTest.php
---

## Decided
- All image uploads go through one shared aimago flow: admin media library (also TinyMCE), banners, popups and post image attachments. gif, svg and non-image attachments keep the GD thumbnail path.
- The integration is optional: with no API key configured, behaviour is exactly the old GD path. Unset config must never become an upload failure.
- The shared flow takes a persist callback so the DB row is written after aimago succeeds and before the staging original is deleted. Banners and popups pass a no-op because their controllers store the path.
- At most one retry per request in total: 503 waits Retry-After (capped at 5 s) and resends; 504 or a connection error resends with overwrite true (aimago may have committed files before timing out).
- request_id is `<prefix>_<stored file name hex>` (prefix media, banners/popups, post<id>) so PHP and aimago logs can be matched without a DB id.

## Watch out
- aimago rejects any path containing `..`, so the staging directory is realpath'd before it is sent.
- aimago creates result directories itself (create_dirs true, 0775 setgid). If PHP pre-creates them with 0755, aimago cannot write into them.
- A failed attachment is reported per file; the post itself is still saved, same as other attachment errors.

In the code:
- app/Libraries/AimagoImageProcessor.php (shared flow), app/Libraries/AimagoClient.php (retry rules), app/Config/Aimago.php
- `php spark aimago:clean-staging [--hours 24]`, env keys `aimago.apiKey`, `aimago.socketPath`, `aimago.baseURL`, `aimago.stagingPath`
- Live daemon test runs only with AIMAGO_TEST_API_KEY and AIMAGO_TEST_ROOT set (tests/feature/AimagoLiveTest.php)
