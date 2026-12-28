# theme-chacha 시안 팩

jblove.net(미단재) 새 테마 "차차의 낮잠"(`chacha`) 시안과 구현 자료.

- `brief.md` — 컨셉·모티브 규칙·토큰·구조 규칙·구현 메모
- `checklist.md` — 구현 후 항목별 대조 계약. PR 전에 대조하고 이탈을 전부 보고할 것
- `mockup.html` — 승인된 시안(홈·목록·글 읽기·글쓰기·디자인 노트, 라이트/다크). 브라우저로 바로 열어볼 수 있고, 차차 이미지 2장이 data URI로 인라인돼 있다
- 차차 이미지 자산 2장(제호 옆 수채화 900×900, 푸터 정면 얼굴 원형 크롭 512×512)은 `mockup.html`에 data URI로 인라인돼 있으니, 테마 자산으로 쓸 때 거기서 추출해 `public/themes/chacha/` 아래에 파일로 둘 것

## Claude Code 시작 지시

AICreo 레포에서 dev 기준 새 브랜치를 만들어 `brief.md`와 `checklist.md`를 읽고 구현해줘. 기존 테마는 건드리지 말고 새 테마 폴더로만 추가해줘. 끝나면 checklist 항목별 대조표와 이탈 보고를 dev 대상 PR 본문에 넣어줘. 대조 전에 적용된 테마가 chacha인지 먼저 증명하고, 차이는 측정값으로 보고해줘.
