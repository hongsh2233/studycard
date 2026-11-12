# studycard

잠금화면에서 단어를 반복해 보고, 누르면 그림·예문·퀴즈로 깊게 외우는 **단어 학습 앱**.
처음엔 영어(한국 학생·성인)로 시작하고, 같은 구조로 **일본어·중국어**로 넓힌다.

> 상태: **백오피스 개발 중** (2026-11-10~) · 업무코드 EXA002-00003(이전 HF-000077). 사용자 앱(FE)은 대표님 결정 대기.

| 폴더 | 내용 |
|---|---|
| [backend/](backend/README.md) | Laravel 13 API — 과정·세트·단어(영영·CEFR·발음), 검수 상태, 관리자 역할 4종·감사로그, 회원 가입·통계 API, GPT 연동 MCP |
| [frontend/](frontend/README.md) | Next.js 14 관리자 화면 — 대시보드·단어(일괄 승인)·예문 검수·과정·세트·CSV·회원(상세·정지)·통계·감사로그·관리자 계정 |

## 문서

| 문서 | 내용 |
|---|---|
| [docs/01-review.md](docs/01-review.md) | 제안서 3종 검토 요약 · 위험 2가지 · 1차 범위 제안 |
| [docs/02-decisions.md](docs/02-decisions.md) | 고객에게 받을 답 · 우리가 정한 것 · 아직 열린 것 |
| [docs/03-data-model.md](docs/03-data-model.md) | 다국어(영·일·중) 공용 데이터 구조 초안 |
| [docs/04-lockscreen-poc.md](docs/04-lockscreen-poc.md) | 잠금화면 카드 시제품 계획과 대안 |
| [docs/05-gpt-mcp.md](docs/05-gpt-mcp.md) | GPT 연동 MCP — 연결 방법과 도구 |

설계 기준: 「영단어 스터디 카드 — 서비스 기획 및 설계 제안서」(HF-000078, 구글 드라이브 `영단어_스터디카드_설계초안`).

원본 제안서: 구글 드라이브 `하성윤` 폴더 (「영단어 학습 앱 개발 제안서」 원안·수정본, 「학년별·단계별 교육 콘텐츠 확장안」).

## 운영 배포 (VPS, 교회 사이트와 같은 사양)

PostgreSQL 16 · Redis 7 · Caddy(HTTPS 자동) · 이미지는 GitHub Actions가 ghcr.io(비공개)에 빌드 → 서버는 pull만.

1. 서버(Ubuntu, Docker, 2GB 스왑)에 저장소 clone
2. 루트 `.env`(`.env.production.example`), `backend/.env`(`backend/.env.production.example`) 작성 — `APP_KEY`는 `php artisan key:generate --show`
3. 도메인 DNS A레코드 → 서버 IP
4. 저장소 Secrets: `VPS_HOST`, `VPS_USERNAME`, `VPS_SSH_KEY`, `VPS_DEPLOY_PATH`, `SITE_DOMAIN`
5. Actions → **Deploy to VPS** 실행 → 서버에서 `docker compose -f docker-compose.prod.yml exec backend php artisan admin:create 이메일 이름`
