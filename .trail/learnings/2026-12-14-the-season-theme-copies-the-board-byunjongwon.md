---
title: "The season theme copies the board pages, so core board fixes must be repeated there"
author: Byunjongwon
date: 2026-12-14
branch: feat/theme-ilgan-noel
cost: { minutes: 10, tokens: 238444 }
id: l-0976d563
scope: repo
status: active
src: agent
touches:
  - tests/feature/IlganNoelThemeTest.php
---

## Decided
The Christmas season theme carries its own copies of the board list and post pages, because the approved design needs an action bar above and below the post and categories inside the one-line menu, which styling alone cannot do. A fix to the core board pages has to be repeated in the theme copy.

## Watch out
- A feature test that switches the active theme passes alone and fails in the full suite: the shared renderer remembers the theme of an earlier test. Reset services after saving the setting.
- Asking the layout for a page section hands back a string and prints nothing, so capturing it with output buffering silently yields an empty block.

In the code: app/Views/themes/ilgan-noel/board/, tests/feature/IlganNoelThemeTest.php (resetServices), layouts/main.php renderSection.
