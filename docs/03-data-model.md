# 03. 데이터 구조 (설계서 HF-000078 23장 그대로)

**영어 단어 서비스.** 일본어·중국어 등 다른 언어는 어떤 제안서·설계서에도 없다(2026-11-12 정정 — 이전 버전의 "다국어 공용 구조"는 근거 없이 들어갔던 것).
구현: `backend/database/migrations/2026_11_10_000001_create_vocabulary_tables.php`.

## 콘텐츠

| 테이블 | 칸 | 비고 |
|---|---|---|
| `words` | word · part_of_speech · meaning_ko · definition_en · example_en · example_ko · level(CEFR) · category_id | 17장 **필수** — 검수요청·게시 때 검사 |
| | pronunciation_text · pronunciation_us_path · pronunciation_uk_path · image_path · image_license · synonyms · antonyms · tags | 선택. 발음 음성은 **미국·영국 칸이 따로**, 미리 만들어 저장 |
| | status: draft / review / published / hidden / failed | 사용자에게는 published만 |
| | source: manual / csv / ai / mcp · ai_draft(검수 화면 오른쪽) · review_note(반려 사유) · reviewed_by/at · published_at | 19장 검수 |
| `categories` | name · parent_id · sort_order | |
| `courses` | title · description · level · cover_path · status(draft/published/hidden) · sort_order | 20.2 |
| `study_sets` | course_id · title · description · level · category_id · sequence · status | 20.1 |
| `study_set_words` | study_set_id · word_id · sequence | 드래그로 순서 |

## 회원 · 학습

| 테이블 | 칸 | 비고 |
|---|---|---|
| `users` | email · nickname · provider(email/google/kakao) · status(pending/active/suspended/withdrawn) · level · course_id · course_assigned_by(auto/admin) · onboarded_at · terms_version | 관리자도 같은 테이블, role로 구분 |
| `user_preferences` | daily_goal · definition_mode(ko/en/ko_en) · pronunciation_mode(us/uk/both) · font_size · notification_time · reduce_motion · auto_play_audio · purpose | 관리자가 변경을 막으면 기본값 강제 |
| `user_word_states` | status(new/learning/review/relearning/mastered) · stability · difficulty · last_reviewed_at · next_review_at · review/correct/wrong_count | 간격은 `ReviewScheduler` |
| `study_sessions` | kind(study/quiz) · quiz_type · session_date · queue · new/review/correct/wrong_count · started_at · completed_at | 이어하기 |
| `study_logs` | word_id · session_id · type(learn/review/quiz/view/example_view) · rating · is_correct | 통계의 근거 |

## 운영

`settings`(22장 서비스 설정, key/value) · `word_imports`(CSV 미리보기·결과) · `ai_jobs`/`ai_job_items`(AI 대량 생성 큐) ·
`notices` · `push_messages` · `audit_logs`(누가·언제·무엇을·이전값→변경값).

## 복습 간격 (9장)

`App\Services\Review\ReviewScheduler` 인터페이스 → 기본 구현 `DefaultReviewScheduler`.
첫 평가: AGAIN 1분 · HARD 6시간 · GOOD 1일 · EASY 3일(서비스 설정에서 바꿈). 이후 직전 간격 × 1.2 / 2.5 / 3.5. 간격이 21일(설정) 이상이면 MASTERED.
화면·API에 간격을 하드코딩하지 않는다.

## 상황별 노출 (2026-11-12 추가)

- `words.contexts` — 상황 꼬리표 배열. 종류: 시간대(`time:morning|afternoon|evening|night`) · 날씨(`weather:clear|cloudy|rain|snow|hot|cold`) ·
  계절(`season:*`) · 요일·휴일(`day:weekend|holiday`) · 명절·기념일(`holiday:seollal|chuseok|buddha|newyear|independence|children|parents|memorial|liberation|foundation|hangul|christmas`).
  목록·라벨은 `App\Services\Context\Contexts`.
- `user_preferences.region` — 날씨 지역(시·도 17곳, 없으면 서비스 설정 `default_region`). 휴대폰 위치 권한은 쓰지 않는다.
- 지금 상황 = 시간대(서울 시각, 앱은 기기 시각) + 계절 + 주말/공휴일 + 3일 안의 명절 + 지역 날씨(Open-Meteo, 30분 캐시, 실패 시 날씨만 제외).
  음력 명절은 ICU 단기 달력으로 계산(PHP `intl` 필요 — Dockerfile에 추가).
- 노출: 잠금화면 카드에서 `context_exposure_ratio`%(기본 30) 확률로 상황 단어, 오늘학습 홈 "지금 어울리는 단어" 3개. 서비스 설정에서 끄고 켬.
