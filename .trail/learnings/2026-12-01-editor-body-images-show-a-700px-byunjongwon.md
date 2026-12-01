---
title: "Editor body images show a 700px-wide copy, separate from the 400px list thumbnail"
author: Byunjongwon
date: 2026-12-01
branch: feature/editor-image-thumb
cost: { minutes: 3, tokens: 201292 }
id: l-15220d48
scope: repo
status: active
replaces: l-64371d25
src: agent
touches:
  - public/js/post-image-viewer.js
---

## Decided
The owner wants images uploaded through the post editor to show at 700px wide in the post body. Clicking one opens the full original in an overlay. The 400px list/preview thumbnail stays as it is. So editor uploads produce a third file: a 700px-wide display copy next to the original. It is limited by width, not by long edge, so tall images still fill the body column. Uploads go through aimago when it is configured (an extra `display` target) and through GD otherwise.

## Tried and ruled out
- First the 400px thumbnail itself was put in the body. The owner rejected it as too small.
- Making editor images' `thumbs/` 700px was ruled out. `thumbnails:generate --force` would shrink them back to 400. Post-list thumbnails that come from the first body image would also be inconsistent.

## Watch out
- The list thumbnail for a post comes from its first body image. That URL is now a `display/` copy, so `content_thumb_url` maps `display/` back to `thumbs/`.
- The viewer gets the original by removing `display/` or `thumbs/` from the URL. Keep that folder layout.
- `thumbnails:generate` does not create `display/` copies.
- Test fixtures need per-pixel noise. Blocky or line images can produce a resized PNG bigger than the source, and the "copy must be smaller" rule then drops it.

In the code: Thumbnail::DISPLAY_WIDTH, displayPathFor/createDisplay/resolveDisplay, AimagoImageProcessor::process($withDisplay), EditorImageUploader, content_thumb_url, public/js/post-image-viewer.js.
