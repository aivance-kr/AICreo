---
title: "An image counts as in use if any content, setting or trashed item mentions its upload path, and in-use images cannot be deleted"
author: Byunjongwon
date: 2026-11-30
branch: feature/media-library-expand
cost: { minutes: 5, tokens: 63738 }
id: l-0b4b74bb
scope: repo
status: active
src: agent
touches:
  - app/Config/Routes.php
  - app/Controllers/Admin/MediaController.php
  - app/Libraries/BoardImageLibrary.php
  - app/Libraries/ImageUsage.php
  - app/Views/admin/media/index.php
  - tests/database/ImageUsageTest.php
  - tests/feature/Admin/MediaTest.php
---

## Decided
- Images inserted through the board editor have no DB row. The admin library finds them by scanning the board image folder on disk; attachment images sit in the same folder and are matched to their attachment rows.
- An image is "in use" when its relative `uploads/...` path, or its thumbnail path, appears as a substring anywhere it could be referenced. Matching the bare relative path catches every URL form: `/uploads/...`, a full `https://host/uploads/...`, and `/index.php/uploads/...`.
- Posts and pages in the trash still count as using an image, because restoring them would bring back broken images.
- An attachment counts only while its post row exists, including a trashed post.

## Tried and ruled out
- Normalising each URL before comparing it was more fragile than the substring LIKE match, so it was dropped.

## Watch out
- When you add a new table or column that stores image paths or HTML, add it to the usage check too. Otherwise those images can be deleted while still in use.
- The board tab scans the whole folder on every request. That is fine at current sizes, but it needs an index table if the folder grows to tens of thousands of files.

In the code: app/Libraries/ImageUsage.php (find), app/Libraries/BoardImageLibrary.php (scan, normalize, delete), admin route POST admin/media/board/delete.
