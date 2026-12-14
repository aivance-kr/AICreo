# seoga(서가) 테마 시안

- `brief.md` — 구현 브리프 (이슈 #712 본문과 동일, 보완 사항은 이슈 댓글 참조)
- `mockup.html.gz.b64` — 시안 HTML(홈·목록·글 읽기·디자인 노트, 이미지 제외본)을 gzip+base64로 담은 파일

시안 열기:

```sh
base64 -d mockup.html.gz.b64 | gunzip > mockup.html
open mockup.html
```

구현이 끝나면 이 폴더는 지워도 된다.
