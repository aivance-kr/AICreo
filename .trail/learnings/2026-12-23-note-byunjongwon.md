---
title: "소셜 로그인은 검증된 이메일만 기존 회원에 연동하고 관리자는 연동하지 않는다"
author: Byunjongwon
date: 2026-12-23
branch: feature/social-link-guard
id: l-178902b3
scope: repo
status: active
src: agent
touches:
  - app/Controllers/Front/SocialAuthController.php
---

## Decided
- 소셜 이메일이 기존 회원과 같을 때는 제공자가 이메일을 검증했다고 명시한 경우에만 연동한다. 이메일이 같다는 것만으로는 소유를 증명하지 못한다.
- 관리자 계정은 검증된 이메일이라도 연동하지 않는다. 이미 연결된 관리자는 그대로 로그인된다.
- 거부 안내는 회원과 관리자에게 같은 문구를 쓴다. 문구가 다르면 어떤 이메일이 관리자인지 드러난다.

## Tried and ruled out
- "기존 계정이 있으면 절대 연동하지 않고 로그인 후 연결하게 한다"는 방식은 쓰지 않았다. 로그인 후 소셜 계정을 연결하는 화면이 없어서 사용자가 연결할 길이 없어진다.

## Watch out
- 네이버는 검증 여부를 알려주지 않으므로 항상 미검증으로 본다. 네이버로 처음 오는 기존 회원은 원래 방법으로 로그인해야 한다.
- 카카오는 만료된 이메일도 내려주므로 유효와 인증 플래그가 모두 참이어야 한다.

In the code: app/Controllers/Front/SocialAuthController.php findOrCreateUser(), app/Libraries/OAuth/*Provider.php 의 email_verified, tests/feature/SocialAccountLinkTest.php
