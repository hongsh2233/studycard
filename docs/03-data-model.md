# 03. 데이터 구조 초안 (다국어 공용)

목표: 영어 1차에서 만든 구조를 일본어·중국어에 그대로 쓰기. 영어 전용 칸을 만들지 않는다.

## 단어 (Term)

| 칸 | 예 (영) | 예 (일) | 예 (중) | 비고 |
|---|---|---|---|---|
| language | en | ja | zh | ISO 639-1 |
| text | apple | 林檎 / りんご | 苹果 | 표기 |
| reading | /ˈæp.əl/ | りんご | píngguǒ | 발음기호·후리가나·병음(성조 포함) |
| partOfSpeech | noun | 名詞 | 名词 | 언어별 값 목록 |
| level | 초3 | JLPT N5 | HSK 1 | 언어별 등급 체계를 그대로 |

## 뜻 (Sense) — 한 단어에 여러 개

`termId`, `meaningLang`(ko), `meaning`, `order`.

## 예문 (Example)

`termId`, `text`, `translation`, `topic`(관심사, 2차), `source`(자체/AI초안), `reviewStatus`(초안/검수완료), `reviewedBy`.

## 소리 연상 (Mnemonic)

`termId`, `text`(한국어 한 줄), `imageId` — **언어마다 새로 쓴다** (한국어 소리로 잇는 방식이라 번역 불가).

## 미디어

`Image`(termId, file, license) · `Audio`(termId 또는 exampleId, language, voice, file) — 음성은 미리 만들어 저장.

## 단어장 (Deck)

`language`, `name`, `kind`(학년/시험/사용자), `terms[]`.

## 학습 (사용자별)

- `Review`(userId, termId, 다음 복습일, 간격, 쉬움 정도, 연속 정답) — 간격 반복은 규칙(SM-2 계열)으로.
- `Answer`(userId, termId, 출처: 잠금화면/퀴즈, 알아요·몰라요·정답·오답, 시각).

## 확장 시 주의

- 일본어: 한자 + 가나 두 표기, 후리가나 표시, 세로 공간 넉넉히.
- 중국어: 간체/번체 선택, 성조 표기·발음 음성 필수.
- 글꼴: 한·중·일 모두 지원하는 글꼴(예: Noto Sans CJK)로 처음부터.
