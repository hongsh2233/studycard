// 관리자 API — 교회(ncpcog) frontend/src/lib/adminApi.ts와 같은 req() 방식(admin_token HttpOnly 쿠키).
// 경로는 설계서(HF-000078) 24장 API 설계를 따른다.
const API_BASE = '/api/admin'

export interface AdminPaginationMeta {
  current_page: number
  last_page: number
  total: number
  per_page: number
}

// 설계서 17·19·26.3장 — 상태
export const WORD_STATUSES: Record<string, string> = { draft: '임시저장', review: '검수대기', published: '게시', hidden: '숨김', failed: '오류' }
export const OPEN_STATUSES: Record<string, string> = { draft: '임시저장', published: '공개', hidden: '비공개' }
export const WORD_SOURCES: Record<string, string> = { manual: '직접 입력', csv: 'CSV', ai: 'AI 생성', mcp: 'GPT(MCP)' }
export const CEFR = ['A1', 'A2', 'B1', 'B2', 'C1', 'C2']
export const POS = ['noun', 'verb', 'adjective', 'adverb', 'pronoun', 'preposition', 'conjunction', 'interjection', 'phrase']
export const ADMIN_ROLES: Record<string, string> = { superadmin: '최고관리자', content_admin: '콘텐츠 관리자', member_admin: '회원 관리자', viewer: '조회 전용' }
export const ROLE_LABELS: Record<string, string> = { ...ADMIN_ROLES, member: '회원' }
export const MEMBER_STATUSES: Record<string, string> = { pending: '인증 대기', active: '정상', suspended: '정지', withdrawn: '탈퇴' }
export const PROVIDERS: Record<string, string> = { email: '이메일', google: 'Google', kakao: 'Kakao' }
export const DEFINITION_MODES: Record<string, string> = { ko: '영한', en: '영영', ko_en: '영한+영영' }
export const PRONUNCIATION_MODES: Record<string, string> = { us: '미국식', uk: '영국식', both: '둘 다' }
export const FONT_SIZES: Record<string, string> = { normal: '보통', large: '크게', xlarge: '아주 크게' }
export const AI_ITEM_STATUSES: Record<string, string> = { queued: '대기', generating: '생성 중', review_required: '검수 필요', completed: '완료', failed: '실패' }
export const NOTICE_STATUSES: Record<string, string> = { draft: '임시저장', published: '게시', ended: '종료' }
export const PUSH_TARGETS: Record<string, string> = { all: '전체', member: '특정 회원', level: '특정 레벨', not_studied_today: '오늘 미학습', inactive_7d: '7일 미접속' }
export const PUSH_STATUSES: Record<string, string> = { scheduled: '예약', sent: '발송 완료', cancelled: '취소', failed: '실패' }

export type Area = 'content' | 'members' | 'notices' | 'stats' | 'audit' | 'admins' | 'settings'
export type Permission = 'read' | 'write' | null

export interface AdminUser {
  id: number
  name: string
  nickname: string | null
  email: string
  role: string
  status: string
  last_login_at: string | null
  created_at: string
  permissions: Record<Area, Permission> & { publish: boolean }
}

export interface Category { id: number; name: string; parent_id: number | null; sort_order: number; words_count?: number; parent?: { id: number; name: string } | null }

export interface WordRow {
  id: number
  word: string
  part_of_speech: string | null
  meaning_ko: string | null
  level: string | null
  category: string | null
  status: string
  source: string
  has_us: boolean
  has_uk: boolean
  has_image: boolean
  missing: string[]
  updated_at: string
  review_requested_at?: string | null
  overdue?: boolean
}

export interface AiDraft {
  part_of_speech?: string
  meaning_ko?: string
  definition_en?: string
  example_en?: string
  example_ko?: string
  level?: string
  synonyms?: string[]
  antonyms?: string[]
  image_prompt?: string
}

export interface WordDetail {
  id: number
  word: string
  part_of_speech: string | null
  meaning_ko: string | null
  definition_en: string | null
  example_en: string | null
  example_ko: string | null
  level: string | null
  category_id: number | null
  category: string | null
  pronunciation_text: string | null
  synonyms: string[] | null
  antonyms: string[] | null
  tags: string[] | null
  contexts: string[] | null
  image_prompt: string | null
  image_license: string | null
  status: string
  source: string
  ai_draft: AiDraft | null
  review_note: string | null
  review_requested_at: string | null
  reviewed_at: string | null
  reviewer: string | null
  published_at: string | null
  pronunciation_us_url: string | null
  pronunciation_uk_url: string | null
  image_url: string | null
  missing: string[]
  study_sets: { id: number; title: string }[]
  updated_at: string
}

