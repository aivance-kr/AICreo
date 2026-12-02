# 운영 서버 Apache 중단 재발 방지 런북

2026-12-02 06:48~08:18 KST 홈페이지 중단(약 1시간 30분)의 재발 방지 조치. 서버에서 `aicreo` 계정(sudo 가능)으로 0번부터 순서대로 실행한다. 각 블록은 그대로 복사해 실행하면 된다.

## 원인 요약

- 06:48 `certbot.timer`(authenticator=apache)가 `goods.jblove.net` 갱신을 시도하며 `apachectl graceful`을 호출했다.
- 같은 시각 `unattended-upgrade`(libexpat1)가 Apache·php-fpm·fail2ban·certbot을 일괄 재시작했다.
- Apache가 graceful-stop 중인 사이 certbot이 systemd 밖에서 새 Apache를 띄웠다. systemd는 `already running`으로 기동을 포기해 유닛이 `inactive`가 됐다.
- certbot.service 정리 때 그 Apache가 SIGTERM을 받아 완전히 꺼졌다. `Restart=on-abort`라 정상 종료(SIGTERM)는 자동 재기동 대상이 아니었다.
- 악화 요인: `goods.jblove.net`은 DNS A 레코드가 없고 인증서가 11/3 만료라 certbot이 매번 실패하며 Apache를 건드렸다. `renewal/jblove.net.conf`는 0바이트로 손상.

## 조치 요약

| 번호 | 조치 | 효과 |
|---|---|---|
| 1 | Apache `Restart=always` drop-in | 같은 종료가 와도 30초 뒤 자동 복구 |
| 2 | 깨진 갱신 설정 2개를 `renewal-disabled/`로 이동 | 매번 실패하며 Apache를 건드리는 경로 제거 |
| 3 | 공용 ACME webroot(`/var/www/acme`) + Apache `Alias` | certbot이 Apache를 직접 띄우지 않아도 검증 가능 |
| 4 | 갱신 설정을 `webroot` + `reload`로 전환 | certbot의 Apache 기동·restart 경로 제거 |
| 6 | 재부팅 후 서비스 점검 | 백엔드(`aitessera-rust`)가 안 떠 Apache만 정상인 중단 조기 발견 |

저장소 밖 경로(`/etc/systemd/system`, `/etc/apache2/conf-available`, `/var/www/acme`, `/etc/letsencrypt`)는 OS·Apache·certbot이 그 위치만 읽어서 불가피하다.

## 0. 사전 점검 (변경 없음)

```bash
whoami
systemctl is-active apache2
sudo apachectl configtest
sudo certbot certificates 2>&1 | grep -E "Certificate Name|Domains|Expiry Date"
systemctl list-timers certbot.timer --no-pager
```

- `configtest`가 `Syntax OK`가 아니면 중단하고 먼저 고친다.
- `certbot.timer` 다음 실행 시각을 확인한다. 하루 2회 돈다. 4번 직전 5분 안에 실행될 예정이면 그 뒤로 미룬다.
- 만료가 가까운 인증서는 `jblove.net-0001`(2027-01-02, 12/3경 갱신 대상)이다. 오늘 안에 적용한다.

## 1. Apache 자동 재기동

```bash
sudo mkdir -p /etc/systemd/system/apache2.service.d
sudo tee /etc/systemd/system/apache2.service.d/autorestart.conf >/dev/null <<'EOF'
[Service]
Restart=always
RestartSec=30
EOF
sudo systemctl daemon-reload
systemctl show apache2 -p Restart -p RestartUSec
```

- 기대 출력: `Restart=always`, `RestartUSec=30s`.
- 적용만으로 Apache는 재시작되지 않는다(중단 없음).
- `systemctl stop apache2`는 의도한 정지라 재기동하지 않는다. 장애처럼 죽은 경우만 30초 안팎에 되살아난다.
- 실제로 죽여서 시험하면 30초 중단이 나므로 운영에서는 하지 않는다. 위 `show` 출력으로 갈음한다.
- 되돌리기: `sudo rm /etc/systemd/system/apache2.service.d/autorestart.conf && sudo systemctl daemon-reload`.

## 2. 깨진 갱신 설정 분리

`goods.jblove.net`(DNS 없음·인증서 만료)과 0바이트 `jblove.net.conf`를 certbot 대상에서 뺀다. 파일은 지우지 않고 옮긴다. vhost와 인증서 파일은 그대로 둔다.

```bash
sudo mkdir -p /etc/letsencrypt/renewal-disabled
sudo mv /etc/letsencrypt/renewal/goods.jblove.net.conf /etc/letsencrypt/renewal-disabled/
test -s /etc/letsencrypt/renewal/jblove.net.conf || sudo mv /etc/letsencrypt/renewal/jblove.net.conf /etc/letsencrypt/renewal-disabled/
ls /etc/letsencrypt/renewal
sudo certbot renew --dry-run 2>&1 | tail -n 25
```

