---
title: "Editor body images show the thumbnail, clicking opens the original in an overlay"
author: Byunjongwon
date: 2026-11-30
branch: feature/editor-image-thumb
cost: { minutes: 5, tokens: 66053 }
id: l-64371d25
scope: repo
status: active
src: agent
touches:
  - app/Controllers/Front/BoardController.php
  - app/Libraries/EditorImageUploader.php
  - app/Views/board/view.php
  - public/css/post-content.css
  - public/js/post-image-viewer.js
  - tests/feature/BoardControllerTest.php
  - tests/integration/EditorImageUploaderTest.php
---

## Decided
The owner chose to have images uploaded through the post editor appear in the post body as the 400px thumbnail, not the original. Clicking a body image opens the full original in an overlay. The thumbnail keeps pages light. The original stays one click away. Editor uploads go through the same aimago/GD pipeline as the other uploaders, so editor images also get EXIF stripping, the 4000px cap and a thumbnail.

## Watch out
- Body images display at most 400px wide. If they need to look bigger, raising the thumbnail size also enlarges every list/preview thumbnail, because they share one constant.
- The viewer gets the original by removing the `thumbs/` path segment. Keep the `<folder>/thumbs/<same name>` layout, or the overlay breaks.
- Editor images have no DB record, so their files stay on disk after the post is deleted (this was already true before).

In the code: app/Libraries/EditorImageUploader.php (request_id prefix `editor`), public/js/post-image-viewer.js, Thumbnail::MAX_EDGE, .claude/rules/architecture.md thumbnail section.
