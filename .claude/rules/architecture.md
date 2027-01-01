---
paths:
  - "app/Libraries/**/*.php"
  - "app/Controllers/**/*.php"
  - "app/Config/**/*.php"
  - "app/Views/themes/**/*.php"
  - "public/themes/**"
---

# Architecture

## Theme system

`ThemeView` (`app/Libraries/ThemeView.php`) replaces CI4's default renderer. View lookup order:

1. `app/Views/themes/{active_theme}/{view}.php`
2. `app/Views/themes/default/{view}.php`
3. `app/Views/{view}.php` (admin views, content views — not themed)

The active theme is stored in `settings.active_theme` (cached). Add a new theme by placing files under `app/Views/themes/{name}/` and `public/themes/{name}/`, overriding only what differs from default. `Config/Services.php` wires `ThemeView` as the shared renderer.

## BaseController — global data injection

Every controller extends `BaseController`. `initController()`, which runs on every request, injects the following into `$this->viewData`:

- `$settings` — site-wide key-value settings (cached)
- `$menus` — navigation tree (cached)
- `$authUser` — session-based user info (id, nickname, role, loggedIn)
- `$subLeftBanners` — active sidebar banners (cached, skipped on admin paths)
- `$activePopups` — active popups for the current URI (cached)
- `$unreadInquiries` — unread inquiry count (admin role only)

Controllers use `$this->render('view/path', $extraData)` — automatically merges with `$viewData`.

## Auth & routing

- Auth filter alias: `auth` → `App\Filters\AuthFilter`
- Usage: `['filter' => 'auth:member']` or `['filter' => 'auth:admin']`
- All `/admin/*` routes require `auth:admin`
- The dynamic-page catch-all `(:segment)` must always come last in `Routes.php`

## 로그인·응답 보안

- 비밀번호 로그인은 `App\Libraries\LoginThrottle` 이 15분 구간으로 제한한다: 같은 접속자(IPv6 는 /64)·같은 계정 10회, 같은 접속자 전체 50회. 계정 단위로만 잠그지 않는 이유는 남이 일부러 틀려 주인을 잠글 수 있기 때문이다. 카운터는 캐시에 있어 `cache:clear` 하면 초기화된다. 읽기·증가는 MySQL `GET_LOCK` 안에서 해 동시 요청이 제한을 넘지 못하고, 계정은 입력한 이메일이 아니라 찾은 회원 번호로 센다(DB 가 `é`·`e` 를 같게 보기 때문).
- 비밀번호를 바꾸는 코드는 `users.session_version` 도 올려 다른 기기의 로그인을 끊는다. 2단계 인증을 기다리는 로그인도 시작할 때의 값(`twofa_session_version`)과 다르면 끝난다.
- 보안 헤더는 `SecurityHeadersFilter`(required before·after)가 붙인다. CSP 는 `frame-ancestors`·`base-uri` 만 쓴다(테마·광고·에디터의 인라인 스크립트 때문에 스크립트 출처는 제한하지 않음). HSTS 와 쿠키 `Secure`(`Config\Cookie` 생성자)는 HTTPS 요청일 때만 붙는다. Apache 가 직접 주는 정적 파일에는 적용되지 않는다.

## CSRF exceptions

The following paths accept POST without a CSRF token (editor / media upload), excluded in `Config/Filters.php`:
- `board/image-upload`
- `admin/media/upload`

`board/video-upload` is **not** exempt: it checks the token and returns the next one as `csrf_hash`.

## Caching strategy

Uses CI4 file cache for:
- `site_settings` — full settings key-value map (`SettingModel`)
- `nav_menus` — menu tree (`MenuModel`)
- `active_banners_{position}` — banners per position (`BannerModel`)
- `active_popups` — all active popups + page URL mapping (`PopupModel`)

Model callbacks (`afterInsert/Update/Delete`) invalidate the corresponding cache keys on admin writes. Banner/popup expiry is checked in PHP against the cached data, so no time-based cache invalidation is needed.

## Social login (OAuth)

Consists of an `AbstractOAuthProvider` base class and `GoogleProvider`, `NaverProvider`, `KakaoProvider`. `OAuthFactory::create(string $provider)` resolves the provider. Keys live in `Config/OAuth.php` (read from `.env`).

## File uploads

| Class | Use |
|-------|-------|
| `FileUploader` | Post attachments — extension whitelist, max 10 MB, random hex filename |
| `ImageUploader` | Banner / popup images — images only, max 2 MB |
| `MediaUploader` | Admin media library — images max 5 MB, mp4 max 10 MB (library screen only), stores paths in the `media` table |
| `EditorVideoUploader` | Post body mp4 — logged-in members, max 10 MB |

### 미디어 라이브러리 — 게시판 이미지 탭·사용 중 삭제 방지

- `/admin/media?source=board` 탭은 `App\Libraries\BoardImageLibrary` 가 `public/uploads/board/images/` 를 직접 훑어(`thumbs/` 제외, 최신순) 글 첨부 이미지(`post_files` 에서 원래 이름·글 번호)와 에디터 본문 이미지(DB 기록 없음)를 함께 보인다. 삭제는 DB id 가 없어 `POST admin/media/board/delete`(`path`)로 하고, 경로는 그 폴더 안 실제 이미지 파일만 허용한다(`normalize()`).
- 미디어·게시판 이미지 모두 삭제 전 `App\Libraries\ImageUsage::find()` 로 사용처를 찾고, 있으면 삭제하지 않고 사용처를 에러 메시지로 보인다. 대상: 글 본문·서명, 글 첨부(글이 남아 있을 때), 페이지 본문·OG 이미지, 배너, 팝업(이미지·본문), 사이트 설정 값, 서명, 광고 코드. 휴지통 글·페이지도 사용 중으로 본다. 본문은 `uploads/...` 상대 경로(및 썸네일 경로) 문자열 포함 여부로 판단하므로 주소 형태와 무관하다. 이미지 경로를 저장하는 새 테이블·컬럼을 만들면 `ImageUsage` 에도 추가한다.

### 본문 동영상