- `jblove.net.conf`는 0바이트일 때만 옮긴다(실제 인증서는 `jblove.net-0001`).
- 이 `--dry-run`은 아직 authenticator=apache라 Apache를 건드릴 수 있다. 위험을 피하려면 이 줄은 건너뛰고 4번 reconfigure의 시험 발급으로 확인해도 된다.
- 되돌리기: `sudo mv /etc/letsencrypt/renewal-disabled/<파일> /etc/letsencrypt/renewal/`.

## 3. ACME 검증 경로(webroot) 준비

```bash
sudo mkdir -p /var/www/acme/.well-known/acme-challenge
sudo tee /etc/apache2/conf-available/acme-challenge.conf >/dev/null <<'EOF'
# Let's Encrypt HTTP-01 검증 공용 경로. 모든 vhost(80·443)에 적용된다.
Alias /.well-known/acme-challenge/ /var/www/acme/.well-known/acme-challenge/
<Directory /var/www/acme/.well-known/acme-challenge/>
    Options None
    AllowOverride None
    Require all granted
    ForceType text/plain
</Directory>
EOF
sudo a2enconf acme-challenge
sudo apachectl configtest && sudo systemctl reload apache2
```

- `configtest`가 `Syntax OK`일 때만 `reload`가 실행된다(`&&`). reload는 graceful이라 연결이 끊기지 않는다.
- 되돌리기: `sudo a2disconf acme-challenge && sudo apachectl configtest && sudo systemctl reload apache2`.

### 3-1. 도메인별 probe (모두 통과해야 4번 진행)

갱신 대상 인증서의 도메인마다 토큰 파일을 요청해 본다. 80 포트는 https로 301 리다이렉트되고, Let's Encrypt도 그 리다이렉트를 따라가므로 `-L`로 같은 경로를 시험한다.

```bash
TOKEN="probe-$(date +%s)"
echo "$TOKEN" | sudo tee "/var/www/acme/.well-known/acme-challenge/$TOKEN" >/dev/null
sudo certbot certificates 2>/dev/null | grep -E "^ +Domains:" | sed 's/^ *Domains: //' | tr ' ' '\n' | grep -v '^\*' | sort -u | while read -r d; do
  body=$(curl -s -L --max-time 10 "http://$d/.well-known/acme-challenge/$TOKEN")
  if [ "$body" = "$TOKEN" ]; then echo "OK    $d"; else echo "FAIL  $d"; fi
done
sudo rm -f "/var/www/acme/.well-known/acme-challenge/$TOKEN"
```

- 전부 `OK`여야 4번으로 간다. `FAIL`이 하나라도 있으면 그 도메인은 4번 전환 대상에서 뺀다.
- `FAIL` 도메인의 흔한 원인: ① DNS가 이 서버를 가리키지 않음(`goods.jblove.net` 등) ② vhost가 `ProxyPass`로 앱에 보내 `Alias`보다 먼저 처리됨 → 해당 vhost에 `ProxyPass /.well-known/acme-challenge/ !`를 추가한 뒤 재시험 ③ Cloudflare 프록시가 `/.well-known`을 막음.
- `dns-cloudflare` 방식인 `aivance.kr-0001`의 와일드카드(`*.`)는 probe에서 제외된다. 그 인증서는 4번 대상이 아니다.

## 4. 갱신 설정을 webroot + reload로 전환

certbot 2.9의 `reconfigure`는 설정을 바꾸기 전에 시험 발급(dry-run)을 먼저 하고, 실패하면 기존 설정을 유지한다. 3-1에서 전부 `OK`였던 인증서 이름만 대상으로 한다.

```bash
sudo cp -a /etc/letsencrypt/renewal /root/renewal.bak-20261202
for name in aivance.kr creo.aivance.kr jblove.net-0001 midanjae.com; do
  echo "== $name"
  sudo certbot reconfigure --cert-name "$name" \
    --authenticator webroot --webroot-path /var/www/acme \
    --deploy-hook "systemctl reload apache2" 2>&1 | tail -n 8
done
```

- 인증서 이름이 위 목록과 다르면 0번의 `Certificate Name` 출력에 맞춰 바꾼다. `aivance.kr-0001`(`dns-cloudflare`, 이미 `reload`)은 건드리지 않는다.
- `installer = apache`는 갱신 시 vhost 설정 파일을 수정하지 못하게 `--installer none`을 추가해 끌 수도 있으나, 이번 범위에서는 인증서 파일만 갱신되므로 필수는 아니다.
- 결과 확인:

```bash
sudo grep -HE "^(authenticator|installer|webroot_path|renew_hook|deploy_hook)" /etc/letsencrypt/renewal/*.conf
sudo certbot renew --dry-run 2>&1 | tail -n 20
```

