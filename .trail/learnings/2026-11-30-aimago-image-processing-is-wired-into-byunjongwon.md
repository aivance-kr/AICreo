---
title: "aimago image processing is wired into the admin media upload only, and stays off unless an API key is set"
author: Byunjongwon
date: 2026-11-30
branch: feature/aimago-media-upload
cost: { minutes: 8, tokens: 236780 }
id: l-3c2cb95f
scope: repo
status: active
src: agent
touches:
  - app/Commands/AimagoCleanStagingCommand.php
  - app/Config/Aimago.php
  - app/Exceptions/AimagoException.php
  - app/Libraries/AimagoClient.php
  - app/Libraries/AimagoStaging.php
  - app/Libraries/MediaUploader.php
  - env
  - tests/database/MediaUploaderAimagoTest.php
  - tests/feature/AimagoLiveTest.php
  - tests/unit/AimagoClientTest.php
---

## Decided
- The AIMago P0-17 issue asks for "one product image upload". AICreo has no products, so the admin media library upload (also used by the TinyMCE image upload) is the single flow wired to aimago. Banners, popups, post attachments, gif and svg keep the GD thumbnail path.
- The integration is optional: with no API key configured, behaviour is exactly the old GD path. Unset config must never become an upload failure.
- At most one retry per request in total: 503 waits Retry-After (capped at 5 s) and resends; 504 or a connection error resends with overwrite true (aimago may have committed files before timing out). A connection error followed by a 503 is not retried again.
- request_id comes from the stored file name's hex so the PHP log and the aimago log can be matched without a DB id (the row is inserted after processing).

## Watch out
- aimago rejects any path containing `..`, so the staging directory is realpath'd before it is sent.
- aimago creates the result directories itself (create_dirs true, 0775 setgid). If PHP pre-creates them with 0755, aimago cannot write into them.
- On failure nothing is saved to the DB and the staging original is deleted in `finally`; the cleanup cron only catches crashes.

In the code:
- app/Libraries/AimagoClient.php (retry rules), app/Libraries/MediaUploader.php (uploadViaAimago), app/Config/Aimago.php
- `php spark aimago:clean-staging [--hours 24]`, env keys `aimago.apiKey`, `aimago.socketPath`, `aimago.baseURL`, `aimago.stagingPath`
- Live daemon test runs only with AIMAGO_TEST_API_KEY and AIMAGO_TEST_ROOT set (tests/feature/AimagoLiveTest.php)
