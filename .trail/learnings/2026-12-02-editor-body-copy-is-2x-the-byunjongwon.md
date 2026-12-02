---
title: "Editor body copy is 2x the displayed width and capped by CSS, because a 700px file looked soft"
author: Byunjongwon
date: 2026-12-02
branch: feature/editor-image-quality
cost: { minutes: 3, tokens: 28843 }
id: l-31472b45
scope: repo
status: active
src: agent
touches:
  - app/Controllers/Front/BoardController.php
  - app/Helpers/image_helper.php
  - app/Libraries/AimagoImageProcessor.php
  - app/Libraries/EditorImageUploader.php
  - app/Libraries/ImageUsage.php
  - app/Libraries/Thumbnail.php
  - app/Views/board/view.php
  - public/css/post-content.css
  - public/js/post-image-viewer.js
  - tests/database/ImageUsageTest.php
---

## Decided
The owner reported that editor images shown at 700px looked low quality. The cause was most likely the 700px file being displayed at 700 CSS px, which looks soft on retina screens. The display copy is now up to 1400px wide. The body CSS caps editor-uploaded images at 700px, so the page still shows them at 700px but the file has twice the pixels. The GD resize also changed to a sharper method, and the display copy's JPEG quality went up to 92.

## Tried and ruled out
- `imagescale` with `IMG_BICUBIC` returns false on this server's GD build, so it can't be used. `imagecopyresampled` works and keeps alpha.
- Keeping the file at 700px and only raising JPEG quality would not fix retina softness.

## Watch out
- The 700px cap is a CSS rule matching `/uploads/board/images/` image URLs inside `.post-content`. It has to stay scoped to `.post-content`, or it would also shrink the click-to-original overlay image.
- Images 1400px wide or narrower get no display copy. The original goes into the body, and the CSS shows it at 700px.
- Test images must be per-pixel noise, or a resized PNG can end up larger than the source and be dropped.

In the code: Thumbnail::DISPLAY_WIDTH (1400), Thumbnail::resample(), public/css/post-content.css (editor image rule), AimagoImageProcessor display target.
