// 관리자 API — 교회(ncpcog) frontend/src/lib/adminApi.ts와 같은 req() 방식(admin_token HttpOnly 쿠키).
const API_BASE = '/api/admin'

export interface AdminPaginationMeta {
  current_page: number
  last_page: number
  total: number
  per_page: number
}

export const LANGUAGES: Record<string, string> = { en: '영어', ja: '일본어', zh: '중국어' }
export const TERM_STATUSES: Record<string, string> = { draft: '임시저장', review: '검수대기', published: '게시', hidden: '숨김', failed: '오류' }
export const SET_STATUSES: Record<string, string> = { draft: '임시저장', published: '게시', hidden: '숨김' }
export const CEFR = ['A1', 'A2', 'B1', 'B2', 'C1', 'C2']
export const ADMIN_ROLES: Record<string, string> = { superadmin: '최고관리자', content_admin: '콘텐츠 관리자', member_admin: '회원 관리자', viewer: '조회 전용' }
export const ROLE_LABELS: Record<string, string> = { ...ADMIN_ROLES, member: '회원' }
export const MEMBER_STATUSES: Record<string, string> = { active: '정상', suspended: '정지', withdrawn: '탈퇴' }

export type Area = 'content' | 'members' | 'stats' | 'audit' | 'admins' | 'settings'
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
  permissions: Record<Area, Permission>
}

export interface TermRow {
  id: number
  language: string
  text: string
  reading: string | null
  part_of_speech: string | null
  level: string | null
  category: string | null
  status: string
  meanings: string[]
  examples_count: number
  images_count: number
  audios_count: number
}

export interface TermDetail {
  id: number
  language: string
  text: string
  reading: string | null
  part_of_speech: string | null
  level: string | null
  category: string | null
  definition: string | null
  status: string
  source: string
  meanings: string[]
  examples: { id: number; text: string; translation: string | null; source: string; review_status: 'draft' | 'reviewed' }[]
  mnemonic: string | null
  images: { id: number; url: string; license: string | null }[]
  audios: { id: number; url: string; accent: string | null }[]
}

export interface ExampleRow {
  id: number
  text: string
  translation: string | null
  source: 'self' | 'ai_draft'
  review_status: 'draft' | 'reviewed'
  reviewed_at: string | null
  term: { id: number; text: string; language: string } | null
  reviewer: { id: number; name: string } | null
}

export interface Course {
  id: number
  language: string
  name: string
  description: string | null
  target_level: string | null
  status: string
  sort_order: number
  study_sets_count?: number
}

export interface StudySet {
  id: number
  course_id: number | null
  language: string
  name: string
  description: string | null
  status: string
  sort_order: number
  terms_count?: number
  course?: { id: number; name: string } | null
}

export interface SetTerm {
  id: number
  text: string
  status: string
  meanings: string[]
}

export interface ImportResult {
  created: number
  updated: number
  skipped: number
  errors: string[]
}

export interface MemberRow {
  id: number
  nickname: string | null
  email: string
  status: string
  created_at: string
  last_login_at: string | null
  activity: number
}

export interface MemberDetail {
  member: MemberRow & { suspended_reason: string | null; terms_version: string | null; terms_agreed_at: string | null }
  learning: { total_events: number; terms_viewed: number; words_tracked: number; mastered: number; quiz_correct: number; quiz_total: number }
  recent: { day: string; events: number }[]
}

export interface Stats {
  days: number
  totals: { events: number; active_members: number; term_views: number; example_views: number }
  top_terms: { id: number; text: string; language: string; views: number; members: number }[]
  top_examples: { id: number; text: string; term: string; views: number }[]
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
  members: number
  new_today: number
  dau: number
  review_queue: number
  term_counts: Record<string, number>
  warnings: { level: 'error' | 'warn'; text: string }[]
  recent_activity: Pick<AuditRow, 'actor' | 'action' | 'target_type' | 'target_id' | 'created_at'>[]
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

function qs(params: Record<string, string | number | undefined | null>): string {
  const q = new URLSearchParams()
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== null && v !== '') q.set(k, String(v))
  })
  const s = q.toString()
  return s ? `?${s}` : ''
}

