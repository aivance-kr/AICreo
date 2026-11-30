---
title: "Admin media delete 500 came from upload-folder ACL blocking the web user, so file deletes now fail softly"
author: Byunjongwon
date: 2026-11-30
branch: claude/admin-media-delete-500-error-12d1e8
cost: { minutes: 3, tokens: 128443 }
id: l-a973aa76
scope: repo
status: active
src: agent
touches:
  - app/Libraries/UploadFile.php
  - app/Controllers/Admin/MediaController.php
  - tests/unit/UploadFileTest.php
  - tests/feature/Admin/MediaTest.php
  - docs/aimago-deploy.md
---

## Decided
Upload file deletion goes through App\Libraries\UploadFile::remove(), which logs and returns false instead of letting unlink() warnings become a 500. Media deletion keeps the DB row when the file cannot be removed, so no silent orphan files.

## Watch out
On prod, aimago (user aicreo) creates month/thumbs dirs. The upload tree had ACL default:group::r-x, so www-data (PHP-FPM) could not unlink files inside them, even though ls showed rwx (ls shows the ACL mask). Fix on server: setfacl -R -m g::rwx,d:g::rwx public/uploads/{media,banners,popups,board/images}.

In the code: app/Libraries/UploadFile.php, docs/aimago-deploy.md section 2.
