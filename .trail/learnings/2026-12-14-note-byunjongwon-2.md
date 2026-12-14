---
title: "서가 테마 우측 레일은 목차를 시리즈 카드보다 위에 둔다"
author: Byunjongwon
date: 2026-12-14
branch: fix/seoga-toc-hidden
cost: { minutes: 1, tokens: 2568 }
id: l-0321924d
scope: repo
status: active
src: agent
touches:
  - app/Views/themes/seoga/board/view.php
---

## Decided
서가 테마 우측 레일은 목차를 맨 위에 둔다. 레일이 화면 높이로 고정되고 안에서 스크롤되기 때문에 아래 항목은 사실상 안 보인다.

## Tried and ruled out
시리즈 카드 뒤에 목차를 두는 배치는 버렸다. 시리즈 5개에 속한 운영 글에서 목차가 약 1만 px 아래로 밀려 사라진 것처럼 보였기 때문이다(because 카드마다 회차 목록이 전부 펼쳐진다).

## Watch out
상세 화면은 여러 시리즈에 속한 글로 확인한다. 1개짜리 샘플로는 재현되지 않는다(because 운영 데이터는 다대다).

In the code: `app/Views/themes/seoga/board/view.php`, `.sg-rail`, `.sg-toc`
