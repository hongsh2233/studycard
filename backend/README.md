# studycard backend (Laravel 13)

관리자 API + (나중에) 앱 API. 구조는 교회 사이트(ncpcog)와 같다 — 나중에 ExaCore로 합치기 위해.

## 처음 실행

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate
php artisan storage:link
php artisan admin:create admin@example.com 관리자   # 최고관리자 만들기(비밀번호 입력)
php artisan serve                                  # http://localhost:8000
```

DB는 기본 SQLite. MySQL/PostgreSQL 모두 된다(`.env`의 `DB_*`만 바꾸면 됨 — DB 전용 기능은 쓰지 않음).

## 인증 (교회와 같음)

- `POST /api/admin/auth/login` → 토큰을 HttpOnly 쿠키 `admin_token`으로 발급(Sanctum).
- `auth.cookie:admin_token` 미들웨어가 쿠키를 Bearer 헤더로 옮기고, 쿠키 인증 쓰기 요청은 같은 출처만 허용(`same-origin`).
- 역할(설계서 12장): `superadmin`(전체) / `content_admin`(콘텐츠) / `member_admin`(회원) / `viewer`(조회 전용) / `member`(앱 회원). 모든 변경은 `audit_logs`에.
- 운영(HTTPS)에서는 `.env`에 `AUTH_COOKIE_SECURE=true`.

## 단어 CSV 가져오기

```bash
php artisan terms:import words.csv --deck=1
```

열: `language,text,reading,part_of_speech,level,category,meanings,definition,example,example_translation` (뜻 여러 개는 `;`, `status`는 선택 — 기본 검수대기).

## 앱 API (`/api/v1`)

- `POST /auth/register` — 약관 동의(`terms_agreed`) · 이메일 · 비밀번호 · 닉네임만
- `POST /auth/login`, `GET /auth/me`, `POST /auth/logout` (Bearer 토큰)
- `POST /study-logs` — 단어·예문 조회, 평가, 퀴즈 기록(통계의 근거)

## GPT 연동 MCP

`docs/05-gpt-mcp.md` 참고 (`MCP_API_KEYS`).

## 테스트

```bash
php artisan test
```