- 기대: 4개 인증서의 `authenticator = webroot`, 훅은 `systemctl reload apache2`(기존 `sudo systemctl restart apache2` 대체), `--dry-run`은 `all simulated renewals succeeded`.
- 이제 certbot은 Apache를 띄우거나 restart 하지 않는다. 갱신 성공 시에만 graceful reload 한다.
- 되돌리기: 해당 lineage의 `renewal/*.conf`에서 `authenticator = apache`, `renew_hook = sudo systemctl restart apache2`로 되돌린다(위 블록 첫 줄이 만든 `/root/renewal.bak-20261202`에서 `sudo cp -a /root/renewal.bak-20261202/. /etc/letsencrypt/renewal/`로 한 번에 복구).

## 5. 적용 후 점검

```bash
systemctl is-active apache2 php8.5-fpm
systemctl show apache2 -p Restart -p RestartUSec
sudo apachectl -S 2>&1 | grep -c namevhost
for d in aivance.kr creo.aivance.kr jblove.net midanjae.com cassa.aivance.kr cura.aivance.kr copia.aivance.kr; do
  printf "%s " "$d"; curl -s -o /dev/null -w "%{http_code}\n" --max-time 10 "https://$d/"
done
```

- 로컬에서 `ssh prod`(읽기 전용)로 같은 점검과 `journalctl -u certbot --since today`를 확인할 수 있다.
- 다음 `certbot.timer` 실행(하루 2회) 뒤 `journalctl -u certbot -u apache2 --since today --no-pager | tail -n 40`에서 `Apache` 기동·`already running` 문구가 없고 갱신이 성공(또는 갱신 대상 없음)인지 본다.

## 6. 재부팅 후 서비스 점검 (tessera 2일 중단 사례)

2026-11-30 14:58 서버가 `shutdown -h now`로 꺼졌다 켜진 뒤, `aitessera-rust.service`가 시작되지 않아 `tessera.aivance.kr`이 12/2까지 약 2일간 503이었다. Apache·php-fpm은 정상이었고 `tessera_error.log`에 `Connection refused ... 127.0.0.1:8306`만 쌓였다.

- 확인한 사실: 유닛은 `enabled`인데 `inactive (dead)`, 이번 부팅 로그(`journalctl -b`)에 이 유닛 항목이 없다(시작 시도 자체가 없음).
- 추정(미확인): 유닛이 `systemctl link`로 `/home/aitessera/AITessera/deploy/aitessera-rust.service`를 가리키는데 `/home`은 별도 마운트(`home.mount`)라, 부팅 초기에 파일을 읽지 못해 자동 시작에서 빠졌을 가능성이 크다.
- 재부팅한 날은 아래를 반드시 실행한다. Apache 200만 보고 끝내지 않는다(프록시 vhost는 백엔드가 죽으면 503).

```bash
systemctl is-active apache2 php8.5-fpm aitessera-rust
ss -ltn | grep -E ':8306\b' || echo "8306 listener 없음"
ls -l /etc/systemd/system/multi-user.target.wants/ | grep -- '-> /home' || echo "/home 링크 유닛 없음"
```

- `/home` 링크 유닛이 나오면 재부팅 때 같은 문제가 날 수 있다. `Restart=on-failure`는 프로세스가 한 번도 뜨지 않은 경우를 살리지 못한다.
- 복구(서버에서 sudo): `sudo systemctl start aitessera-rust` 후 `curl -s -o /dev/null -w "%{http_code}\n" https://tessera.aivance.kr/`가 200인지 본다.
- 재발 방지 결정 대기: 유닛을 `/etc/systemd/system/`에 실제 파일로 복사하면 부팅 시 `/home`에 의존하지 않는다. 단 "서버에는 복사하지 않고 링크만 건다"는 AITessera 배포 문서(`docs/2026-11-28-rust-production-cutover.md`)의 설계가 바뀌고, 유닛을 바꾼 배포마다 복사가 필요하다. 어느 쪽으로 할지 정한 뒤 이 항목을 갱신한다.

## 이번 범위 밖

- certbot·`apt-daily-upgrade` 실행 시각 분리 고정, 외부 업타임 알림.
- `needrestart`가 Apache를 일괄 재시작하는 동작 자체(`/etc/needrestart/needrestart.conf`의 `$nrconf{override_rc}`로 제외 가능). 로그 미확인 추론이라 별도 검증 후 결정한다.

## 검증 상태

- 이 문서의 명령은 운영 서버가 아닌 곳에서 실행해 보지 않았다(이전 Docker 재현 환경은 이 세션에 없다). 서버 상태(unit 파일, renewal 설정, vhost 구조)는 `ssh prod` 읽기 전용 조회로 확인했다.
- 따라서 1 → 2 → 3 → 3-1 → 4 순서를 지키고, 각 단계의 기대 출력이 나오지 않으면 다음 단계로 가지 않는다.
