---
title: "서가 테마 목차는 레일에 넣지 않고 코어 플로팅을 쓴다"
author: Byunjongwon
date: 2026-12-14
branch: fix/seoga-toc-floating
cost: { minutes: 9, tokens: 39871 }
id: l-73244084
scope: repo
status: active
replaces: l-0321924d
src: agent
touches:
  - app/Language/en/Site.php
  - app/Language/ko/Site.php
  - app/Views/themes/seoga/board/view.php
  - public/themes/seoga/css/style.css
  - public/themes/seoga/js/seoga.js
  - tests/feature/SeogaThemeTest.php
  - public/js/post-toc.js
---

## Decided
목차는 일간과 같은 코어 동작을 쓴다(넓은 화면은 오른쪽 고정, 좁으면 본문 위). 시리즈 카드는 우측 레일에 그대로 둔다. 사용자가 플로팅과 레일 유지를 함께 요구했기 때문이다.

## Tried and ruled out
목차를 레일 안 맨 위에 두는 방식은 버렸다. 레일과 목차가 각각 스크롤되어 스크롤바가 2개 생겼기 때문이다.

## Watch out
1400~1603px 는 고정 목차가 레일을 덮어서 글 영역을 왼쪽으로 옮긴다(because 오른쪽 여백이 목차 폭보다 좁다). 감싸는 요소는 이미 있으니 새로 만들지 않는다(because 겹쳐 두면 두 번 밀렸다).

In the code: `public/themes/seoga/css/style.css`, `public/js/post-toc.js`, `.sg-article`
