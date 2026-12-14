---
title: "다크모드 로고는 별도 업로드 대신 CSS 색 반전으로 처리한다"
author: Byunjongwon
date: 2026-12-14
branch: feature/issue-738
cost: { minutes: 1, tokens: 2213 }
id: l-bd157bbf
scope: repo
status: active
src: agent
touches:
  - public/themes/seoga/css/style.css
  - public/themes/ilgan-noel/css/style.css
---

## Decided
서가·일간-노엘 다크모드에서 업로드 로고 이미지를 invert + hue-rotate 로 반전한다, because 로고가 먹색 글자에 주홍 점 구성이라 반전해도 주홍 계열이 유지되고, 설정·마이그레이션·관리 화면을 늘리지 않아도 되기 때문이다.

## Tried and ruled out
글자색만 바꾸는 방법은 버렸다, because 사이트 이름이 로고 이미지 안에 들어 있어 CSS 글자색이 닿지 않는다. 다크 전용 로고 업로드 설정은 만들지 않았다, because 이번 문제에는 범위가 과하다.

## Watch out
원래 밝은 색 로고를 올리면 다크모드에서 거꾸로 어두워진다, because 필터가 로고 색을 가리지 않고 반전한다. 그런 사이트가 생기면 다크 전용 로고 설정을 검토한다.

In the code: public/themes/seoga/css/style.css, public/themes/ilgan-noel/css/style.css