- 글 본문은 `<video>`·`<source>` 를 허용한다(`HtmlSanitizer`, 저장·출력 두 번 정화). 주소는 https 와 사이트 내부 경로만(`HttpsOrLocalUri`), `autoplay`·`on*` 은 제거한다. 허용 속성을 바꾸면 `HtmlSanitizer::DEFINITION_REV` 를 올리고 `board/write.php` 의 `extended_valid_elements` 도 맞춘다.
- mp4 는 에디터의 동영상 버튼(`public/js/editor-video.js`, 로그인 회원만 보임)으로 올린다: `POST board/video-upload` → `EditorVideoUploader`(확장자+서버 판별 MIME, 규칙은 `VideoFile`). 회원당 시간당 `BoardController::VIDEO_HOURLY_LIMIT` 개(캐시 카운터). 대표 이미지는 브라우저가 1초 지점(2초보다 짧으면 중간)을 캡처해 `board/image-upload` 로 올리고, 캡처할 수 없는 코덱이면 대표 이미지 없이 넣는다. 본문에는 사이트 안 경로만 넣는다.
- 파일은 본문 이미지와 같은 `uploads/board/images/Y/m/` 에 두어 `/admin/media?source=board` 에서 보고 지운다(사용 중이면 막음). 글을 지워도 파일은 남고 자동 고아 정리는 없다.
- 최대 크기 10MB 는 운영 PHP 의 `upload_max_filesize` 에 맞춘 값이다. 올리려면 `VideoFile::MAX_SIZE` 와 안내 문구, 서버 설정을 함께 바꾼다.
- 미디어 라이브러리 화면만 `allow_video=1` 을 보내 mp4 를 받는다. 이미지를 고르는 화면(설정·서명·페이지)의 업로드는 이미지만 받고, 선택 모달 목록(`admin/media/list`)에서도 동영상을 뺀다.

### 썸네일

- `App\Libraries\Thumbnail` 이 업로드 시 GD 로 썸네일(긴 변 400px)을 `원본폴더/thumbs/원본파일명` 에 만든다 (jpg·png·webp. gif·svg 제외). 세 업로더와 에디터 본문 업로드(`EditorImageUploader`)가 모두 호출한다.
- 긴 변이 400px 이하이거나 썸네일이 원본보다 작지 않으면 만들지 않는다. 화면에서는 `thumb_url($path)` (`image_helper.php`)가 썸네일이 있으면 썸네일, 없으면 원본 주소를 돌려준다. 목록·미리보기(게시글 첨부, 관리자 미디어·배너·팝업 목록)에 쓴다.
- 에디터 본문 이미지(`POST board/image-upload` → `EditorImageUploader`)는 목록용 썸네일과 별개로 **본문 표시용 사본(가로 1400px 이하, `Thumbnail::DISPLAY_WIDTH`)** 을 `원본폴더/display/원본파일명` 에 만들고, 본문에는 그 주소(가로 1400px 이하라 없으면 원본)를 넣는다. 화면 폭은 `post-content.css` 가 `.post-content img[src*="/uploads/board/images/"]` 에 `max-width: 700px` 로 맞춘다 — 파일을 2배로 만들어 두는 이유는 레티나 화면에서 700px 파일이 뭉개져 보이기 때문이다. GD 축소는 `imagecopyresampled`(이 서버 GD 는 `imagescale` 의 `IMG_BICUBIC` 이 false 를 돌려줌), 표시용 사본 JPEG 품질은 92. 목록 썸네일 추출(`content_thumb_url`)은 `display/` 주소를 같은 원본의 `thumbs/` 로 바꾼다. 글 보기에서 본문 이미지를 누르면 `public/js/post-image-viewer.js` 가 `display/`(또는 `thumbs/`)를 뺀 원본을 레이어로 띄운다(링크로 감싼 이미지는 제외, Esc·배경 클릭으로 닫기). 에디터 이미지는 DB 기록이 없어 글 삭제 시 파일이 남는다. `thumbnails:generate` 는 `display/` 를 만들지 않는다. `Thumbnail::isThumbPath()` 는 `thumbs/`·`display/` 를 모두 사본으로 보므로 미디어 라이브러리 게시판 이미지 탭·`thumbnails:generate` 가 사본을 원본처럼 다루지 않고, `ImageUsage` 는 `display/` 주소도 사용 중으로 판정한다.
- 원본 삭제 시 `Thumbnail::remove()` 로 썸네일·표시용 사본도 지운다.
- 기존 파일 일괄 생성: `php spark thumbnails:generate [--force]` (`public/uploads` 전체, 이미 있으면 건너뜀).

### aimago 연동 (선택 — 이미지 업로드 전체)

- `.env` 에 `aimago.apiKey` 가 있으면 세 업로더(`MediaUploader` 미디어, `ImageUploader` 배너·팝업, `FileUploader` 게시글 이미지 첨부, `EditorImageUploader` 에디터 본문 이미지)가 jpg·jpeg·png·webp 를 aimago(이미지 처리 데몬, AIMago 저장소)로 처리한다. 비어 있으면 위 GD 썸네일 방식 그대로다. gif·svg 와 이미지가 아닌 첨부는 계속 기존 방식이다.
- 공용 흐름은 `AimagoImageProcessor::process()`: `move` 로 스테이징(`aimago.stagingPath`, 기본 `writable/aimago-staging`)에 옮김 → `AimagoClient::process()`(원본 `original` 긴 변 4000px 이하로만 축소, 원본이 400px 보다 크면 썸네일 `thumb` 를 `thumbs/` 에, 에디터 본문 이미지는 가로 1400px 초과면 표시용 `display` 를 `display/` 에) → 저장 콜백(미디어·첨부는 DB insert, 배너·팝업은 없음 — 컨트롤러가 경로를 저장) → 스테이징 원본 삭제(실패해도 `finally` 에서 삭제). EXIF 등 메타데이터는 결과에 남지 않고, 저장 크기·MIME 은 aimago 결과를 쓴다.
- `request_id` 는 `{접두어}_{저장 파일명 hex}` — 접두어는 `media`, 폴더 이름(`banners`·`popups`), `post{글 번호}`, `editor`. 업로드 레코드의 저장 파일명과 같아 양쪽 로그를 맞춰 본다.
- 재시도(`AimagoClient`, 요청당 최대 1회): 503 은 `Retry-After`(최대 5초) 뒤 같은 요청, 504·연결 오류는 `overwrite: true` 로, 그 밖의 오류는 재시도 없음. 실패하면 저장하지 않고 업로더의 기존 에러 형식으로 재업로드를 안내한다(첨부는 파일별 에러, 글은 저장됨). 로그는 `[Aimago]` 로 request_id·상태·코드만 남긴다(키·경로 제외).
- 결과 디렉터리는 aimago 가 `create_dirs: true` 로 만든다(0775, setgid). `public/uploads/{media,banners,popups,board/images}` 는 그룹 `www-data` 쓰기 가능 + setgid 여야 하고(aimago `AIMAGO_DEST_ROOTS`), 스테이징은 aimago 가 읽을 수 있어야 한다(`AIMAGO_SRC_ROOTS`). 운영 서버는 aimago runbook 을 따른다.
- 운영 적용 절차(디렉터리 권한·처리 확인·`.env`·크론·끄기): `docs/aimago-deploy.md`. aimago 허용 루트·systemd 경로는 AIMago 저장소 runbook 이 맡는다.
- PHP 가 만드는 업로드 디렉터리는 `UploadDir::ensure()` 가 umask 와 무관하게 0775 로 맞춘다 — GD 경로가 먼저 만든 월별·`thumbs` 디렉터리에도 aimago 가 써야 하기 때문.
- 스테이징 정리: `php spark aimago:clean-staging [--hours 24]` — **연동을 켠 서버는 crontab 에 하루 1회 이상 등록한다** (예: `0 * * * * cd /path/to/app && php spark aimago:clean-staging >> /dev/null 2>&1`).
- 실제 인스턴스 테스트: `tests/feature/AimagoLiveTest.php` 는 `AIMAGO_TEST_API_KEY`·`AIMAGO_TEST_ROOT`(·`AIMAGO_TEST_SOCKET` 또는 `AIMAGO_TEST_URL`)가 있을 때만 돈다.

