# studycard backend (Laravel 13)

관리자 API + 앱 API. 구조는 교회 사이트(ncpcog)와 같다 — 나중에 ExaCore로 합치기 위해.
기준은 「영단어 스터디 카드 설계 제안서」(HF-000078) — 데이터는 23장, API는 24장 그대로.

## 처음 실행

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate
php artisan storage:link
php artisan admin:create admin@example.com 관리자   # 최고관리자 만들기(비밀번호 입력)
php artisan serve                                  # http://localhost:8000
php artisan queue:work                             # AI 대량 생성 큐(운영은 docker-compose의 queue-worker)
php artisan schedule:work                          # 예약 푸시(운영은 scheduler 컨테이너)
```

DB는 기본 SQLite. MySQL/PostgreSQL 모두 된다(`.env`의 `DB_*`만 바꾸면 됨 — DB 전용 기능은 쓰지 않음).
`.env`에는 서버가 켜지는 데 필요한 값(APP_KEY·APP_URL·DB·Redis)만 둔다. OpenAI 키·메일(SMTP) 계정·비밀번호 재설정 링크·약관 버전은
관리자 > **서버 연동 설정**(최고관리자)에서 등록 — `settings` 표 `server.*` 행에 `APP_KEY`로 암호화 저장(`app/Support/ServerConfig.php`, 회의 11-24 §1).
화면 값이 없으면 예전 `.env` 값(`OPENAI_API_KEY`, `MAIL_*`, `APP_RESET_PASSWORD_URL`, `TERMS_VERSION`, `MCP_API_KEYS`)을 그대로 쓴다.
⚠️ `APP_KEY`가 바뀌면 화면에서 등록한 값을 읽지 못한다(서버 이전 시 그대로 옮길 것).

## 인증 (교회와 같음)

- `POST /api/admin/auth/login` → 토큰을 HttpOnly 쿠키 `admin_token`으로 발급(Sanctum).
- 역할(설계서 15장): `superadmin` / `content_admin` / `member_admin` / `viewer` (+ 앱 회원 `member`). 콘텐츠 관리자 게시 여부는 서비스 설정.
- 모든 변경은 `audit_logs`(누가·언제·무엇을·이전값→변경값). 운영(HTTPS)에서는 `AUTH_COOKIE_SECURE=true`.

## 관리자 API (`/api/admin`)

| 영역 | 경로 |
|---|---|
| 단어 | `GET/POST /words` · `GET/PUT/DELETE /words/:id` · `POST /words/bulk-status` |
| 검수 | `GET /review` · `POST /words/:id/review`(승인·수정 후 승인 → 게시) · `/reject` · `/regenerate` |
| CSV | `GET /words/import/template` · `POST /words/import`(미리보기) · `PUT /words/imports/:id/rows` · `/commit` · `/cancel` |
| AI | `POST /words/ai-generate` · `POST /words/ai-generate-batch` · `GET /words/ai-jobs(/:id)` · `POST /words/ai-jobs/:id/retry` |
| 과정 | `categories` · `courses`(+`/reorder`) · `study-sets`(+`/words`, `/reorder`) |
| 회원 | `GET /users(/:id)` · `PATCH /users/:id/status` · `POST /users/:id/reset-study-data` · `/password-reset` · `PUT /users/:id/course` |
| 운영 | `notices` · `push`(+`/preview`, `/:id/cancel`) · `GET/PUT /settings` · `GET /stats` · `GET /audit-logs` · `admins` · `GET /dashboard` |

## 앱 API (`/api/v1`, Bearer 토큰)

`POST /auth/signup · login · logout · forgot-password · reset-password` ·
`GET/PUT/DELETE /me` · `GET/PUT /me/preferences` · `POST /me/onboarding` ·
`GET /study/today` · `POST /study/sessions` · `GET /study/sessions/:id/next` · `POST …/review` · `POST …/complete` · `GET /review/due` ·
`POST /quiz/sessions`(choice·spelling·blank) · `GET …/next` · `POST …/answer` · `POST …/complete` ·
`GET /stats/today · week · weak-words` · `GET /notices` · `POST /study-logs`(조회 이벤트) ·
`GET /lock/cards` · `POST /lock/answers`(잠금화면 카드 — 복습할 때가 된 단어만 일정 반영, 상황 단어·지금 상황 포함)

**상황별 노출**: `GET /study/today`에 `context`·`context_words`, 관리자 `GET /api/admin/context?region=`GET /lock/cards` · `POST /lock/answers`(잠금화면 카드 — 복습할 때가 된 단어만 일정 반영)date=`(꼬리표 목록·지금 상황 미리보기·음력 명절 날짜). 날씨는 Open-Meteo(키 없음). 음력은 PHP `intl` 필요.

**샘플 단어**: `php artisan db:seed --class=SampleWordsSeeder` — 과정 2개·세트 7개·단어 70개(태그 "샘플", 예문은 직접 지은 문장).

세션 `POST /study/sessions`의 `mode`: `today`(이어하기) · `extra`(복습 3개 더) · `review`(복습 탭) · `words`(약점 단어 다시 학습, `word_ids`).

정지·탈퇴 회원은 로그인과 학습 API가 막힌다(`member.active`). 소셜 로그인(Google·Kakao)과 이메일 인증은 앱·키가 정해진 뒤.

## 단어 CSV (명령)

```bash
php artisan words:import words.csv --set=1 --duplicate=skip
```

열: `word,partOfSpeech,meaningKo,definitionEn,exampleEn,exampleKo,level,category` — 모두 필수, 카테고리는 미리 만든 이름. 등록되면 검수대기.

## GPT 연동 MCP

`docs/05-gpt-mcp.md` 참고 (`MCP_API_KEYS`).

## 테스트

```bash
php artisan test
```
