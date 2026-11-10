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
- 등급: `superadmin`(전체) / `admin`(`allowed_menus`에 고른 메뉴만) / `member`(앱 회원).
- 운영(HTTPS)에서는 `.env`에 `AUTH_COOKIE_SECURE=true`.

## 단어 CSV 가져오기

```bash
php artisan terms:import words.csv --deck=1
```

열: `language,text,reading,part_of_speech,level,meanings,example,example_translation` (뜻 여러 개는 `;`).

## 테스트

```bash
php artisan test
```