## DB schema summary

```
users               — member / admin roles, social login fields
settings            — key-value site settings (active_theme, smtp, etc.)
menus               — 2-level navigation tree
pages               — slug-based dynamic pages
boards / posts / post_files / post_comments  — board system
inquiries           — inquiry form submissions
banners / popups / popup_pages               — marketing overlays
media               — media library
series              — 연재 묶음 (slug·title·description·status)
post_series         — 글↔시리즈 다대다 피벗 (PK series_id+post_id, series_order NULL 허용)
```

## 휴지통(소프트 삭제)

- `posts`·`post_comments`·`pages` 는 `deleted_at` 소프트 삭제다. 삭제하면 `deleted_at` 만 채워지므로 **첨부 파일(디스크 포함)·시리즈 소속(`post_series`)은 그대로 남고**, 복원은 `deleted_at` 만 비운다. 공개 목록·RSS·sitemap·검색·캐시 훅은 모델의 소프트 삭제 필터로 삭제 항목을 자동 제외한다. 모델 밖에서 `db->table('posts')` 등으로 직접 조회할 때는 `deleted_at IS NULL` 을 직접 건다.
- `App\Libraries\TrashManager` 가 목록·복원·영구 삭제·만료 비우기를 맡는다. 글을 영구 삭제할 때만 첨부 파일·댓글·공감·조회 기록·시리즈 소속을 함께 지운다. 컨트롤러는 삭제 시 `deleteByPost()` 를 부르지 않는다.
- 관리자 화면: `/admin/trash`(글·댓글·페이지 탭, 복원, 영구 삭제).
- 자동 비움: `php spark trash:empty [--days 30]` 가 보관 기간(기본 30일, `TrashManager::RETENTION_DAYS`)이 지난 항목을 영구 삭제한다. **서버 crontab에 하루 한 번 등록해야 한다** (예: `0 4 * * * cd /path/to/app && php spark trash:empty >> /dev/null 2>&1`). 없으면 휴지통이 비워지지 않는다.
- WP 가져오기 롤백(`wp:import:rollback`)은 휴지통을 거치지 않고 영구 삭제한다.

## 시리즈(연재)

- 한 글은 여러 시리즈에 속할 수 있다(`post_series` 피벗). 외래 키는 없고, 시리즈 삭제 시 `SeriesModel` 이 피벗 행만 지운다(글은 남음).
- 글 상세 상단의 시리즈 상자(`board/_series_nav.php`)는 속한 시리즈마다 하나씩 `SeriesModel::navigationsForPost()` 가 만든다. 캐시 키는 시리즈 단위 `series_nav_{id}` 하나이고 현재 위치·이전·다음은 매번 계산한다. `PostModel` 의 update/delete 훅과 `SeriesModel` 의 소속 변경 메서드가 해당 시리즈 캐시를 지운다.
- 하단의 글 번호 기준 이전/다음 글(`getPrevious`/`getNext`)은 시리즈와 무관하게 그대로 둔다 — 두 내비게이션은 역할이 다르다.
- 시리즈 관리는 `/admin/series`(수정 화면에서 글 검색·번호 일괄 입력으로 글 추가), 글에 지정은 운영자만 글쓰기·수정 화면에서 체크박스+순서(비우면 맨 뒤), 공개 목록은 `/series`, 소개 페이지는 `/series/{slug}`.
- 글쓰기·수정 화면의 "AI 추천" 버튼은 `POST board/series-suggest`(운영자 전용)로 `GroqSeriesService`(`service('groqSeries')`, `GROQ_API_KEY` 공유)에 제목·본문과 `SeriesModel::suggestionCandidates()` 를 보내 어울리는 시리즈를 체크해 준다. 저장은 하지 않으며 후보에 없는 번호는 걸러낸다.

## 글 수정 이력

- `post_revisions` 테이블(글·저장한 사용자·제목·본문·메타 설명). `Front\BoardController::update()` 가 제목·본문·메타 설명이 실제로 바뀌었을 때만(`PostRevisionModel::changed()`) 덮어쓰기 **직전** 상태를 `PostRevisionModel::record()` 로 남긴다. 글당 `MAX_PER_POST`(50)개를 넘으면 오래된 것부터 지운다. 글 삭제(소프트)는 이력을 건드리지 않는다.
- 운영자 전용 화면: 글 수정 화면의 "수정 이력" 링크 → `/admin/posts/{id}/revisions`(목록), `.../revisions/{rid}`(현재 글과 줄 단위 비교 — `App\Libraries\LineDiff`), `POST .../restore`(복구). 복구는 `PostRevisionModel::restore()` 가 복구 직전 글을 새 이력으로 남긴 뒤 글을 덮어쓴다.

## 글 AI 제안