export const adminApi = {
  auth: {
    login: (email: string, password: string) => req<{ user: AdminUser }>('/auth/login', json('POST', { email, password })),
    me: () => req<{ user: AdminUser | null }>('/auth/me'),
    logout: () => req<{ message: string }>('/auth/logout', json('POST')),
    changePassword: (payload: { current_password: string; password: string; password_confirmation: string }) =>
      req<{ message: string }>('/auth/password', json('PUT', payload)),
  },

  dashboard: () => req<Dashboard>('/dashboard'),

  terms: {
    list: (params: { language?: string; level?: string; category?: string; status?: string; q?: string; page?: number }) =>
      req<{ data: TermRow[]; meta: AdminPaginationMeta; levels: string[]; categories: string[]; status_counts: Record<string, number> }>(`/terms${qs(params)}`),
    get: (id: number) => req<{ term: TermDetail }>(`/terms/${id}`),
    // 파일이 있어 FormData — 수정은 라라벨 관례대로 POST + _method=PUT
    save: (id: number | null, form: FormData) => {
      if (id) form.append('_method', 'PUT')
      return req<{ term: TermDetail; message: string }>(id ? `/terms/${id}` : '/terms', { method: 'POST', body: form })
    },
    remove: (id: number) => req<{ message: string }>(`/terms/${id}`, json('DELETE')),
    bulkStatus: (ids: number[], status: string) => req<{ message: string }>('/terms/bulk-status', json('POST', { ids, status })),
    import: (form: FormData) => req<{ result: ImportResult }>('/terms/import', { method: 'POST', body: form }),
  },

  examples: {
    list: (status: string, page = 1) => req<{ data: ExampleRow[]; meta: AdminPaginationMeta }>(`/examples${qs({ status, page })}`),
    approve: (id: number) => req<{ message: string }>(`/examples/${id}/approve`, json('POST')),
  },

  courses: {
    list: () => req<{ data: Course[] }>('/courses'),
    get: (id: number) => req<{ course: Course; study_sets: StudySet[] }>(`/courses/${id}`),
    save: (id: number | null, payload: Partial<Course>) =>
      req<{ course: Course; message: string }>(id ? `/courses/${id}` : '/courses', json(id ? 'PUT' : 'POST', payload)),
    remove: (id: number) => req<{ message: string }>(`/courses/${id}`, json('DELETE')),
  },

  studySets: {
    list: (courseId?: number) => req<{ data: StudySet[] }>(`/study-sets${qs({ course_id: courseId })}`),
    get: (id: number, q?: string) => req<{ study_set: StudySet; terms: SetTerm[]; candidates: SetTerm[] }>(`/study-sets/${id}${qs({ q })}`),
    save: (id: number | null, payload: Partial<StudySet>) =>
      req<{ study_set: StudySet; message: string }>(id ? `/study-sets/${id}` : '/study-sets', json(id ? 'PUT' : 'POST', payload)),
    remove: (id: number) => req<{ message: string }>(`/study-sets/${id}`, json('DELETE')),
    attach: (id: number, termId: number) => req<{ message: string }>(`/study-sets/${id}/terms`, json('POST', { term_id: termId })),
    detach: (id: number, termId: number) => req<{ message: string }>(`/study-sets/${id}/terms/${termId}`, json('DELETE')),
  },

  members: {
    list: (params: { q?: string; status?: string; inactive7?: number; page?: number }) =>
      req<{ data: MemberRow[]; meta: AdminPaginationMeta }>(`/members${qs(params)}`),
    get: (id: number) => req<MemberDetail>(`/members/${id}`),
    setStatus: (id: number, status: string, reason?: string) => req<{ message: string }>(`/members/${id}/status`, json('PUT', { status, reason })),
  },

  stats: (days: number) => req<Stats>(`/stats${qs({ days })}`),
  auditLogs: (page = 1, action?: string) => req<{ data: AuditRow[]; meta: AdminPaginationMeta }>(`/audit-logs${qs({ page, action })}`),

  admins: {
    list: () => req<{ data: AdminUser[] }>('/admins'),
    get: (id: number) => req<{ admin: AdminUser }>(`/admins/${id}`),
    save: (id: number | null, payload: { name: string; email: string; password?: string; role: string; status: string }) =>
      req<{ admin: AdminUser; message: string }>(id ? `/admins/${id}` : '/admins', json(id ? 'PUT' : 'POST', payload)),
    remove: (id: number) => req<{ message: string }>(`/admins/${id}`, json('DELETE')),
  },
}

export function firstError(error: string | null, errors: Record<string, string[]> | null): string {
  if (errors) {
    const first = Object.values(errors)[0]?.[0]
    if (first) return first
  }
  return error ?? ''
}
