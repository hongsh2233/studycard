# 05. GPT 연동 MCP

대표님 지시(2026-11-11): GPT와 연동되는 MCP 기능. 백엔드 `POST /api/mcp/{키}` (`app/Http/Controllers/Api/Mcp/McpController.php`).

## 서버 설정

`backend/.env`에 키를 넣는다(쉼표로 여러 개, 값은 문서·채팅에 적지 않는다). 비우면 MCP 전체가 꺼진다.

```
MCP_API_KEYS=길고-추측하기-어려운-문자열
```

## ChatGPT에 연결

ChatGPT → 설정 → 커넥터(개발자 모드) → 새 커넥터
- URL: `https://{도메인}/api/mcp/{키}`
- 인증: 없음 (키가 주소에 들어 있음 — jia-board와 같은 방식)

## GPT가 쓸 수 있는 도구

| 도구 | 하는 일 |
|---|---|
| `search_terms` | 단어 표기·한국어 뜻으로 검색(등록 전 중복 확인) |
| `get_term` | 단어 한 개 전체(뜻·영영 정의·예문·상태) |
| `create_term_draft` | 단어 초안 등록 — **항상 검수대기**, 예문은 `AI 초안`으로 표시. 같은 단어가 있으면 거절 |
| `list_review_queue` | 검수대기 단어 목록 |
| `get_stats` | 많이 본 단어·예문, 활동 많은 회원(닉네임만 — 이메일은 넘기지 않음) |

게시·삭제·회원 정보 수정은 일부러 열지 않았다(설계서 15장: AI 콘텐츠 자동 공개 금지). GPT가 한 변경은 감사로그에 `GPT(MCP)`로 남는다.
