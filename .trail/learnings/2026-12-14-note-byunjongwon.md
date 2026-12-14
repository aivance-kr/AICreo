---
title: "글 상세의 시리즈 표시는 제목 위에 두지 않고 접히는 상자를 쓴다"
author: Byunjongwon
date: 2026-12-14
branch: fix/ilgan-noel-series-box
cost: { minutes: 4, tokens: 27139 }
id: l-0e9a129b
scope: repo
status: active
src: agent
touches:
  - app/Language/en/Site.php
  - app/Language/ko/Site.php
  - app/Views/themes/ilgan-noel/DESIGN.md
  - app/Views/themes/ilgan-noel/board/view.php
  - app/Views/themes/ilgan-noel/components/sidebar.php
  - public/themes/ilgan-noel/css/style.css
  - tests/feature/IlganNoelThemeTest.php
  - app/Views/themes/ilgan-noel/board/list.php
  - app/Views/themes/ilgan-noel/components/noel_footer.php
  - app/Views/themes/ilgan-noel/components/paw.php
---

## Decided
계절 테마도 글 상세의 시리즈는 버튼 줄 아래 코어 상자를 그대로 쓴다. 사용자가 이전 상자를 원했기 때문이다.

## Tried and ruled out
승인 시안대로 제목 위에 시리즈 이름 한 줄을 두는 방식은 버렸다. 한 글이 여러 시리즈에 속해 운영 글에서 5줄까지 쌓였기 때문이다.

## Watch out
시안 화면을 옮길 때는 한 글이 여러 시리즈에 속한 샘플로 확인한다. 1개짜리 샘플로는 이 문제가 보이지 않았다(because 운영 데이터는 다대다).

In the code: `app/Views/themes/ilgan-noel/board/view.php`, `board/_series_nav`
