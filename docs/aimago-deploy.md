# aimago 이미지 처리 운영 적용 runbook

AICreo 운영 서버에서 이미지 업로드(미디어·배너·팝업·게시글 이미지 첨부)를 aimago 데몬으로 처리하도록 켜는 절차다.
aimago 데몬 자체의 설치·배포·기동·롤백과 허용 루트·systemd 경로 설정은 AIMago 저장소의 [`docs/runbook.md`](https://github.com/aivance-kr/AIMago/blob/main/docs/runbook.md)(이하 "AIMago runbook")가 맡고, 이 문서는 AICreo 쪽에서 더할 부분만 다룬다.
동작 설명은 [`.claude/rules/architecture.md`](../.claude/rules/architecture.md)의 "aimago 연동" 절에 있다.

## 0. 전제

- 모든 명령은 **root 셸(`sudo -i`)에서, AICreo 배포 디렉터리(GitHub secret `DEPLOY_PATH` 의 경로)로 `cd` 한 뒤** 순서대로 실행한다.
- 명령은 그 위치를 **`APP=$(pwd -P)`(심볼릭 링크를 푼 실제 경로)** 로 받는다. 운영 서버의 `/home/aicreo/jblove` 는 `/home/blumine/aicreo` 를 가리키는 링크인데, aimago 유닛은 `/home` 을 비우고(`ProtectHome=tmpfs`) 실제 경로만 바인드하므로 링크 경로를 넘기면 aimago 안에서 해석되지 않는다.
- 웹 PHP 는 PHP-FPM 8.5 가 `www-data` 로 돈다. aimago 는 계정 `aicreo`, 그룹 `www-data` 로 돈다(AIMago runbook 2장).
- aimago 설정 파일은 `/home/aicreo/AIMago/aimago.env`(`aicreo` 소유 `0600`, root 셸에서 읽힘)다. 토큰은 여기 `AIMAGO_TOKEN` 에 있다.
- 이 기능은 앱 `.env` 의 `aimago.apiKey` 로만 켜진다. 키를 지우면 즉시 기존 GD 썸네일 방식으로 돌아간다(7장).

| 용도 | 경로 | 권한 |
|------|------|------|
| 스테이징 (aimago 읽기) | `$APP/writable/aimago-staging` | `www-data:www-data 2770` |
| 결과 (aimago 쓰기) | `$APP/public/uploads/{media,banners,popups,board/images}` | `www-data:www-data 2775` |
| aimago 설정·토큰 | `/home/aicreo/AIMago/aimago.env` | AIMago runbook 3.5장 |
| 소켓 | `/run/aimago/aimago.sock` | AIMago runbook 4장 |

## 1. aimago 설치·기동 (AIMago runbook 1~4장)

AIMago runbook 1~4장을 그대로 실행한다. AICreo 경로는 거기서 이미 처리된다.

- 2장이 스테이징·결과 디렉터리를 만들고, 3.5장이 `aimago.env` 의 `AIMAGO_SRC_ROOTS`·`AIMAGO_DEST_ROOTS` 를 AICreo 실제 경로로 채운다.
- 유닛(`systemd/aimago.service`)이 같은 실제 경로를 `BindPaths`·`BindReadOnlyPaths` 로 연다. 별도 systemd drop-in 은 필요 없다.
- 1장의 웹 PHP 확인: 운영 웹 PHP 는 mod_php 가 아니라 PHP-FPM 8.5(`proxy_fcgi`)라 `apache2ctl -M` 에 php 모듈이 나오지 않는다. 대신 `php-fpm8.5 -m | grep -x curl` 로 curl 확장을 확인한다. CLI(`/usr/bin/php` = 8.5)와 같은 빌드라 CLI 의 `CURLOPT_UNIX_SOCKET_PATH` 확인 결과가 그대로 적용된다. 미지원이면 TCP 로 바꾸고 이 문서 4장의 TCP 줄을 쓴다.

## 2. AICreo 디렉터리 권한

aimago(그룹 `www-data`)가 결과를 쓰려면 결과 디렉터리와 그 아래 기존 월별·`thumbs` 디렉터리가 모두 그룹 쓰기 가능해야 한다. AIMago runbook 2장은 최상위 디렉터리만 만들므로 기존 하위 디렉터리를 여기서 맞춘다. 다시 실행해도 된다.

```bash
APP=$(pwd -P)
if [ -f "$APP/spark" ]; then
  install -d -o www-data -g www-data -m 2770 "$APP/writable/aimago-staging"
  for d in media banners popups board board/images; do
    install -d -o www-data -g www-data -m 2775 "$APP/public/uploads/$d"
    chgrp -R www-data "$APP/public/uploads/$d"
    find "$APP/public/uploads/$d" -type d -exec chmod 2775 {} +
  done
  ls -ld "$APP/writable/aimago-staging" "$APP/public/uploads"/{media,banners,popups,board/images}
else
  echo "AICreo 배포 디렉터리로 cd 한 뒤 다시 실행하세요"
fi
```

- 기대값: 스테이징 `drwxrws---`, 결과 디렉터리 `drwxrwsr-x`, 모두 `www-data www-data` (ACL 이 있으면 끝에 `+`).
- 이후 PHP 가 만드는 월별·`thumbs` 디렉터리는 앱이 `0775` 로 맞추고(`UploadDir`), 상위의 setgid 덕에 그룹이 `www-data` 로 유지된다.
- 결과 디렉터리에 ACL(`ls -l` 의 `+`)이 있으면 그룹 항목도 쓰기 가능해야 한다. ACL 이 있으면 `ls` 의 그룹 칸은 mask 를 보여 줄 뿐이라, `getfacl` 의 `group::r-x` 면 aimago 계정이 만든 월별·`thumbs` 디렉터리 안 파일을 웹 PHP(`www-data`)가 지우지 못한다(관리자 미디어 삭제 실패). 확인과 수정:

  ```bash
  getfacl -p public/uploads/media | grep -E '^(default:)?group::'
  setfacl -R -m g::rwx,d:g::rwx public/uploads/{media,banners,popups,board/images}
  ```

## 3. 처리 확인

AICreo 경로로 실제 처리가 되는지 확인한다 (테스트 파일은 마지막에 지운다):

```bash
APP=$(pwd -P)
TOKEN=$(sed -n 's/^AIMAGO_TOKEN=//p' /home/aicreo/AIMago/aimago.env)
SRC="$APP/writable/aimago-staging/runbook-check.png"
DST="$APP/public/uploads/media/runbook-check.webp"
sudo -u www-data php -r 'imagepng(imagecreatetruecolor(800, 600), $argv[1]);' "$SRC"
curl --silent --unix-socket /run/aimago/aimago.sock \
  -H "X-API-Key: $TOKEN" -H 'Content-Type: application/json' \
  -d "{\"request_id\":\"runbook_check\",\"src_path\":\"$SRC\",\"overwrite\":true,\"targets\":[{\"key\":\"t\",\"dest_path\":\"$DST\",\"mode\":\"fit\",\"width\":400}]}" \
  'http://localhost/v1/process'
echo
ls -l "$DST"
rm -f "$SRC" "$DST"
```

- 기대값: `"status":"success"` 와 `results` 의 `"width":400,"height":300`, 결과 파일 소유 `aicreo www-data`, 모드 `-rw-rw-r--` (디렉터리에 기본 ACL 이 있으면 끝에 `+`).
- `401 UNAUTHORIZED` 면 `TOKEN` 이 비었다 — `grep -c '^AIMAGO_TOKEN=.' /home/aicreo/AIMago/aimago.env` 가 `1` 인지 본다.
- `403 PATH_NOT_ALLOWED` 면 `APP` 이 링크 경로이거나 `aimago.env` 루트에 없는 경로다. `404 SOURCE_NOT_FOUND`·`500` 은 8장 표를 본다.

## 4. 앱 `.env` 설정 (기능 켜기)

aimago 토큰을 앱 `.env` 에 넣는 순간부터 업로드가 aimago 를 거친다. PHP-FPM 은 요청마다 `.env` 를 읽으므로 재시작은 필요 없다. 이미 있으면 덮어쓰지 않는다.

```bash
APP=$(pwd -P)
TOKEN=$(sed -n 's/^AIMAGO_TOKEN=//p' /home/aicreo/AIMago/aimago.env)
if [ -z "$TOKEN" ]; then
  echo "토큰을 읽지 못했습니다 — /home/aicreo/AIMago/aimago.env 확인"
else
  grep -q '^aimago\.apiKey' "$APP/.env" || printf '\naimago.apiKey = %s\naimago.stagingPath = %s\n' "$TOKEN" "$APP/writable/aimago-staging" >> "$APP/.env"
  sed -i '/^aimago\.socketPath *= *$/d' "$APP/.env"
  grep -E '^aimago\.' "$APP/.env" | sed -E 's/^(aimago\.apiKey *= *).+/\1(설정됨)/'
fi
```

- 기대값: `aimago.apiKey = (설정됨)` 줄이 있고, `aimago.socketPath` 줄은 **없다**(기본값 `/run/aimago/aimago.sock` 사용).
- ⚠️ `aimago.socketPath=` 처럼 **빈 값 줄이 있으면 소켓 대신 TCP `http://localhost`(=Apache 80번)로 요청**해 aimago 에 닿지 않는다. 위 `sed` 가 그 줄을 지운다. 빈 `aimago.stagingPath=` 는 기본값을 쓰므로 그대로 둬도 된다.
- `aimago.stagingPath` 가 비어 있으면 앱 기본값(`writable/aimago-staging`)을 쓴다.
- 1장에서 TCP 로 바꿨다면 같은 방식으로 `aimago.socketPath = ''` 와 `aimago.baseURL = http://127.0.0.1:8090` 두 줄을 더한다.

## 5. 정리 크론 (`www-data` crontab)

스테이징에 24시간 넘게 남은 원본(PHP 비정상 종료)과 결과 디렉터리에 1시간 넘게 남은 aimago 임시파일(`.aimago-*.tmp`, aimago 비정상 종료)을 지운다. 다시 실행해도 줄이 중복되지 않는다.

```bash
APP=$(pwd -P)
PHP=$(command -v php8.5 || command -v php)
( crontab -u www-data -l 2>/dev/null | grep -v 'aimago' ; \
  echo "7 * * * * cd $APP && $PHP spark aimago:clean-staging >> /dev/null 2>&1" ; \
  echo "17 * * * * find $APP/public/uploads -name '.aimago-*.tmp' -type f -mmin +60 -delete" ) | crontab -u www-data -
crontab -u www-data -l | grep aimago
sudo -u www-data "$PHP" spark aimago:clean-staging
```

기대값: 크론 두 줄, 마지막 명령 `완료: 스테이징 파일 0개 삭제 (24시간 경과).`

## 6. 적용 확인

1. 관리자 → 미디어에서 jpg 하나를 올린다 (긴 변 400px 초과 이미지).
2. 아래로 결과를 본다.

```bash
APP=$(pwd -P)
journalctl -u aimago --since '10 min ago' --no-pager -o cat | grep '"route":"/v1/process"' | tail -3
ls -l "$APP/public/uploads/media/$(date +%Y/%m)" "$APP/public/uploads/media/$(date +%Y/%m)/thumbs" | tail -6
ls -A "$APP/writable/aimago-staging"
grep -h '\[Aimago\]' "$APP"/writable/logs/log-*.log 2>/dev/null | tail -3
```

기대값: aimago 접근 로그에 업로드 시각의 `"status":200` 요청, 월별 폴더와 `thumbs/` 에 같은 이름의 파일, 스테이징 비어 있음, 앱 로그에 `[Aimago]` 실패 없음. 배너·팝업·게시글 이미지 첨부도 같은 방식으로 확인한다.

- aimago 접근 로그의 `request_id` 는 aimago 가 만든 `req_…` 값이다. 앱이 보내는 `request_id`(`media_<파일명>`·`banners_…`·`popups_…`·`post<번호>_…`)는 로그에 남지 않고 응답 본문과 앱의 `[Aimago]` 실패 로그에만 나온다. 그래서 시각과 `route` 로 맞춰 본다.

운영 1주 관찰(AIMago #20 완료 기준, 에러율 0.1% 미만)은 aimago 접근 로그의 `status` 로 센다:

```bash
journalctl -u aimago --since '7 days ago' --no-pager -o cat | grep -c '"route":"/v1/process"'
journalctl -u aimago --since '7 days ago' --no-pager -o cat | grep '"route":"/v1/process"' | grep -vc '"status":200'
```

## 7. 끄기 (롤백)

앱 쪽은 키만 지우면 다음 요청부터 기존 GD 방식이다. 이미 aimago 로 만든 파일은 그대로 쓰인다.

```bash
APP=$(pwd -P)
sed -i '/^aimago\./d' "$APP/.env"
grep -c '^aimago\.' "$APP/.env"
```

기대값: `0`. aimago 데몬 자체의 롤백은 AIMago runbook 5장을 따른다.

## 8. 문제 확인

| 증상 | 확인 |
|------|------|
| 업로드 시 "이미지를 처리하지 못했습니다" | `grep '\[Aimago\]' writable/logs/log-*.log` 의 `status`·`code`. `status=0 code=CONNECTION_FAILED` 면 aimago 미기동 또는 소켓 권한(AIMago runbook 7장) |
| 업로드했는데 aimago 접근 로그에 요청이 안 찍힘 | 앱 `.env` 에 빈 `aimago.socketPath=` 줄 — 소켓 대신 Apache 로 간다. 4장 `sed` 로 지운다 |
| `401 UNAUTHORIZED` | 앱 `.env` 의 `aimago.apiKey` 가 `/home/aicreo/AIMago/aimago.env` 의 `AIMAGO_TOKEN` 과 다르거나 비어 있음 |
| `403 PATH_NOT_ALLOWED` | 요청 경로가 `aimago.env` 의 `AIMAGO_SRC_ROOTS`·`AIMAGO_DEST_ROOTS` 밖 — 링크 경로(`/home/aicreo/jblove/...`)를 넘기지 않았는지 |
| `404 SOURCE_NOT_FOUND` | 유닛이 그 경로를 바인드하지 않음 — `systemctl cat aimago` 의 `BindReadOnlyPaths` 에 스테이징 실제 경로가 있는지, 유닛 변경 후 `daemon-reload`·`restart` 했는지 |
| `404 NOT_FOUND` + 접근 로그 `"route":"/v1/process;"` | 셸이 `;` 를 URL 에 붙여 보냄 — 3장처럼 URL 을 따옴표로 감싸고 `echo` 를 다음 줄에 둔다 |
| `500 INTERNAL_ERROR` (쓰기 실패) | 결과 디렉터리 또는 그 아래 월별·`thumbs` 디렉터리가 그룹 쓰기 불가 — 2장 다시 실행 |
| aimago 기동 실패 `Failed to set up mount namespacing` | 유닛이 바인드하는 경로가 없음 — AIMago runbook 2장을 먼저 실행 |
| "이미지 처리 서버가 바쁩니다" 반복 | `503 SERVER_BUSY` — AIMago runbook 7장, `AIMAGO_MAX_CONCURRENT` 조정 |
| 스테이징에 파일이 쌓임 | 5장 크론 등록 여부 (`crontab -u www-data -l`) |
