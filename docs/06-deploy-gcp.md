# GCP 배포 순서 (2026-11-25 배포용)

교회(ncpcog) `plan/gcp-vps-setup-guide_20260705_v1.0.md`와 같은 방식입니다. studycard에 맞게 순서대로 정리했습니다.
☐를 하나씩 체크하면서 진행하세요. **[확인 필요]**는 제가 확인하지 못한 부분입니다.

---

## 0. 시작 전 (PC에서)

- ☐ 오늘(11-24) 변경분을 커밋하고 푸시합니다. "서버 연동 설정" 화면과 암호화가 들어 있어야 배포됩니다.
- ☐ 지금 `studycard.exawave.co.kr` 서버에 지켜야 할 데이터(회원·단어·업로드 그림)가 있는지 확인합니다.
  - **있으면** 4장(데이터 옮기기)을 꼭 합니다.
  - **없으면**(시연용뿐이면) 4장은 건너뜁니다.
- ☐ 기존 서버가 있으면 그 서버의 `backend/.env`에서 **`APP_KEY` 값을 복사해 둡니다.** 새 서버에 그대로 넣어야 기존 암호화 값을 읽을 수 있습니다.

## 1. GCP 서버 만들기 (GCP 콘솔)

- ☐ Compute Engine → VM 인스턴스를 만듭니다.
  - 머신: **e2-small**(2 vCPU · 2GB). studycard는 컨테이너가 7개(DB·Redis·백엔드·예약작업·큐·관리자·Caddy)라 교회보다 많습니다. 메모리가 빠듯하면 e2-medium(4GB)도 고려하세요.
  - 리전: `asia-northeast3`(서울)
  - 디스크: Ubuntu 22.04 LTS, 30GB
  - 방화벽: **HTTP·HTTPS 허용** 체크
- ☐ VPC 네트워크 → IP 주소에서 **고정 외부 IP**를 할당하고 이 VM에 연결합니다.
- ☐ 결제 → 예산 알림(Budget Alert)을 설정합니다.

## 2. 서버 기본 설정 (SSH 접속 후)

```bash
sudo apt update && sudo apt upgrade -y
curl -fsSL https://get.docker.com | sudo sh
sudo usermod -aG docker $USER        # 끝나면 SSH를 끊었다가 다시 접속
docker compose version

# 스왑 2GB(메모리 부족 시 서버가 죽지 않게)
sudo fallocate -l 2G /swapfile && sudo chmod 600 /swapfile && sudo mkswap /swapfile && sudo swapon /swapfile
echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab
```

## 3. 저장소 받기 + 설정 파일

### 3-1. 서버 → GitHub 읽기 키 (비공개 저장소라면)
```bash
ssh-keygen -t ed25519 -f ~/.ssh/github_repo_key -N ""
cat ~/.ssh/github_repo_key.pub
```
- ☐ 출력된 키를 GitHub 저장소 → Settings → **Deploy keys** → Add deploy key에 등록합니다. **쓰기 권한은 체크하지 않습니다.**
```bash
cat >> ~/.ssh/config << 'EOF'
Host github.com
  IdentityFile ~/.ssh/github_repo_key
  User git
EOF
chmod 600 ~/.ssh/config
git clone git@github.com:hongsh2233/studycard.git ~/studycard   # [확인 필요] 저장소 주소
cd ~/studycard && git checkout main
```

### 3-2. 설정 파일 두 개
```bash
cp .env.production.example .env
cp backend/.env.production.example backend/.env
```
- ☐ 루트 `.env`
  - `SITE_DOMAIN=studycard.exawave.co.kr`
  - `DB_PASSWORD=`(길고 강한 값)
- ☐ `backend/.env`
  - `APP_URL=https://studycard.exawave.co.kr`
  - `DB_PASSWORD=`(위와 **같은 값**)
  - `APP_KEY=`: 기존 서버 값이 있으면 그 값, 없으면 3-3에서 만듭니다.
- 여기에 OpenAI 키·메일 계정은 **넣지 않습니다.** 6장에서 관리자 화면에 넣습니다.

### 3-3. 이미지 받기 (처음 한 번만 로그인)
GitHub → Settings → Developer settings → Personal access tokens에서 **read:packages** 권한 토큰을 만듭니다.
```bash
echo "<토큰>" | docker login ghcr.io -u hongsh2233 --password-stdin
docker compose -f docker-compose.prod.yml pull
# APP_KEY가 없을 때만:
docker compose -f docker-compose.prod.yml run --rm backend php artisan key:generate --show
# 출력값을 backend/.env의 APP_KEY= 에 붙여 넣기 → 이 값은 따로 안전한 곳에도 보관
```

## 4. (기존 데이터가 있을 때만) 데이터 옮기기

⚠️ 순서를 꼭 지켜 주세요. **새 서버에서 `migrate`를 먼저 돌리지 말고**, 복원을 먼저 합니다.

기존 서버에서:
```bash
docker compose -f docker-compose.prod.yml exec -T postgres pg_dump -U studycard -d studycard -Fc > studycard.dump
docker run --rm -v studycard_backend_storage:/data -v $PWD:/out alpine tar czf /out/storage.tgz -C /data .
# [확인 필요] 볼륨 이름 — docker volume ls 로 확인(폴더 이름_backend_storage)
```
- ☐ 두 파일(`studycard.dump`, `storage.tgz`)을 새 서버로 복사합니다(scp 등).

