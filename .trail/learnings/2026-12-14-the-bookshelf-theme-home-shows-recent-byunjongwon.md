---
title: "The bookshelf theme home shows recent comments itself, without needing the recent comments plugin"
author: Byunjongwon
date: 2026-12-14
branch: feature/seoga-recent-comments
cost: { minutes: 3, tokens: 169629 }
id: l-2edc8100
scope: repo
status: active
src: agent
touches:
  - app/Views/themes/seoga/pages/home.php
---

## Decided
The home of the bookshelf theme lists the latest public comments directly. The recent comments plugin only draws in a sidebar, and this theme has none, so turning the plugin on showed nothing.
In the code: HomeController passes recentComments for any blog theme; app/Views/themes/seoga/pages/home.php renders it.

## Watch out
Guest names are masked here, as elsewhere in the theme. A second home request inside one feature test does not render the bookshelf theme, so assert on the first response.
