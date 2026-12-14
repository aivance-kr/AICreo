---
title: "The bookshelf blog theme keeps its own board list and article pages, and follows the mockup where the brief disagrees"
author: Byunjongwon
date: 2026-12-14
branch: feat/theme-seoga
cost: { minutes: 12, tokens: 460352 }
id: l-7dc025b5
scope: repo
status: active
src: agent
touches:
  - docs/theme-seoga/README.md
  - docs/theme-seoga/mockup.html.gz.b64
  - docs/theme-seoga/brief.md
  - tests/feature/SeogaThemeTest.php
---

## Decided
The user asked for the theme to match the mockup exactly. Where the written brief differed, the mockup won: the mobile menu opens a panel on tap, the write button shows only to logged-in visitors, and the home shelf holds eight series with a link to the rest.
The article and list layouts needed structure the shared board pages cannot give, so the theme overrides both.
In the code: app/Views/themes/seoga/board/list.php and view.php; home series data comes from HomeController as homeSeries for any blog theme.

## Watch out
A fix to the shared board list or article page has to be repeated in this theme (and in the other themes that copy them).
In feature tests the response body encodes Korean as numeric entities, so decode it before asserting on Korean text.
