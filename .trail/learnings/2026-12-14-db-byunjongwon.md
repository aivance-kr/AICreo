---
title: "로컬 화면 확인용 DB는 환경변수로 덮어써지지 않는다"
author: Byunjongwon
date: 2026-12-14
branch: feature/ilgan-noel-mockup-fidelity
cost: { minutes: 1, tokens: 2653 }
id: l-0d60258d
scope: repo
status: active
src: agent
touches:
  - app/Language/en/Site.php
  - app/Language/ko/Site.php
  - app/Views/themes/ilgan-noel/DESIGN.md
  - app/Views/themes/ilgan-noel/board/list.php
  - app/Views/themes/ilgan-noel/board/view.php
  - app/Views/themes/ilgan-noel/components/noel_footer.php
  - app/Views/themes/ilgan-noel/components/paw.php
  - app/Views/themes/ilgan-noel/components/sidebar.php
  - app/Views/themes/ilgan-noel/layouts/main.php
  - app/Views/themes/ilgan-noel/pages/home.php
---

## Decided
시안 비교처럼 샘플 데이터가 필요하면 테스트 DB에 넣고, 워크트리의 .env 사본에서 기본 DB 이름을 잠시 바꾼 뒤 원복한다. 개발 DB를 더럽히지 않기 때문이다.

## Tried and ruled out
실행 때 환경변수로 DB 이름만 덮어쓰는 방식은 버렸다. 개발 서버가 계속 개발 DB를 읽었고, 같은 방식으로 돌린 마이그레이션이 개발 DB에 적용되는 결과가 났다(because .env 값이 그대로 쓰였다).

## Watch out
샘플 데이터를 남긴 테스트 DB는 전체 테스트를 대량 실패시킨다(47건 fails with 남은 활성 테마 설정 등). 끝나면 테스트 DB를 비운다.

In the code: `app/Config/Database.php`, database.default.database
