# Theme Design Brief: chacha (차차의 낮잠)

> 이 테마(`app/Views/themes/chacha/`, `public/themes/chacha/`) 전용 디자인 메모. 코어 시스템은 루트 [`/DESIGN.md`](../../../../DESIGN.md). 원본 시안은 `docs/theme-chacha/`(brief·checklist·mockup).

- **성격**: 고양이 차차가 낮잠 자는 기록장. 개인·가족 블로그형, 라이트 기본 + 다크 토글(`localStorage['cc-theme']`).
- **색(라이트)**: 배경 `#edf1ea`, 면 `#fbfcf8`, 먹 `#2f2a20`, 선 `#d6ddd0`, 오렌지 `#d97b2f`(글자는 `#a85414`), 초록 `#5c6b32`, 분홍 `#e58aa0`(포인트만), 흐린 글 `#68705f`.
- **색(다크)**: 배경 `#211812`, 면 `#2c2019`, 글 `#f2e7d8`, 오렌지 `#e8a05c`, 초록 `#a9b877`.
- **대비**: 오렌지 면 위 글자는 `--cc-on-orange`(먹색)만 쓴다. 시안의 `#fffaf0` 는 2.9:1 이라 쓰지 않는다. 서가 책등 색도 흰 글자 4.5:1 이상인 값만 쓴다.
- **글꼴**: 제호 Noto Serif KR 900 clamp(54px,9vw,86px), 글 제목 clamp(30px,4.6vw,46px), 본문 Pretendard 17.5px/1.92(TinyMCE 동일), 메타 13px.
- **모티프**: 발자국 배경(투명도 0.05 이하), 아치 프레임 히어로(900px, contain), 꼬리 곡선 구분선, 발자국 불릿(활성 카테고리·공지만), 푸터 얼굴(오렌지 링).
- **메뉴바**: 한 줄(홈 버튼·메뉴·여백·검색), 관리자 링크 없음. 목록·글 읽기에서만 카테고리를 메뉴바 안에 둔다. 모바일은 메뉴바 안에서 가로 스크롤.
- **홈**: 함께 읽을 글 2편(인기 글 우선, 모자라면 최신 글) → 최신 글 목차 → 광고 밴드 → 기록보관소 서가 → 최근 댓글 → 푸터(뉴스레터·RSS).
- **글 읽기**: 본문 + 우측 레일 280px(sticky): 목차 → 시리즈 → 최신 댓글 4건. 목차는 JS 가 h2·h3 로 만들고 제목이 없으면 숨김. 1020px 이하는 레일이 본문 아래로, 목차는 접힘.

## 광고 슬롯

- 모두 가로 밴드(`components/ad_slot`). 홈 피드(`feed`), 글 본문 상단. 비면 밴드째 숨긴다.

## 테마 뷰 오버라이드

- `board/list.php`, `board/view.php` 는 코어 뷰를 바탕으로 만든 테마 전용 뷰다. **코어 게시판 뷰를 고치면 여기도 함께 고친다.**
- 테마 뷰에서는 `model()` 을 못 쓴다(ThemeContentInspector). 레일 최신 댓글은 `BoardController` 가 블로그형 테마에만 `recentComments` 로 넘긴다.

## 쓰지 않는 것

- `main_top`/`main_bottom` 배너, `sub_left`·`sidebar` 슬롯(시안에 자리 없음).