- 글쓰기·수정 화면의 "AI 제안" 버튼(운영자 전용)은 `POST board/ai-suggest` → `GroqPostAssistService`(`service('groqPostAssist')`, `GROQ_API_KEY` 공유, 타임아웃 5초)로 요약(메타 설명)·태그 후보·제목 후보를 받는다. 저장은 하지 않으며, 화면에서 "적용"을 누른 항목만 입력란에 채우고 폼 저장 때 반영된다.
- 모델 응답은 `strip_tags`·길이(요약 160자, 태그 5개·30자, 제목 3개)·개수 제한을 거쳐 돌려주고, 화면은 `textContent` 로만 출력한다. 실패하면 컨트롤러가 안내 문구를 돌려준다.
- 메타 설명은 `posts.meta_desc`(운영자 입력, 300자). 비어 있으면 글 상세의 메타 설명은 기존처럼 본문 앞부분(`post_excerpt`)을 쓴다.

## IP 차단

- `blocked_ips` 테이블 + `BlockedIpFilter`(전역 before)가 차단 IP의 모든 요청을 403으로 막는다.
- 자동 차단: `php spark ip:auto-block` — 최근 3시간 방문 로그에서 1시간 안에 404(`page_visits.is_not_found=1`)를 3회 이상 낸 IP를 30일간 차단하고, 만료된 차단을 정리한다. **서버 crontab에 1시간마다 등록해야 한다** (예: `0 * * * * cd /path/to/app && php spark ip:auto-block`).
- 즉시 차단: 404 로 스캐너 전형 경로(`*.php`·`.phtml`·`.asp(x)`·`.jsp`·`.cgi`, `wp-admin`·`wp-login`·`xmlrpc`·`.env`·`.git`)를 요청한 IP 는 `NotFoundVisitExceptionHandler::isScannerPath()` 가 그 즉시 30일 차단한다(cron 대기 없음). 방문자 브라우저를 이용한 오차단 방지로 Referer·Sec-Fetch-Site 헤더가 있거나 `admin/*` 인 요청은 즉시 차단하지 않고 일배치에 맡긴다. `wp-content/uploads/*.jpg` 같은 정적 파일은 옛 글의 깨진 링크일 수 있어 제외.
- 수동 차단: 관리자 일별 방문기록(`/admin/stats/day/{date}`)의 IP별 차단 버튼.
- 이동 경로 통계(`/admin/stats/paths`): 순수 클래스 `App\Libraries\PathAnalyzer` 가 `page_visits`(IP+UA, 30분 무활동=새 세션)로 진입·이탈·페이지 간 이동·경로를 집계한다. 스키마 변경 없음, 10분 캐시. 이식 방법은 `docs/analytics-paths-porting.md`.
- 404 표시는 `NotFoundVisitExceptionHandler`가 한다(404는 일반 after 필터가 돌지 않고, 라우트 미매칭 주소는 before 필터도 돌지 않기 때문).
- Cloudflare 뒤에서 실제 접속자 IP 를 받도록 `Config\App` 생성자가 `proxyIPs` 에 `App\Libraries\CloudflareIps` 대역(`CF-Connecting-IP`)을 등록한다. 엣지 IP 가 아닌 곳에서 온 요청의 헤더는 무시된다. Cloudflare 대역이 바뀌면 `CloudflareIps::RANGES` 를 갱신한다.
- `BlockedIpModel::block()` 은 Cloudflare 엣지 IP 를 차단하지 않고 `false` 를 돌려준다(정상 방문자 오차단 방지).
- 구글봇 대역(`BlockedIpModel::GOOGLEBOT_RANGES`)과 `.env` 의 `security.ipWhitelist`(쉼표 구분, 단일 IP 또는 CIDR — `App\Libraries\IpRange`)에 든 IP 는 `BlockedIpModel::block()` 이 차단하지 않고 `isBlocked()` 도 항상 false 를 돌려준다(기존 차단 행도 무시). IP 는 공개 저장소에 커밋하지 않고 서버 `.env` 에만 둔다.

## 관리자 활동 로그

- `admin_logs` 테이블(관리자·동작·대상 종류/번호·요약·IP·시각). `AdminLogModel::record()` 가 현재 세션 사용자와 요청 IP 를 채워 남긴다. 컨트롤러에서 쓰기 동작 직후 호출한다(글·페이지·설정·회원·차단 IP, 글 수정 이력 복구). 자동 IP 차단 등 사람이 아닌 동작은 기록하지 않는다.
- **민감 값은 남기지 않는다.** 설정은 값이 아니라 변경한 항목 이름만(`AdminLogModel::keysSummary()`), 회원은 이메일과 "무엇을 바꿨는지"만 적는다. 요약은 255자로 잘린다.
- 조회: `/admin/logs`(대상·동작 필터, 요약·IP·이름 검색). 정리: `php spark admin-logs:purge [--days 180]` — **서버 crontab에 하루 1회 등록한다** (예: `0 4 * * * cd /path/to/app && php spark admin-logs:purge`).

## 예약 발행

- `posts.publish_at`(TIMESTAMP NULL)이 있으면 예약 글이다. 저장 시 `is_active=0` 이라 공개 목록·RSS·sitemap 쿼리에는 원래 걸러진다. 예약 입력은 운영자 전용(글쓰기·수정 화면의 `publish_at`), 미래 시각만 유효하다(`PostModel::normalizePublishAt()`).
- 이 저장소에는 `Config/Tasks.php` 스케줄러가 없다. `php spark posts:publish-scheduled` 가 시각이 지난 글을 공개하고 `publish_at` 을 비운다. **서버 crontab에 1분마다 등록해야 한다** (예: `* * * * * cd /path/to/app && php spark posts:publish-scheduled`).
- 공개 처리는 `PostModel::update()` 경유라 `seo_sitemap`·`seo_feed`·관련 글·시리즈 캐시 훅이 돈다. 관리자 숨기기/노출 토글은 예약을 풀고 즉시 반영한다.
- 화면·RSS·JSON-LD·아카이브의 날짜는 모두 `posts.created_at` 이다. 예약 시각이 지나 공개되면 `created_at` 을 예약 시각으로 바꾼다(`PostModel::releaseChanges()`). 그래서 목록과 이전/다음 글은 글 번호가 아니라 `created_at`, `id` 순이다 — 새 목록 쿼리는 `PostModel::newestFirst()` 를 쓴다.

