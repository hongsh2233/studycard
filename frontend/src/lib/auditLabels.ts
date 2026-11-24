// 감사로그 action → 사람이 읽는 문장(대시보드 "최근 활동"·감사로그 화면)
const LABELS: Record<string, string> = {
  'word.created': '단어 등록',
  'word.updated': '단어 수정',
  'word.deleted': '단어 삭제',
  'word.bulk_status': '단어 상태 일괄 변경',
  'word.ai_generated': 'AI 단어 생성',
  'word.approved': '단어 승인·게시',
  'word.approved_edited': '단어 수정 후 승인·게시',
  'word.rejected': '단어 반려',
  'word.regenerated': 'AI 재생성',
  'word.imported': 'CSV 등록',
  'word.import_failed': 'CSV 업로드 실패',
  'ai_job.created': 'AI 대량생성 요청',
  'ai_job.retried': 'AI 실패 건 재시도',
  'category.created': '카테고리 추가',
  'category.updated': '카테고리 수정',
  'category.deleted': '카테고리 삭제',
  'course.created': '과정 추가',
  'course.updated': '과정 수정',
  'course.deleted': '과정 삭제',
  'course.reordered': '과정 세트 순서 변경',
  'study_set.created': '세트 추가',
  'study_set.updated': '세트 수정',
  'study_set.deleted': '세트 삭제',
  'study_set.words_added': '세트에 단어 추가',
  'study_set.word_removed': '세트에서 단어 빼기',
  'study_set.reordered': '세트 단어 순서 변경',
  'member.status': '회원 상태 변경',
  'member.study_reset': '회원 학습 초기화',
  'member.password_reset_sent': '비밀번호 재설정 안내',
  'member.course_assigned': '회원 과정 배정',
  'notice.created': '공지 작성',
  'notice.updated': '공지 수정',
  'notice.deleted': '공지 삭제',
  'push.created': '푸시 발송/예약',
  'push.cancelled': '푸시 예약 취소',
  'settings.updated': '서비스 설정 변경',
  'server_config.updated': '서버 연동 설정 변경',
  'mcp.key_created': 'GPT·제미나이 연결 주소 생성',
  'mcp.key_rotated': 'GPT·제미나이 연결 주소 새로 발급',
  'mcp.key_deleted': 'GPT·제미나이 연결 끊기',
  'admin.created': '관리자 추가',
  'admin.updated': '관리자 수정',
  'admin.deleted': '관리자 삭제',
}

export function actionLabel(action: string, after?: Record<string, unknown> | null): string {
  const base = LABELS[action] ?? action
  if (action === 'word.bulk_status' && after?.count !== undefined) return `${base} (${after.count}개)`
  if (action === 'word.imported' && after?.created !== undefined) return `${base} (${after.created}개)`
  if (after && typeof after.word === 'string') return `${base} · ${after.word}`
  if (after && typeof after.title === 'string') return `${base} · ${after.title}`
  return base
}

export const ACTION_GROUPS: Record<string, string> = { word: '단어', ai_job: 'AI', category: '카테고리', course: '과정', study_set: '세트', member: '회원', notice: '공지', push: '푸시', settings: '설정', admin: '관리자' }
