# Theme Design Brief: ilgan-noel (일간 크리스마스 특집호)

> 일간(`ilgan`) 지면에 계절을 입힌 시즌 테마. 매년 재사용한다. 원본 브리프·승인 시안은 `docs/theme-ilgan-noel/`.

## 운영

- 12/20 에 켜고 12/31 에 끈다(관리자 → 설정 → 테마에서 수동 전환). 롤백은 `ilgan` 선택.
- **특집 코너**: 글에 `크리스마스` 태그를 달면 홈에 최대 3개가 모인다. 없으면 구역째 숨는다.
- **연재 시리즈**: 공개 글이 있는 시리즈 최신 3개. 없으면 숨는다.
- 모토는 사이트 설명(`site_desc`) 설정을 그대로 쓴다.

## 토큰 (라이트 / 다크)

| 변수 | 라이트 | 다크 |
|------|--------|------|
| `--ix-paper` | `#f8f4ea` | `#0e1822` |
| `--ix-ink` | `#14161a` | `#ede8da` |
| `--ix-green` | `#1d4a37` | `#8fc7a8` |
| `--ix-red` | `#bc1f16` | `#ef7d6f` |
| `--ix-gold` | `#96690f` | `#d9b36a` |
| `--ix-green-panel` | `#173f30` | `#173f30` |

다크는 기기 설정(`prefers-color-scheme`)을 따라 `data-bs-theme` 로 전환한다.

## 규칙

- 제호 Noto Serif KR 900 최대 92px, 리드 44px, 글 제목 42px, 목록 제목 20px. 본문 Noto Sans KR 17px·행간 1.95·빨간 드롭캡.
- 장식은 가랜드 전구 점, 옅은 눈(`prefers-reduced-motion` 에서 끔), 푸터의 고양이 발자국 한 줄까지. 산타 클립아트 금지.
- 카테고리는 목록·글 읽기의 메뉴바에만 보인다. 메뉴바는 언제나 1줄(넘치면 가로 스크롤).
- 지면 구조(시안): 바깥 배경 위 1180px 종이 시트. 홈 리드와 글 제목·액션 바는 `top` 구역에서 전체 너비, 그 아래가 본문+300px 사이드바.
- 사이드바는 `components/sidebar` 에 화면별 순서를 넘긴다(광고·안내·시리즈·많이 읽은 글·태그). 푸터는 `components/noel_footer` 3단.
- 광고 슬롯 규칙은 일간과 같다(`themes/default/components/ad_unit`).

## 주의

- `board/list.php`·`board/view.php` 를 이 테마가 덮어쓴다. **코어 게시판 뷰를 고치면 여기도 함께 고친다.**

## Unresolved

- `thumbnail.png` 미제작 (다른 블로그형 테마와 같은 상태).
