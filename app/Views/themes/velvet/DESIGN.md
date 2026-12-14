# Theme Design Brief: velvet (벨벳 소울)

> 이 테마(`app/Views/themes/velvet/`, `public/themes/velvet/`) 전용 디자인 메모. 코어 시스템은 루트 [`/DESIGN.md`](../../../../DESIGN.md). 시안·브리프: `docs/theme-velvet/`, 이슈 #736.

- **성격**: 90년대 슬로우잼과 네오소울 사이의 "늦은 밤 리스닝룸". 음표·헤드폰·네온 금지, 음악 장치(바이닐·트랙리스트·Side A/B·이퀄라이저)는 지면 장치로만 절제해 쓴다.
- **구조**: 서가(seoga) 복제 — 사이드바 없는 전폭 에디토리얼 그리드. 서가 뷰 변경 시 `board/*` 복사본은 함께 고친다.
- **색**: 라이트 배경 `#f6efe6`·잉크 `#2e1f18`·버건디 `#6e2438`·자두 `#47253a`·골드 `#c99a3f`(글자는 `#7d5510`). 다크는 자두빛 밤 `#1d1218`. 토큰은 `--vl-*`(wine=버건디, gold, plum).
- **글꼴**: 제호 Noto Serif KR 900 `clamp(54px,9vw,86px)`, 글 제목 `clamp(30px,4.6vw,46px)`, 본문 Pretendard 17.5px/1.92, 영문 소제목·트랙 번호 Playfair Display 이탤릭.
- **장치**: 바이닐 동심원(26초 1회전, 제호 옆·시리즈 디스크만), 홈 트랙리스트(번호+점선 리더+읽는 시간), 메뉴바 아래 이퀄라이저 구분선, 시리즈 Side A/B 라벨(순번 교대 — 시리즈 분류 데이터가 없어 장식).
- **모션**: `prefers-reduced-motion` 에서 모두 정지.

## 광고 슬롯

- 모두 가로 밴드(`components/ad_slot`), 최소 높이 예약. 사이드바 슬롯은 쓰지 않는다.