export interface ImportRow { line: number; data: Record<string, string>; errors: string[]; duplicate: boolean }
export interface WordImport {
  id: number
  filename: string
  status: 'previewed' | 'committed' | 'cancelled' | 'failed'
  error: string | null
  duplicate_policy: 'skip' | 'update' | 'error'
  total_rows: number
  valid_rows: number
  invalid_rows: number
  created_count: number
  updated_count: number
  rows?: ImportRow[]
  created_at: string
  committed_at: string | null
}

export interface AiJob { id: number; total: number; created_at: string; user?: { id: number; name: string } | null; queued: number; review_required: number; completed: number; failed: number }
export interface AiJobItem { id: number; input: string; status: string; attempts: number; error: string | null; word_id: number | null; word?: { id: number; word: string; status: string } | null }

export interface Course { id: number; title: string; description: string | null; level: string | null; status: string; sort_order: number; cover_url: string | null; study_sets_count?: number }

export interface StudySet {
  id: number
  course_id: number | null
  title: string
  description: string | null
  level: string | null
  category_id: number | null
  sequence: number
  status: string
  words_count?: number
  course?: { id: number; title: string } | null
  category?: { id: number; name: string } | null
}

export interface SetWord { id: number; word: string; part_of_speech: string | null; meaning_ko: string | null; level: string | null; status: string }

export interface MemberRow {
  id: number
  nickname: string | null
  email: string
  status: string
  level: string | null
  provider: string
  created_at: string
  last_login_at: string | null
  daily_goal: number | null
  total_words: number
  accuracy: number | null
}

export interface Preference {
  daily_goal: number
  definition_mode: string
  pronunciation_mode: string
  font_size: string
  notification_time: string | null
  reduce_motion: boolean
  auto_play_audio: boolean
  lock_screen_enabled?: boolean
  can_change_definition_mode: boolean
  can_change_pronunciation_mode: boolean
  purpose?: string | null
}

export interface MemberDetail {
  member: {
    id: number; nickname: string | null; email: string; status: string; suspended_reason: string | null; provider: string; level: string | null
    course_id: number | null; course_assigned_by: string | null; course: { id: number; title: string } | null
    terms_version: string | null; terms_agreed_at: string | null; created_at: string; last_login_at: string | null; withdrawn_at: string | null; onboarded_at: string | null
  }
  learning: { total_words: number; total_reviews: number; mastered: number; accuracy: number | null; daily_goal: number; streak: { current: number; longest: number } }
  preference: Preference
  recent: { day: string; events: number; wrong: number }[]
  courses: { id: number; title: string; level: string | null }[]
}

export interface Notice { id: number; title: string; body: string; starts_at: string | null; ends_at: string | null; is_popup: boolean; status: string; created_at: string }
export interface PushMessage { id: number; title: string; body: string; target: string; target_value: string | null; scheduled_at: string | null; status: string; recipient_count: number; error: string | null; sent_at: string | null; created_at: string }

export interface Settings {
  default_daily_goal: number
  review_first: boolean
  max_new_words_per_day: number
  default_course_id: number | null
  default_definition_mode: string
  allow_user_definition_mode: boolean
  default_pronunciation_mode: string
  allow_user_pronunciation_mode: boolean
  interval_again_minutes: number
  interval_hard_minutes: number
  interval_good_minutes: number
  interval_easy_minutes: number
  mastered_after_days: number
  content_admin_can_publish: boolean
  ai_model: string
  ai_timeout_seconds: number
  ai_retry_count: number
  ai_banned_words: string[]
  csv_duplicate_policy: string
  audio_source: string
  context_exposure_enabled: boolean
  context_exposure_ratio: number
  context_weather_enabled: boolean
  default_region: string
}

export interface Stats {
  days: number
  kpi: { dau: number; wau: number; signup_to_first_study: number | null; daily_completion_rate: number | null; retention_7d: number | null; avg_session_seconds: number; signups: number }
  totals: { events: number; active_members: number; word_views: number; example_views: number }
  top_words: { id: number; word: string; views: number; members: number }[]
  top_examples: { id: number; word: string; example_en: string; views: number }[]
  wrong_words: { id: number; word: string; attempts: number; wrong: number; rate: number }[]
  level_churn: { level: string; members: number; inactive: number; rate: number }[]
  top_members: { id: number; nickname: string | null; email: string; events: number; active_days: number }[]
}