## 뉴스레터 구독

- 테이블: `subscribers`(이메일·상태 pending/confirmed/unsubscribed·확인/해지 토큰), `newsletter_deliveries`(발송 큐: post_id+subscriber_id 유일, `sent_at` NULL 이면 미발송), `posts.newsletter_enqueued_at`(글당 한 번만 큐에 올리는 표식).
- 신청 `POST /newsletter/subscribe`(푸터 폼 한 곳 — default·blog 는 `components/footer`, 나머지 테마는 공용 `site_footer_info`, 허니팟 `website`, IP당 시간당 5회·이메일당 2회 제한) → 확인 메일 → `GET /newsletter/confirm/{토큰}` 으로 구독 완료. 확인 전 주소에는 발송하지 않는다. 해지는 `/newsletter/unsubscribe/{토큰}`(GET 원클릭, 메일 앱의 `List-Unsubscribe-Post` POST 도 같은 주소). 해지하면 미발송 큐도 지운다. 두 경로는 방문 로그에서 제외한다(주소에 토큰이 있음).
- 큐 적재: `PostModel::enqueueNewsletter` 훅(afterInsert/afterUpdate)이 글이 **공개 + 비밀글 아님 + 공개 게시판 + 쓰기 권한이 admin 인 게시판**일 때 그 시점의 확인된 구독자만 큐에 올린다. 회원·비회원이 쓸 수 있는 게시판 글은 제외(구독자 스팸 통로 방지). 예약 글은 `posts:publish-scheduled` 가 공개할 때, 숨김 글은 노출로 바꿀 때 올라간다. WP 가져오기 글은 가져올 때 표식을 채워 제외한다.
- 발송: `php spark newsletter:send [--limit 50]` 가 큐에서 한 번에 `--limit` 건만 보낸다. 실패한 건은 `sent_at` 이 비어 있어 다음 실행에서 다시 시도한다. 요청 사이클에서는 발송하지 않는다. 메일은 `.env` 의 `brevo.apiKey` 가 있으면 Brevo HTTP API(`App\Libraries\BrevoMailer`, 문의 알림도 같음), 없으면 `email.*`(SMTP)를 쓴다. 발신 주소는 `email.fromEmail`(비면 사이트 설정 이메일)이며 Brevo 사용 시 인증된 주소여야 한다.
- 관리자: `/admin/subscribers`(상태·이메일 검색, CSV 내보내기, 구독 처리·해지, 확인 대기 주소의 확인 메일 재발송, 삭제). 재발송은 발송 실패를 화면에 알린다. 단, `brevo.apiKey`·`email.*` 없이 `mail()`(로컬 postfix)을 쓰면 큐 접수만 되어도 성공으로 보이므로 실제 도착 여부는 서버 `/var/log/mail.log` 로 확인한다.

### 서버 crontab 등록 (필수)

배포 후 서버에서 `crontab -e` 로 아래를 **1분마다** 등록한다. 이게 없으면 큐에 쌓이기만 하고 메일이 나가지 않는다.

```
* * * * * cd /path/to/app && php spark newsletter:send >> /dev/null 2>&1
```

- `/path/to/app` 은 서버의 실제 앱 경로, `php` 는 PHP 8.5 CLI 의 전체 경로(예: `/usr/bin/php8.5`)로 바꾼다. 크론은 PATH 가 짧아 `php` 가 다른 버전을 가리킬 수 있다.
- 웹 서버와 같은 사용자로 등록한다(`writable/` 로그·캐시 권한 문제 방지). 예: `sudo crontab -u www-data -e`.
- 1분 주기에 한 번 50건이므로 시간당 최대 3,000건이다. 구독자가 많으면 `--limit 200` 처럼 올리되 SMTP 업체의 발송 한도를 넘지 않게 한다.
- 이전 실행이 길어져 겹쳐도 `newsletter_deliveries` 의 (글, 구독자) 유일키 덕에 큐는 중복되지 않지만, 같은 건을 두 프로세스가 동시에 보내 중복 메일이 나갈 수 있다. 겹침이 걱정되면 `* * * * * cd /path/to/app && flock -n /tmp/newsletter.lock php spark newsletter:send >> /dev/null 2>&1` 로 등록한다.
- 로그: 발송 실패는 `writable/logs/` 에 `[Newsletter]` 로 남는다(주소는 마스킹). 기능 점검은 수동으로 `php spark newsletter:send` 를 한 번 실행해 "완료: 발송 N건, 실패 M건" 이 나오는지 본다.
- 예약 발행(`posts:publish-scheduled`, 1분)·IP 자동 차단(`ip:auto-block`, 1시간)과 별개의 줄이다.

## 관리자 2단계 인증(TOTP)

- 관리자 본인이 `/admin/security` 에서 켠다: QR(서버에서 SVG 생성, 시크릿이 외부로 나가지 않음) 스캔 → 앱의 6자리 코드 확인 → 복구 코드 8개 발급(그때 한 번만 표시). 끄기·복구 코드 재발급은 인증 코드(끄기는 비밀번호도) 재확인.
- 켠 관리자는 비밀번호·소셜 로그인 모두 `BaseController::finishLogin()` 에서 세션(`user_id`)을 만들지 않고 `twofa_user_id` 만 둔 채 `/auth/2fa` 로 보낸다(5분 유효). 코드가 맞으면 `startSession()` 이 세션을 완성한다. 로그인 경로를 새로 만들면 반드시 `finishLogin()` 을 거칠 것.
- `StaleSessionFilter`(전역 before)가 매 요청 계정을 읽어 삭제·정지됐거나 `role`·`session_version` 이 세션 값과 다르면 로그아웃시킨다. 역할을 세션에 바로 맞추지 않는 이유는 승격된 회원이 2단계 인증 없이 관리자가 되기 때문이다. 로그인 세션을 흉내 내는 테스트는 그 번호의 회원이 DB 에 있어야 한다(`createMember()`). 계정의 다른 로그인을 모두 끊으려면 이 값을 올린다(소셜 연동이 비밀번호 삭제와 함께 쓴다).
- 로직은 `App\Libraries\TwoFactor`(spomky-labs/otphp, bacon/bacon-qr-code). 시크릿은 CI4 Encrypter 로 암호화해 `users.totp_secret` 에, 복구 코드는 SHA-256 해시만 `totp_recovery_codes` 에 저장한다. 같은 코드 재사용 불가(`totp_last_step`), 연속 5회 실패 시 15분 잠금(`totp_locked_until`), 시크릿·코드는 로그에 남기지 않는다.
- **배포 전 서버 `.env` 에 `encryption.key` 필수**(`php spark key:generate`). 없으면 설정 화면이 켜기를 막는다. 키를 바꾸면 저장된 시크릿을 복호화할 수 없으니 `Config\Encryption::$previousKeys` 로 이전 키를 유지한다. 테스트용 키는 `phpunit.xml.dist` 에 있다.

