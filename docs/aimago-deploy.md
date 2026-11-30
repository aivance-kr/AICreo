# aimago 이미지 처리 운영 적용 runbook

AICreo 운영 서버에서 이미지 업로드(미디어·배너·팝업·게시글 이미지 첨부)를 aimago 데몬으로 처리하도록 켜는 절차다.
aimago 데몬 자체의 설치·배포·롤백은 AIMago 저장소의 [`docs/runbook.md`](https://github.com/aivance-kr/AIMago/blob/main/docs/runbook.md)(이하 "AIMago runbook")를 따르고, 이 문서는 AICreo 에 맞춰 바꾸거나 더할 부분만 다룬다.
동작 설명은 [`.claude/rules/architecture.md`](../.claude/rules/architecture.md)의 "aimago 연동" 절에 있다.

## 0. 전제

- 모든 명령은 **root 셸(`sudo -i`)에서, AICreo 배포 디렉터리(GitHub secret `DEPLOY_PATH` 의 경로)로 `cd` 한 뒤** 순서대로 실행한다. 명령은 그 위치를 `APP=$(pwd)` 로 받는다.
- 웹 PHP 는 PHP-FPM 8.5 가 `www-data` 로 돈다. aimago 는 계정 `aimago`, 그룹 `www-data` 로 돈다.
- 스테이징(`writable/aimago-staging`)과 결과 디렉터리(`public/uploads/*`)는 같은 파일시스템(`/home`)에 있다.
- 이 기능은 앱 `.env` 의 `aimago.apiKey` 로만 켜진다. 키를 지우면 즉시 기존 GD 썸네일 방식으로 돌아간다(8장).

| 용도 | 경로 | 권한 |
|------|------|------|
| 스테이징 (aimago 읽기) | `$APP/writable/aimago-staging` | `www-data:www-data 2750` |
| 결과 (aimago 쓰기) | `$APP/public/uploads/{media,banners,popups,board/images}` | `www-data:www-data 2775` |
| systemd drop-in | `$APP/deploy/aimago/aicreo.conf` → `/etc/systemd/system/aimago.service.d/aicreo.conf` (링크) | |
| 소켓 | `/run/aimago/aimago.sock` | AIMago runbook |

## 1. aimago 설치 (AIMago runbook 1~3장)

AIMago runbook 을 그대로 실행한다. 단 **4장(기동)은 이 문서 4장까지 끝낸 뒤** 한다.

- 1장: PHP/libcurl Unix socket 지원 확인. 웹 PHP 는 PHP-FPM 이므로 `apache2ctl -M` 대신 `php-fpm8.5 -i | grep -i 'curl\|SAPI'` 로도 확인할 수 있다. 미지원이면 TCP 로 바꾸고 이 문서 5장의 TCP 줄을 쓴다.
- 2장: 계정·그룹과 `/var/www/uploads`·`/var/www/assets` 를 만든다. AICreo 는 이 디렉터리를 쓰지 않지만, aimago 기본 유닛의 `ReadWritePaths`·`ReadOnlyPaths` 가 존재를 요구하므로 그대로 만든다.
- 3장: 빌드·배치와 `aimago.env` 작성. 출력되는 토큰은 5장에서 다시 파일에서 읽으므로 따로 적어 둘 필요는 없다.

## 2. AICreo 디렉터리 권한

aimago(그룹 `www-data`)가 결과를 쓰려면 결과 디렉터리와 그 아래 월별·`thumbs` 디렉터리가 모두 그룹 쓰기 가능해야 한다. 기존 하위 디렉터리도 함께 맞춘다.

```bash
APP=$(pwd)
if [ -f "$APP/spark" ]; then
  install -d -o www-data -g www-data -m 2750 "$APP/writable/aimago-staging"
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

- 기대값: 스테이징 `drwxr-s---`, 결과 디렉터리 `drwxrwsr-x`, 모두 `www-data www-data`.
- 이후 PHP 가 만드는 월별·`thumbs` 디렉터리는 앱이 `0775` 로 맞추고(`UploadDir`), 상위의 setgid 덕에 그룹이 `www-data` 로 유지된다.
- 결과 디렉터리에 ACL(`ls -l` 의 `+`)이 있으면 그룹 항목도 쓰기 가능해야 한다. ACL 이 있으면 `ls` 의 그룹 칸은 mask 를 보여 줄 뿐이라, `getfacl` 의 `group::r-x` 면 aimago 계정이 만든 월별·`thumbs` 디렉터리 안 파일을 웹 PHP(`www-data`)가 지우지 못한다(관리자 미디어 삭제 실패). 확인과 수정:

  ```bash
  getfacl -p public/uploads/media | grep -E '^(default:)?group::'
  setfacl -R -m g::rwx,d:g::rwx public/uploads/{media,banners,popups,board/images}
  ```
- `public/uploads` 자체는 현재 `0777` 이다. aimago 허용 루트는 그 아래 네 디렉터리만이라 루트 안에는 `www-data`·aimago 외 쓰기 권한이 없다 (AIMago runbook 2장의 TOCTOU 전제).

## 3. aimago 허용 루트 (`aimago.env`)

AIMago runbook 3장이 넣은 `/var/www/uploads` 루트를 AICreo 경로로 바꾼다. `AIMAGO_ASSET_ROOTS`(워터마크)는 쓰지 않으므로 그대로 둔다.

```bash
APP=$(pwd)
DEST="$APP/public/uploads/media,$APP/public/uploads/banners,$APP/public/uploads/popups,$APP/public/uploads/board/images"
sed -i \
  -e "s|^AIMAGO_SRC_ROOTS=.*|AIMAGO_SRC_ROOTS=$APP/writable/aimago-staging|" \
  -e "s|^AIMAGO_DEST_ROOTS=.*|AIMAGO_DEST_ROOTS=$DEST|" \
  /opt/aimago/aimago.env
grep -E '^AIMAGO_(SRC|DEST)_ROOTS=' /opt/aimago/aimago.env
```

## 4. systemd drop-in 과 기동

aimago 유닛은 `ProtectHome=true` 라 `/home` 아래 앱 경로가 보이지 않는다. 저장소의 템플릿으로 drop-in 을 만들어 스테이징(읽기)과 결과 디렉터리(쓰기)만 연다. 내용은 저장소에 두고 `/etc` 에는 링크만 건다 — 저장소 밖 경로가 필요한 유일한 단계다.

```bash
APP=$(pwd)
sed "s|@APP@|$APP|g" "$APP/deploy/aimago/aicreo.conf.example" > "$APP/deploy/aimago/aicreo.conf"
mkdir -p /etc/systemd/system/aimago.service.d
ln -sfn "$APP/deploy/aimago/aicreo.conf" /etc/systemd/system/aimago.service.d/aicreo.conf
systemctl daemon-reload
systemctl cat aimago | tail -8
```

이어서 AIMago runbook 4장(유닛 등록·기동·동작 확인)을 실행한다. 이미 기동 중이면 `systemctl restart aimago` 만 한다.

AICreo 경로로 실제 처리가 되는지 확인한다 (테스트 파일은 마지막에 지운다):

```bash
APP=$(pwd)
TOKEN=$(sed -n 's/^AIMAGO_TOKEN=//p' /opt/aimago/aimago.env)
SRC="$APP/writable/aimago-staging/runbook-check.png"
DST="$APP/public/uploads/media/runbook-check.webp"
sudo -u www-data php -r 'imagepng(imagecreatetruecolor(800, 600), $argv[1]);' "$SRC"
curl --silent --unix-socket /run/aimago/aimago.sock \
  -H "X-API-Key: $TOKEN" -H 'Content-Type: application/json' \
  -d "{\"request_id\":\"runbook_check\",\"src_path\":\"$SRC\",\"overwrite\":true,\"targets\":[{\"key\":\"t\",\"dest_path\":\"$DST\",\"mode\":\"fit\",\"width\":400}]}" \
  http://localhost/v1/process; echo
ls -l "$DST"
rm -f "$SRC" "$DST"
```

기대값: `"status":"success"` 와 `"width":400,"height":300`, 결과 파일 `-rw-rw-r-- aimago www-data`. `403 PATH_NOT_ALLOWED` 면 3장, `404 SOURCE_NOT_FOUND`·`500` 이면 4장 drop-in(7장 표)을 본다.

## 5. 앱 `.env` 설정 (기능 켜기)

aimago 토큰을 앱 `.env` 에 넣는 순간부터 업로드가 aimago 를 거친다. PHP-FPM 은 요청마다 `.env` 를 읽으므로 재시작은 필요 없다. 이미 있으면 덮어쓰지 않는다.

```bash
APP=$(pwd)
TOKEN=$(sed -n 's/^AIMAGO_TOKEN=//p' /opt/aimago/aimago.env)
grep -q '^aimago\.apiKey' "$APP/.env" || printf '\naimago.apiKey = %s\naimago.stagingPath = %s\n' "$TOKEN" "$APP/writable/aimago-staging" >> "$APP/.env"
grep -c '^aimago\.' "$APP/.env"
```

- 기대값: `2`. 소켓은 기본값(`/run/aimago/aimago.sock`)을 쓴다.
- 1장에서 TCP 로 바꿨다면 같은 방식으로 `aimago.socketPath = ''` 와 `aimago.baseURL = http://127.0.0.1:8090` 두 줄을 더한다.

## 6. 정리 크론 (`www-data` crontab)

스테이징에 24시간 넘게 남은 원본(PHP 비정상 종료)과 결과 디렉터리에 1시간 넘게 남은 aimago 임시파일(`.aimago-*.tmp`, aimago 비정상 종료)을 지운다. AIMago runbook 6장의 크론은 `/var/www/uploads` 만 보므로 AICreo 경로는 여기서 처리한다. 다시 실행해도 줄이 중복되지 않는다.

```bash
APP=$(pwd)
PHP=$(command -v php8.5 || command -v php)
( crontab -u www-data -l 2>/dev/null | grep -v 'aimago' ; \
  echo "7 * * * * cd $APP && $PHP spark aimago:clean-staging >> /dev/null 2>&1" ; \
  echo "17 * * * * find $APP/public/uploads -name '.aimago-*.tmp' -type f -mmin +60 -delete" ) | crontab -u www-data -
crontab -u www-data -l | grep aimago
sudo -u www-data "$PHP" spark aimago:clean-staging
```

기대값: 크론 두 줄, 마지막 명령 `완료: 스테이징 파일 0개 삭제 (24시간 경과).`

## 7. 적용 확인

1. 관리자 → 미디어에서 jpg 하나를 올린다 (긴 변 400px 초과 이미지).
2. 아래로 결과를 본다.

```bash
APP=$(pwd)
journalctl -u aimago --since '10 min ago' --no-pager | grep '"request_id":"media_' | tail -3
ls -l "$APP/public/uploads/media/$(date +%Y/%m)" "$APP/public/uploads/media/$(date +%Y/%m)/thumbs" | tail -6
ls -A "$APP/writable/aimago-staging"
grep -h '\[Aimago\]' "$APP"/writable/logs/log-*.log 2>/dev/null | tail -3
```

기대값: aimago 로그에 `"status":200` 인 `media_<hex>` 요청, 월별 폴더와 `thumbs/` 에 같은 이름의 파일, 스테이징 비어 있음, 앱 로그에 `[Aimago]` 실패 없음. 배너·팝업(`banners_`·`popups_`)과 게시글 이미지 첨부(`post<번호>_`)도 같은 방식으로 확인한다.

운영 1주 관찰(AIMago #20 완료 기준, 에러율 0.1% 미만)은 aimago 접근 로그의 `status` 로 센다:

```bash
journalctl -u aimago --since '7 days ago' --no-pager -o cat | grep -c '"route":"/v1/process"'
journalctl -u aimago --since '7 days ago' --no-pager -o cat | grep '"route":"/v1/process"' | grep -vc '"status":200'
```

## 8. 끄기 (롤백)

앱 쪽은 키만 지우면 다음 요청부터 기존 GD 방식이다. 이미 aimago 로 만든 파일은 그대로 쓰인다.

```bash
APP=$(pwd)
sed -i '/^aimago\./d' "$APP/.env"
grep -c '^aimago\.' "$APP/.env"
```

기대값: `0`. aimago 데몬 자체의 롤백은 AIMago runbook 5장을 따른다.

## 9. 문제 확인

| 증상 | 확인 |
|------|------|
| 업로드 시 "이미지를 처리하지 못했습니다" | `grep '\[Aimago\]' writable/logs/log-*.log` 의 `status`·`code`. `status=0 code=CONNECTION_FAILED` 면 aimago 미기동 또는 소켓 권한(AIMago runbook 7장) |
| `403 PATH_NOT_ALLOWED` | 3장 `AIMAGO_SRC_ROOTS`·`AIMAGO_DEST_ROOTS` 에 해당 경로가 있는지 |
| `404 SOURCE_NOT_FOUND` | drop-in 미적용 — `systemctl cat aimago` 에 `aicreo.conf` 가 보이는지, 변경 후 `daemon-reload`·`restart` 했는지 |
| `500 INTERNAL_ERROR` (쓰기 실패) | 결과 디렉터리 또는 그 아래 월별·`thumbs` 디렉터리가 그룹 쓰기 불가 — 2장 다시 실행 |
| aimago 기동 실패 `Failed to set up mount namespacing` | drop-in 의 경로가 없음 — 2장을 먼저 실행 |
| "이미지 처리 서버가 바쁩니다" 반복 | `503 SERVER_BUSY` — AIMago runbook 7장, `AIMAGO_MAX_CONCURRENT` 조정 |
| 스테이징에 파일이 쌓임 | 6장 크론 등록 여부 (`crontab -u www-data -l`) |