export interface AuditRow {
  id: number
  actor: string
  action: string
  target_type: string | null
  target_id: number | null
  before: Record<string, unknown> | null
  after: Record<string, unknown> | null
  ip: string | null
  created_at: string
}

export interface Dashboard {
  kpi: { members: number; new_today: number; dau: number; completion_rate: number | null; review_queue: number; error_content: number }
  warnings: { level: 'error' | 'warn'; text: string; href: string }[]
  word_counts: Record<string, number>
  recent_activity: Pick<AuditRow, 'id' | 'actor' | 'action' | 'target_type' | 'target_id' | 'after' | 'created_at'>[]
}

type Result<T> = { data: T | null; error: string | null; errors: Record<string, string[]> | null }

async function req<T>(path: string, options: RequestInit = {}): Promise<Result<T>> {
  const isFormData = typeof FormData !== 'undefined' && options.body instanceof FormData
  const headers: Record<string, string> = {
    ...(isFormData ? {} : { 'Content-Type': 'application/json' }),
    Accept: 'application/json',
    ...((options.headers as Record<string, string>) ?? {}),
  }

  try {
    const res = await fetch(`${API_BASE}${path}`, { ...options, headers })
    if (res.status === 401 && !path.startsWith('/auth/')) {
      window.location.href = '/admin/login'
      return { data: null, error: '인증이 만료되었습니다.', errors: null }
    }
    const json = await res.json()
    if (!res.ok) return { data: null, error: json.message ?? '요청에 실패했습니다.', errors: json.errors ?? null }
    return { data: json as T, error: null, errors: null }
  } catch {
    return { data: null, error: '서버에 연결할 수 없습니다.', errors: null }
  }
}

const json = (method: string, body?: unknown): RequestInit => ({ method, body: body === undefined ? undefined : JSON.stringify(body) })
// 파일이 있는 저장 — 수정은 라라벨 관례대로 POST + _method=PUT
const form = (fd: FormData, put: boolean): RequestInit => {
  if (put) fd.append('_method', 'PUT')
  return { method: 'POST', body: fd }
}

function qs(params: Record<string, string | number | boolean | undefined | null>): string {
  const q = new URLSearchParams()
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== null && v !== '' && v !== false) q.set(k, String(v === true ? 1 : v))
  })
  const s = q.toString()
  return s ? `?${s}` : ''
}

type Paged<T> = { data: T[]; meta: AdminPaginationMeta }
type Msg = { message: string }