## 관리자 패스키(WebAuthn) 로그인

- 관리자만 쓴다. `/admin/security` 에서 등록·삭제, 로그인 화면의 "패스키로 로그인" 버튼(브라우저가 `PublicKeyCredential.parse*FromJSON` 을 지원할 때만 보임)으로 이메일 입력 없이 로그인한다. 패스키는 기기 소지 + 생체/PIN(`userVerification=required`)이라 **로그인하면 TOTP 를 건너뛴다**. 비밀번호·소셜 로그인은 그대로 TOTP 를 거친다.
- 서명·챌린지·오리진·서명 횟수 검증은 `web-auth/webauthn-lib` 가 한다. `App\Libraries\Passkey` 는 옵션 생성·세션 보관·저장만 맡는다. 자격 증명은 발견 가능(resident key)으로 등록해야 이메일 없이 로그인된다.
- `passkeys` 테이블: `credential`(직렬화한 `CredentialRecord` JSON — 서명 횟수가 바뀔 때마다 갱신), `credential_hash`(자격 증명 ID 의 SHA-256, 조회·유일키). 패스키별 이름·마지막 사용 시각을 보인다.
- 챌린지는 세션 tempdata(`passkey_request`/`passkey_creation`, 5분)에 두고 `Passkey::recall()` 이 꺼내면서 지운다 — 같은 챌린지를 두 번 쓸 수 없다. 로그인 엔드포인트: `POST /auth/passkey/options`·`/auth/passkey/verify`(JSON). 검증 뒤 `BaseController::openSession()` 으로 세션을 만든다(`finishLogin()` 이 아니라 TOTP 를 건너뛰는 유일한 경로).
- 등록·삭제는 비밀번호(있는 계정)와 TOTP 를 켠 경우 인증 코드를 다시 받는다 — 세션을 탈취한 쪽이 자기 패스키를 심어 TOTP 를 우회하지 못하게 하기 위함. 등록·삭제는 관리자 활동 로그에 남는다(자격 증명 값은 남기지 않는다).
- rpId·허용 오리진은 `app.baseURL` 에서 만든다(`Passkey::rpId()`/`origin()`). **baseURL 이 실제 접속 주소와 다르면 등록·로그인이 모두 실패**한다. WebAuthn 은 HTTPS(또는 localhost)에서만 동작하므로 `creo.test` 로컬 개발은 https 로 열어야 한다.
- CSRF 토큰은 요청마다 새로 발급(`regenerate`)되므로 `options` 응답이 다음 요청(verify/register)에 쓸 `csrf` 를 같이 내려주고, `public/js/passkey.js` 가 `X-CSRF-TOKEN` 헤더로 보낸다.

## 리다이렉트 관리

- `redirects` 테이블(`old_path` 유일·`new_path`·`status_code` 301/302·`is_active`·`hit_count`). `RedirectFilter`(전역 before)가 GET 요청의 `경로?쿼리` 와 `is_active=1` 행이 일치하면 이동시키고 `hit_count` 를 올린다.
- 관리자 `/admin/redirects`(등록·수정·켜기/끄기·삭제, 주소 검색). 저장 전 `RedirectModel::validationError()` 가 원 주소 중복과 순환(자기 자신·A→B→A 연쇄, 사용 안 함 행 포함)을 막는다. 대상은 `/경로` 또는 `http(s)://` 만 허용.
- 같은 화면의 "최근 30일 404 주소"(`PageVisitModel::topNotFound()`)와 일별 방문기록의 404 행에서 원 주소가 채워진 채로 바로 등록한다.

## 댓글 스팸 방지

- 회원 댓글은 바로 공개하고, 비회원 댓글은 내용과 무관하게 모두 `post_comments.is_pending=1`·`is_active=0` 으로 저장해 관리자 승인 후 공개한다. 승인 전 방어선: 허니팟(`website`) → 1분 1회 제한 → 산수 캡차.
- 모든 작성자 공통으로 IP당 시간당 20건(`BoardController::COMMENT_IP_HOURLY_LIMIT`, 캐시 카운터)을 넘으면 거절한다.
- 관리자 `/admin/comments?status=pending` 에서 승인(`POST comments/{id}/approve`)·삭제(휴지통)한다. 노출 토글은 대기 상태를 해제한다.

## 미리보기 공유 링크

- `post_preview_tokens` 테이블(글·64자 hex 토큰·만료·폐기 시각). `PostPreviewTokenModel::issue()` 가 토큰을 만들고(만료 1~90일), `findValid()` 가 미만료·미폐기·삭제 안 된 글일 때만 글을 돌려준다. 폐기해도 행은 남는다.
- 공개 주소 `GET /preview/{토큰}`(`Front\PreviewController`)은 로그인·공개 여부·비밀글·게시판 읽기 권한과 무관하게 `board/view` 를 읽기 전용(`preview=true`: 댓글·공감·공유·수정 버튼·이전/다음·관련 글·첨부 없음)으로 그린다. 조회수는 올리지 않는다. 유효하지 않으면 404.
- 응답에 `X-Robots-Tag: noindex, nofollow`, `Referrer-Policy: no-referrer`, `Cache-Control: private, no-store` 를 붙이고 `preview/*` 는 방문 로그에서 제외한다(주소에 토큰이 있음). 공개 목록·RSS·sitemap 쿼리는 그대로 `is_active=1` 이라 노출되지 않는다.
- 발급·폐기는 운영자 전용 `/admin/posts/{id}/preview-links`(글 수정 화면의 "미리보기 링크"). 관리자 활동 로그에는 토큰 값 없이 "발급(N일)/폐기"만 남긴다.

## 문의 폼 빌더

