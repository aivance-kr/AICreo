# 벨벳 소울 (velvet) 테마 시안

jblove.net(미단재)용 R&B 리스닝룸 테마 "벨벳 소울"의 승인 시안과 구현 브리프다. 2026-12-14 승인, 이슈 #736.

- `brief.md` — 구현 브리프 전문 (승인된 기본안, 색 토큰·서체·지면 규칙, 헤더·메뉴바 실제 구조, 기능·글쓰기 체크리스트, 구현 메모, 검증 항목)
- `mockup.html` — 시안 단일 파일 (홈·목록·글 읽기·디자인 노트 4탭, 라이트·다크 토글). 브라우저로 바로 열면 된다. 차차 수채화 이미지는 파일 안에 내장돼 있다.

Claude Code 착수 문장: "feat/theme-velvet 브랜치에서 docs/theme-velvet/brief.md와 mockup.html, 이슈 #736을 읽고 구현해줘. PR 대상은 dev."

구현 원칙: 새 테마 폴더 `app/Views/themes/velvet/` + `public/themes/velvet/css/`로만 추가하고 기존 테마는 무수정, 롤백은 관리자 테마 전환. 시안 샘플 데이터 하드코딩 금지.
