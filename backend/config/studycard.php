<?php

return [
    // 회원가입 약관 버전 — 약관을 바꾸면 올린다(가입 시 회원에 기록, 설계서 5·29장)
    'terms_version' => env('TERMS_VERSION', '2026-11-11'),

    // 비밀번호 재설정 메일 링크가 열 화면(앱). ?token=…&email=… 이 붙는다.
    'reset_password_url' => env('APP_RESET_PASSWORD_URL', rtrim((string) env('APP_URL', 'http://localhost'), '/').'/reset-password'),

    // GPT 연동 MCP 키(쉼표로 여러 개). 비우면 /api/mcp 전체가 꺼진다.
    'mcp_keys' => array_values(array_filter(array_map('trim', explode(',', (string) env('MCP_API_KEYS', ''))))),
];