- 기본 항목(이름·이메일·연락처·제목·내용)은 고정이고, `inquiry_fields`(라벨·종류 text/textarea/select/checkbox/file·선택지·필수·표시·순서)에 등록한 추가 항목이 그 뒤에 붙는다. 관리자 `/admin/inquiry-fields`(추가·수정·위/아래 이동·숨김·삭제).
- 제출 값은 `App\Libraries\InquiryForm::collect()` 가 서버에서 검증(필수·선택지 일치·길이·파일 확장자/5MB)하고, 제출 당시 라벨과 함께 `inquiries.extra_data`(JSON `[{label,type,value,file?}]`)에 저장한다. 항목을 지우거나 바꿔도 기존 문의는 그대로 읽히고, `extra_data` 가 NULL 인 옛 문의도 정상이다. 출력은 모두 `esc()`.
- 허니팟 `website` 가 채워지면 저장·알림 없이 성공처럼 돌려보낸다. 추가 항목은 Slack 알림·이메일 본문에도 붙는다.
- 추가 스팸 판정은 `App\Libraries\InquirySpamGuard` 가 검증 통과 후·첨부 저장 전에 한다: 서명한 렌더 시각(`form_ts`, 3초 미만·위조·누락이면 스팸)과 내용 휴리스틱(신호 4개 중 3개 이상). 스팸은 접수와 같게 응답하고 `[InquirySpam] reason= ip=` 만 `error` 레벨로 남긴다. 새 문의 폼 뷰를 만들면 `form_ts` 를 반드시 넣는다(없으면 모두 버려진다).
- 첨부 파일은 `writable/uploads/inquiries/`(웹 루트 밖)에 랜덤 이름으로 저장하고, 관리자만 `/admin/inquiries/{id}/file/{n}` 로 내려받는다. 목록의 "CSV" 는 `/admin/inquiries/export`(추가 항목 라벨별 열, 수식 주입 방지로 `=+-@` 시작 값에 `'` 접두).

## 다국어(i18n) — 1단계 기반

- 설계: `docs/i18n-design.md`. 기본 언어(ko)는 URL 접두어 없음, 그 밖의 사용 언어는 `/{코드}/...`. 켜기: 서버 `.env` 에 `i18n.enabled = ko,en` (기본은 `ko` 만 = 기능 꺼짐, 기존 동작 그대로).
- `Config\I18n`(기본 언어·사용 언어 목록) → `Config\App` 생성자가 `defaultLocale`/`supportedLocales` 에 반영. 라우트(`Routes.php`)는 공개 화면 라우트를 `$front` 클로저로 묶어 언어별 **리터럴 그룹**(`en/…`)에 다시 등록한다(CI4 `{locale}` 자리표시자는 `/about` 같은 단일 세그먼트 슬러그를 가로채서 쓰지 않는다). 다국어를 켠 경우 `ko/...` 그룹도 등록해 `LocaleFilter` 가 접두어 없는 주소로 301 보낸다(라우트가 매칭돼야 before 필터가 돈다).
- `LocaleFilter`(전역 before)가 첫 세그먼트가 사용 언어면 `Request::setLocale()`. 헬퍼 `locale_url($path, $locale)`·`html_lang()`(`i18n_helper.php`, 자동 로드). 테마 레이아웃의 `<html lang>` 은 `html_lang()`.
- 언어 코드(ko·en 등)는 페이지 슬러그로 쓸 수 없다(`PageManagerController::store` 검증).
- DB: `posts`/`pages` 에 `locale`(기본 ko)·`translation_group_id`, `menus.locale`. 1단계는 컬럼만 추가하고 조회 로직은 아직 locale 을 쓰지 않는다(2단계).

### 다국어 2단계 — 언어별 조회
- 글 조회(`PostModel::getList/getTotalCount/getLatestPublic/searchPublic/getPrevious/getNext`)·페이지(`PageModel::getBySlug/getPublished`)·메뉴(`MenuModel::getTree/getTreeAll`)는 선택 인자 `$locale`. `null` 이면 거르지 않는다(관리자·사이트맵). 공개 컨트롤러는 `$this->request->getLocale()` 를 넘긴다. 피드·llms·사이트맵은 아직 기본 언어만.
- 태그·아카이브·인기글·관련글은 아직 언어를 구분하지 않는다(후속).
- 번역 묶음: `PostModel::publicTranslationsOf()`, `PageModel::publishedTranslationsOf()` → `언어 => id`. 묶음 값은 원본 행 id 를 쓴다.
- 메뉴 캐시 키는 `nav_menus_{locale}`, `MenuModel::clearCache()` 가 전 언어를 지운다. 페이지 슬러그 유일키는 `(locale, slug)` — 단, 컨트롤러 검증(`is_unique[pages.slug]`)은 4단계에서 언어 인지로 바꾼다.

### 다국어 3단계 — SEO
- hreflang: 화면이 `$page['alternates']`(언어 => 절대 주소)를 넘기면 `SeoHelper` 가 `<link rel="alternate" hreflang>` 와 `x-default`(기본 언어 주소)를 출력한다. 값은 `App\Libraries\Seo\Alternates::forPost/forPage/forPath`. 번역이 없어 자기 언어뿐이면 빈 배열(출력 없음). 글·홈·페이지에 적용, 목록 화면은 아직.
- 글 canonical 은 글 자신의 언어 주소(`locale_url(..., $post['locale'])`) — 접두어 없는 주소로 들어와도 중복 색인을 막는다. `og:locale` 은 기본 언어는 `settings.locale`, 그 밖은 코드에서 만든다.
- sitemap: 다국어를 켜면 `sitemap.xml` 은 `sitemap-{언어}.xml` 색인(`<sitemapindex>`), 각 언어 파일에 `xhtml:link` 대체 주소. 끄면 기존 단일 `<urlset>`. 캐시는 `SitemapCache`(`seo_sitemap`, `seo_sitemap_{locale}`) 한곳에서 지운다 — 모델 훅은 `SitemapCache::clear()` 를 쓴다. 태그 URL 은 기본 언어 sitemap 에만.