export const adminApi = {
  auth: {
    login: (email: string, password: string) => req<{ user: AdminUser }>('/auth/login', json('POST', { email, password })),
    me: () => req<{ user: AdminUser | null }>('/auth/me'),
    logout: () => req<Msg>('/auth/logout', json('POST')),
    changePassword: (payload: { current_password: string; password: string; password_confirmation: string }) => req<Msg>('/auth/password', json('PUT', payload)),
  },

  dashboard: () => req<Dashboard>('/dashboard'),

  words: {
    list: (params: { status?: string; level?: string; category_id?: string; source?: string; q?: string; missing_audio?: boolean; sort?: string; page?: number }) =>
      req<Paged<WordRow> & { status_counts: Record<string, number> }>(`/words${qs(params)}`),
    get: (id: number) => req<{ word: WordDetail }>(`/words/${id}`),
    save: (id: number | null, fd: FormData) => req<{ word: WordDetail } & Msg>(id ? `/words/${id}` : '/words', form(fd, !!id)),
    remove: (id: number) => req<Msg>(`/words/${id}`, json('DELETE')),
    bulkStatus: (ids: number[], status: string) => req<Msg & { skipped: string[] }>('/words/bulk-status', json('POST', { ids, status })),
    aiGenerate: (word: string, part_of_speech?: string) => req<{ word: WordDetail } & Msg>('/words/ai-generate', json('POST', { word, part_of_speech })),
  },

  review: {
    list: (page = 1, source?: string) => req<Paged<WordRow>>(`/review${qs({ page, source })}`),
    approve: (id: number, values?: Record<string, unknown>) => req<{ word: WordDetail } & Msg>(`/words/${id}/review`, json('POST', values ? { values } : {})),
    reject: (id: number, reason: string) => req<Msg>(`/words/${id}/reject`, json('POST', { reason })),
    regenerate: (id: number) => req<{ word: WordDetail } & Msg>(`/words/${id}/regenerate`, json('POST')),
  },

  imports: {
    templateUrl: `${API_BASE}/words/import/template`,
    list: () => req<Paged<WordImport>>('/words/imports'),
    upload: (fd: FormData) => req<{ import: WordImport }>('/words/import', { method: 'POST', body: fd }),
    get: (id: number) => req<{ import: WordImport }>(`/words/imports/${id}`),
    updateRows: (id: number, rows: { line: number; data: Record<string, string> }[]) => req<{ import: WordImport }>(`/words/imports/${id}/rows`, json('PUT', { rows })),
    commit: (id: number) => req<{ import: WordImport } & Msg>(`/words/imports/${id}/commit`, json('POST')),
    cancel: (id: number) => req<Msg>(`/words/imports/${id}/cancel`, json('POST')),
  },

  ai: {
    jobs: (page = 1) => req<Paged<AiJob>>(`/words/ai-jobs${qs({ page })}`),
    job: (id: number) => req<{ job: AiJob; items: AiJobItem[] }>(`/words/ai-jobs/${id}`),
    batch: (words: string, study_set_id?: number | null) => req<{ job: AiJob } & Msg>('/words/ai-generate-batch', json('POST', { words, study_set_id })),
    retry: (id: number) => req<Msg>(`/words/ai-jobs/${id}/retry`, json('POST')),
    retryItem: (id: number) => req<Msg>(`/words/ai-job-items/${id}/retry`, json('POST')),
  },

  categories: {
    list: () => req<{ data: Category[] }>('/categories'),
    save: (id: number | null, payload: { name: string; parent_id: number | null; sort_order: number }) =>
      req<{ category: Category } & Msg>(id ? `/categories/${id}` : '/categories', json(id ? 'PUT' : 'POST', payload)),
    remove: (id: number) => req<Msg>(`/categories/${id}`, json('DELETE')),
  },

  courses: {
    list: () => req<{ data: Course[] }>('/courses'),
    get: (id: number) => req<{ course: Course; study_sets: (StudySet & { words_count: number })[]; members: number }>(`/courses/${id}`),
    save: (id: number | null, fd: FormData) => req<{ course: Course } & Msg>(id ? `/courses/${id}` : '/courses', form(fd, !!id)),
    remove: (id: number) => req<Msg>(`/courses/${id}`, json('DELETE')),
    reorder: (id: number, ids: number[]) => req<Msg>(`/courses/${id}/reorder`, json('POST', { ids })),
  },

  studySets: {
    list: (courseId?: number) => req<{ data: StudySet[] }>(`/study-sets${qs({ course_id: courseId })}`),
    get: (id: number, q?: string) => req<{ study_set: StudySet; words: SetWord[]; candidates: SetWord[] }>(`/study-sets/${id}${qs({ q })}`),
    save: (id: number | null, payload: Partial<StudySet>) => req<{ study_set: StudySet } & Msg>(id ? `/study-sets/${id}` : '/study-sets', json(id ? 'PUT' : 'POST', payload)),
    remove: (id: number) => req<Msg>(`/study-sets/${id}`, json('DELETE')),
    attach: (id: number, wordIds: number[]) => req<Msg>(`/study-sets/${id}/words`, json('POST', { word_ids: wordIds })),
    detach: (id: number, wordId: number) => req<Msg>(`/study-sets/${id}/words/${wordId}`, json('DELETE')),
    reorder: (id: number, ids: number[]) => req<Msg>(`/study-sets/${id}/reorder`, json('POST', { ids })),
  },

  members: {
    list: (params: { q?: string; status?: string; level?: string; joined_from?: string; joined_to?: string; login_from?: string; login_to?: string; inactive7?: boolean; page?: number }) =>
      req<Paged<MemberRow>>(`/users${qs(params)}`),
    get: (id: number) => req<MemberDetail>(`/users/${id}`),
    setStatus: (id: number, status: string, reason?: string) => req<Msg>(`/users/${id}/status`, json('PATCH', { status, reason })),
    resetStudy: (id: number) => req<Msg>(`/users/${id}/reset-study-data`, json('POST')),
    passwordReset: (id: number) => req<Msg>(`/users/${id}/password-reset`, json('POST')),
    assignCourse: (id: number, courseId: number | null) => req<Msg>(`/users/${id}/course`, json('PUT', { course_id: courseId })),
  },

  notices: {
    list: (page = 1) => req<Paged<Notice>>(`/notices${qs({ page })}`),
    get: (id: number) => req<{ notice: Notice }>(`/notices/${id}`),
    save: (id: number | null, payload: Partial<Notice>) => req<{ notice: Notice } & Msg>(id ? `/notices/${id}` : '/notices', json(id ? 'PUT' : 'POST', payload)),
    remove: (id: number) => req<Msg>(`/notices/${id}`, json('DELETE')),
  },

  push: {
    list: (page = 1) => req<Paged<PushMessage> & { driver: string }>(`/push${qs({ page })}`),
    preview: (target: string, target_value?: string) => req<{ recipients: number }>('/push/preview', json('POST', { target, target_value })),
    send: (payload: { title: string; body: string; target: string; target_value?: string; scheduled_at?: string | null }) => req<{ push: PushMessage } & Msg>('/push', json('POST', payload)),
    cancel: (id: number) => req<Msg>(`/push/${id}/cancel`, json('POST')),
  },

  settings: {
    get: () => req<{ settings: Settings; defaults: Settings; courses: { id: number; title: string; level: string | null; status: string }[]; ai_key_configured: boolean }>('/settings'),
    save: (payload: Settings) => req<{ settings: Settings } & Msg>('/settings', json('PUT', payload)),
  },

  stats: (days: number) => req<Stats>(`/stats${qs({ days })}`),
  auditLogs: (page = 1, action?: string) => req<Paged<AuditRow>>(`/audit-logs${qs({ page, action })}`),

  admins: {
    list: () => req<{ data: AdminUser[] }>('/admins'),
    get: (id: number) => req<{ admin: AdminUser }>(`/admins/${id}`),
    save: (id: number | null, payload: { name: string; email: string; password?: string; role: string; status: string }) =>
      req<{ admin: AdminUser } & Msg>(id ? `/admins/${id}` : '/admins', json(id ? 'PUT' : 'POST', payload)),
    remove: (id: number) => req<Msg>(`/admins/${id}`, json('DELETE')),
  },

  // GPT·제미나이 연결(MCP) 주소 — 최고관리자만
  mcpKey: {
    get: () => req<{ key: string | null }>('/mcp-key'),
    create: () => req<{ key: string } & Msg>('/mcp-key', json('POST')),
    remove: () => req<{ key: null } & Msg>('/mcp-key', json('DELETE')),
  },

  // 서버 연동 설정(OpenAI 키·메일 계정 등, 서버에서 암호화 저장) — 최고관리자만
  serverConfig: {
    get: () => req<ServerConfigData>('/server-config'),
    save: (payload: Record<string, string | string[]>) => req<ServerConfigData & Msg>('/server-config', json('PUT', payload)),
    testMail: () => req<Msg>('/server-config/test-mail', json('POST')),
    testAi: () => req<Msg>('/server-config/test-ai', json('POST')),
  },
}

export type ServerConfigItem = { secret: boolean; value: string | null; env: boolean }
export type ServerConfigData = { items: Record<string, ServerConfigItem>; mail_active: boolean }

export function firstError(error: string | null, errors: Record<string, string[]> | null): string {
  if (errors) {
    const first = Object.values(errors)[0]?.[0]
    if (first && !error?.startsWith('필수 칸')) return first
  }
  return error ?? ''
}

export const dt = (v: string | null | undefined, len = 16) => (v ? v.slice(0, len).replace('T', ' ') : '-')

// 상황별 노출(시간대·날씨·계절·공휴일)
export interface ContextGroups { [group: string]: { label: string; items: Record<string, string> } }
export interface ContextInfo {
  groups: ContextGroups
  regions: Record<string, string>
  now: { keys: string[]; labels: string[]; time: string; season: string; holidays: string[]; weather: { region: string; region_name: string; temperature: number; code: number; keys: string[] } | null }
  matching: { id: number; word: string; matched: string[] }[]
  counts: Record<string, number>
  lunar_holidays: { date: string; name: string }[]
}
export const contextApi = {
  get: (region?: string, date?: string) => req<ContextInfo>(`/context${qs({ region, date })}`),
}