새 서버에서:
```bash
docker compose -f docker-compose.prod.yml up -d postgres redis
docker compose -f docker-compose.prod.yml exec -T postgres pg_restore -U studycard -d studycard --no-owner < studycard.dump
docker run --rm -v studycard_backend_storage:/data -v $PWD:/in alpine tar xzf /in/storage.tgz -C /data
```
- 기존 서버는 **새 서버 확인이 끝날 때까지 끄거나 지우지 않습니다.**

## 5. 도메인 연결 + 실행

- ☐ Cloudflare DNS에서 `studycard` A 레코드를 **새 고정 IP**로 바꿉니다.
  - 처음에는 **프록시를 끕니다(회색 구름)**. Caddy가 HTTPS 인증서를 받는 동안 Cloudflare가 가로막지 않게 하기 위해서입니다.
```bash
docker compose -f docker-compose.prod.yml up -d
docker compose -f docker-compose.prod.yml exec -T backend php artisan migrate --force
docker compose -f docker-compose.prod.yml logs caddy --tail 50     # certificate obtained 확인
curl -s https://studycard.exawave.co.kr/api/health                 # {"status":"ok"...}
```
- ☐ 새 DB라면(4장을 안 했다면) 최고관리자를 만듭니다. 비밀번호는 입력하라고 나옵니다.
```bash
docker compose -f docker-compose.prod.yml exec backend php artisan admin:create 관리자메일 관리자이름
# (선택) 샘플 단어 70개
docker compose -f docker-compose.prod.yml exec backend php artisan db:seed --class=SampleWordsSeeder --force
```

## 6. 관리자 화면에서 입력 (https://studycard.exawave.co.kr/admin)

- ☐ 로그인 → **서버 연동 설정**
  - OpenAI API 키 → 저장 → **AI 키 확인**
  - 메일 서버·포트·계정·비밀번호·보내는 주소 → 저장 → **테스트 메일 보내기**
  - 비밀번호 재설정 화면 주소: **아직 받을 화면이 없습니다.** 비워 두세요(아래 "남은 문제" 참고).
  - 약관 버전: 비워 두면 기본값(2026-11-11)을 씁니다.
- ☐ **GPT·제미나이 연결**: 새 DB라면 연결 주소를 새로 만들고, ChatGPT·제미나이에 다시 넣습니다. 4장으로 옮겼으면 기존 주소를 그대로 씁니다.
- ☐ 단어 목록·로그인·공지 등 주요 화면을 한 번씩 눌러 봅니다.
- ☐ 실기기 앱으로 로그인하고 학습해 봅니다. 앱에 들어 있는 서버 주소가 `studycard.exawave.co.kr`이라 도메인이 같으면 앱을 다시 빌드할 필요가 없습니다.

## 7. Cloudflare 마무리

- ☐ A 레코드 **프록시 켜기(주황 구름)**
- ☐ SSL/TLS 모드를 **Full (strict)**로 설정합니다. Caddy가 정식 인증서를 갖고 있으므로 가능합니다.
- ☐ 보안 → Rate limiting 규칙을 추가합니다. 대상은 `/api/v1/auth/*`, `/api/admin/auth/*`입니다.
- ☐ 다시 `https://studycard.exawave.co.kr/admin` 접속을 확인합니다.

## 8. 자동 배포 연결 (GitHub Actions)

GitHub Actions가 서버에 접속할 키를 만듭니다(서버에서 실행).
```bash
ssh-keygen -t ed25519 -f ~/.ssh/github_deploy_key -N ""
echo "$(whoami):$(cat ~/.ssh/github_deploy_key.pub)"     # 이 줄 그대로 복사
cat ~/.ssh/github_deploy_key                             # 개인키(Secrets용)
```
- ☐ GCP 콘솔 → VM → 수정 → **SSH 키**에 위 `사용자이름:공개키` 한 줄을 그대로 붙여 넣습니다. 손으로 조합하면 콜론이 중복되는 함정이 있습니다.
- ☐ GitHub 저장소 → Settings → Secrets and variables → Actions:

| Secret | 값 |
|---|---|
| `VPS_HOST` | 고정 IP |
| `VPS_USERNAME` | `whoami` 결과 |
| `VPS_SSH_KEY` | 개인키 전체 |
| `VPS_DEPLOY_PATH` | `/home/사용자이름/studycard` |
| `SITE_DOMAIN` | `studycard.exawave.co.kr` |

- ☐ Actions → **Deploy to VPS** → Run workflow를 한 번 실행하고, 헬스체크 통과를 확인합니다.
- ☐ 확인이 끝나면 기존 서버를 정리합니다. 그 전에 백업(4장 파일)을 보관했는지 확인하세요.

---

## 남은 문제 (배포는 되지만 알고 계셔야 할 것)

| 문제 | 영향 | 상태 |
|---|---|---|
| Cloudflare 뒤 실제 접속자 IP를 못 받음 | 로그인 횟수 제한(1분 10회)이 여러 사람에게 한꺼번에 걸릴 수 있고, 감사로그 IP가 Cloudflare 주소로 찍힘 | 승인 대기(착수 보고 B) |
| 비밀번호 재설정 화면 없음 | 메일은 나가도 링크를 열 화면이 없음 | 근거 없음, 의논 필요 |
| 개인정보처리방침·계정 삭제 안내 웹페이지 없음 | 플레이 등록 필수 | 의논 필요 |
| 푸시(FCM) 미설정 | 관리자에서 보내도 도착하지 않음 | Firebase 프로젝트 필요 |
| 잠금화면 실기기 미확인 | 출시 전 꼭 확인 | 실기기 테스트 필요 |