### 다국어 4단계 — 관리자 번역 흐름
- `App\Libraries\TranslationManager`: `createPostTranslation/createPageTranslation($sourceId, $locale)` 가 원본을 복사해 번역본을 만든다(글은 숨김 `is_active=0`, 페이지는 `draft`, 슬러그 동일). 묶음 id 는 원본 행 id — 원본의 묶음이 비어 있으면 이때 채운다. 이미 있는 언어·사용하지 않는 언어면 `null`. `postRows/pageRows` 가 관리자 "번역" 상자(`admin/partials/translations`)용 행을 만든다.
- 화면: 페이지 수정·글 수정(`board/write`, 관리자만) 상단 "번역" 상자 → `POST /admin/pages|posts/{id}/translate/{언어}` 로 번역본을 만들고 그 수정 화면으로 이동. 페이지·글 목록은 언어 탭/배지(`admin/partials/locale_tabs`), 메뉴 관리는 언어 탭별로 따로 관리(메뉴는 언어별 트리, 상위 메뉴는 같은 언어끼리만). 사용 언어가 하나뿐이면 UI 가 모두 숨는다.
- 페이지 슬러그 유일성은 `(locale, slug)` — 컨트롤러가 직접 검사(소프트 삭제 행 포함). 새 페이지는 자기 id 를 묶음 id 로 갖는다.

### 다국어 5단계 — 전환 UI·고정 문구
- 전환기: `themes/default/components/lang_switcher` 를 공용 `navbar`(모든 테마가 default 컴포넌트로 폴백)가 포함한다. 사용 언어 둘 이상 + 설정 `show_lang_switcher`(기본 1)일 때만 보인다. 목적지는 `lang_switch_url()` — 화면이 준 `$page['alternates']` 주소 → 번역 대상(`$page['translatable']`, 글·페이지)인데 번역이 없으면 그 언어 홈 → 그 밖의 화면은 같은 경로·쿼리를 그 언어로.
- 고정 문구: `app/Language/{ko,en}/Site.php`(`lang('Site.login')` 등). 지금은 navbar·검색 폼·뉴스레터 폼만 옮겼다. 다른 뷰의 한글 문구는 필요할 때 같은 키 방식으로 옮긴다. 새 언어를 켜면 `app/Language/{언어}/Site.php` 를 추가한다(없으면 영어 파일로 폴백).
- `LocaleFilter` 는 요청 로케일과 함께 언어 서비스(`service('language')`)도 맞춘다 — `lang()` 이 이미 만들어진 서비스의 언어를 쓰기 때문.
- 후속(범위 밖): 피드·llms·OG·게시판 이름 번역, 태그·아카이브·인기글의 언어 구분, 나머지 뷰 문구.

### 다국어 후속 — 피드·llms·OG·게시판 이름 (#584)

- RSS(`/feed`·`/rss`)와 `llms.txt` 는 `Routes.php` 의 `$front` 클로저 안에 있어 언어별 `/en/feed`·`/en/llms.txt` 로도 열린다. 요청 언어(`$this->request->getLocale()`)의 글·페이지만 담고 링크는 `locale_url()` 이다. 사이트명·설명·연락처(`settings`)는 단일 언어라 번역하지 않는다. llms 의 FAQ(`HomeIntro`)는 기본 언어에만 싣는다.
- 캐시 키는 `seo_feed_{언어}`·`seo_llms_{언어}`. 키·무효화는 `App\Libraries\Seo\LocaleCache` 한곳에서 한다(글·게시판·페이지·설정 변경 훅이 `clearFeed()`/`clearLlms()` 를 부른다). 새 훅을 달 때 `cache()->delete('seo_feed')` 처럼 직접 지우지 말 것.
- OG: `og:locale` 은 `$page['locale']`(글·페이지 자신의 언어)이 있으면 요청 언어보다 우선한다. OG 이미지는 글 제목을 그대로 그리므로 글 언어를 따른다.
- 게시판 이름·설명 번역: `board_translations`(board_id+locale 유일, 기본 언어 제외). `BoardModel::getBySlug($slug, $locale)`/`getActiveBoards($locale)` 가 번역을 덮어쓰고(이름이 빈 번역은 무시), 글 목록 쿼리(`PostModel`의 `board_name`)는 **글 언어**의 번역을 left join 으로 쓴다. 관리자 게시판 폼에 사용 언어별 입력란이 있다(`BoardTranslationModel::saveForBoard`, 이름이 비면 번역 삭제).

## 웹훅·알림 연동

- 관리자 `/admin/settings/notify`("알림" 탭)에 웹훅 URL(`webhook_url`, settings 에만 보관)과 이벤트별 켜기(`webhook_on_inquiry|comment|subscriber`)를 둔다. URL 은 공개 외부 주소의 https 만 저장·발송한다(`WebhookSender::isSafeUrl`: 사용자 정보·풀리지 않는 호스트 거부, A·AAAA 중 하나라도 공개 IP 가 아니면 거부, 리다이렉트 안 따름). 발송은 검사한 IP 로 접속을 고정하므로(`CURLOPT_CONNECT_TO`, DNS 리바인딩 방지) CI4 `curlrequest` 로 되돌리지 않는다. 이벤트 기본값은 꺼짐(설정 키가 없으면 보내지 않음). 구독 신청 알림은 이메일을 가려서(`u***@도메인`) 보낸다.
- 이벤트(문의 접수 `PageController`, 댓글 작성 `BoardController::commentStore`, 구독 신청 `NewsletterController::subscribe`)는 `WebhookDeliveryModel::enqueue()` 로 `webhook_deliveries` 큐에만 올린다. URL 이 없거나 이벤트가 꺼져 있으면 아무것도 하지 않고, 어떤 예외도 요청 흐름으로 번지지 않는다. 큐 행에는 URL 을 복사하지 않는다.
- 발송: `php spark webhook:send [--limit 50]` 가 `WebhookSender`(JSON POST, 타임아웃 5초, 최상위 `text` 로 Slack 호환)로 보낸다. 실패하면 1·5·30·120분 간격으로 재시도하고 5번째 실패에서 포기(`failed_at`)한다. 로그(`[Webhook]`)와 `last_error` 에는 URL 을 남기지 않는다. 30일 지난 처리 완료 행은 같은 명령이 지운다.
- 기존 `SLACK_INQUIRY_WEBHOOK_URL`(`SlackInquiryNotifier`, 문의 즉시 동기 알림)과 별개다. 둘 다 설정하면 문의 알림이 두 번 간다.
- **서버 crontab 에 1분마다 등록해야 한다** (예: `* * * * * cd /path/to/app && php spark webhook:send >> /dev/null 2>&1`). 없으면 큐에만 쌓인다.
