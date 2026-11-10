#!/bin/sh
# 2026-10-06 오픈 전 점검 — 운영(APP_ENV=production)에서는 컨테이너 시작 시 config/route/
# event/view 캐시를 만들어 매 요청마다 설정·라우트 파일을 다시 읽지 않게 한다. 캐시는
# 컨테이너 런타임 환경변수(env_file)를 기준으로 만들어야 해서 이미지 빌드가 아니라 시작
# 시점에 한다. 로컬 개발(bind mount)에선 캐시가 소스 변경을 가리므로 건너뛴다.
# backend/scheduler/queue-worker 세 컨테이너가 모두 이 이미지를 쓰므로 함께 적용된다.
set -e

if [ "$APP_ENV" = "production" ]; then
    php artisan optimize || echo "[entrypoint] artisan optimize 실패 — 캐시 없이 계속 기동합니다." >&2
fi

exec "$@"
