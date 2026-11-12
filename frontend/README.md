# studycard frontend (Next.js 14) — 관리자 화면

교회 사이트(ncpcog) 관리자와 같은 구성(사이드바·인증 가드·`adminApi` 방식). 사용자 화면(FE)은 아직 미정.

```bash
npm install
npm run dev        # http://localhost:3000/admin  (/api → http://localhost:8000 프록시)
```

## 배포 — 호스팅 결정 전이라 두 방식 모두 지원

| 방식 | 명령 | 올리는 법 |
|---|---|---|
| Node 서버 (교회와 같음) | `npm run build && npm start` | 리버스 프록시(Caddy 등)가 `/api`는 라라벨, 나머지는 Next로 |
| 일반 PHP 호스팅 | `npm run build:static` | `out/` 안의 내용을 라라벨 `backend/public/`에 복사 (`out/admin` → `public/admin`) |

정적 빌드에서는 동적 경로(`[id]`)를 못 쓰므로 수정 화면 주소는 `/admin/terms/edit?id=12`처럼 쿼리로 둔다.

## 로고

회사 로고(메가버시티)는 `public/brand/megaversity-logo.png`에 두면 관리자 로그인·사이드바에 나온다. 파일이 없으면 글자로 대신 표시한다.
