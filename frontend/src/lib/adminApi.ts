// 관리자 API — 교회(ncpcog) frontend/src/lib/adminApi.ts와 같은 req() 방식(admin_token HttpOnly 쿠키).
const API_BASE = '/api/admin'

export interface AdminPaginationMeta {
  current_page: number
  last_page: number
  total: number
  per_page: number
}

// 사이트관리자(role=admin) 메뉴 권한 키 — backend User::MENUS와 같은 값
export const ADMIN_MENU_OPTIONS: { value: string; label: string }[] = [
  { value: 'terms', label: '단어 관리' },
  { value: 'examples', label: '예문 검수' },
  { value: 'decks', label: '단어장 관리' },
  { value: 'members', label: '회원 관리' },
]

export const LANGUAGES: Record<string, string> = { en: '영어', ja: '일본어', zh: '중국어' }
export const DECK_KINDS: Record<string, string> = { grade: '학년', exam: '시험', user: '사용자' }
export const ROLE_LABELS: Record<string, string> = { superadmin: '최고관리자', admin: '관리자', member: '회원' }

export interface AdminUser {
  id: number
  name: string
  email: string
  role: 'superadmin' | 'admin' | 'member'
  allowed_menus: string[] | null
  last_login_at: string | null
  created_at: string
}

export interface TermRow {
  id: number
  language: string
  text: string
  reading: string | null
  part_of_speech: string | null
  level: string | null
  is_active: boolean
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
  is_active: boolean
  meanings: string[]
  examples: { id: number; text: string; translation: string | null; source: string; review_status: 'draft' | 'reviewed' }[]
  mnemonic: string | null
  images: { id: number; url: string; license: string | null }[]
  audios: { id: number; url: string }[]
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

export interface Deck {
  id: number
  language: string
  name: string
  kind: string
  description: string | null
  is_active: boolean
  sort_order: number
  terms_count?: number
}

export interface DeckTerm {
  id: number
  text: string
  meanings: string[]
}

export interface ImportResult {
  created: number
  updated: number
  skipped: number
  errors: string[]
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

  dashboard: () =>
    req<{ term_counts: Record<string, number>; draft_examples: number; decks: number; members: number }>('/dashboard'),

  terms: {
    list: (params: { language?: string; level?: string; q?: string; page?: number }) =>
      req<{ data: TermRow[]; meta: AdminPaginationMeta; levels: string[] }>(`/terms${qs(params)}`),
    get: (id: number) => req<{ term: TermDetail }>(`/terms/${id}`),
    // 파일이 있어 FormData — 수정은 라라벨 관례대로 POST + _method=PUT
    save: (id: number | null, form: FormData) => {
      if (id) form.append('_method', 'PUT')
      return req<{ term: TermDetail; message: string }>(id ? `/terms/${id}` : '/terms', { method: 'POST', body: form })
    },
    remove: (id: number) => req<{ message: string }>(`/terms/${id}`, json('DELETE')),
    import: (form: FormData) => req<{ result: ImportResult }>('/terms/import', { method: 'POST', body: form }),
  },

  examples: {
    list: (status: string, page = 1) => req<{ data: ExampleRow[]; meta: AdminPaginationMeta }>(`/examples${qs({ status, page })}`),
    approve: (id: number) => req<{ message: string }>(`/examples/${id}/approve`, json('POST')),
  },

  decks: {
    list: () => req<{ data: Deck[] }>('/decks'),
    get: (id: number, q?: string) => req<{ deck: Deck; terms: DeckTerm[]; candidates: DeckTerm[] }>(`/decks/${id}${qs({ q })}`),
    save: (id: number | null, payload: Partial<Deck>) =>
      req<{ deck: Deck; message: string }>(id ? `/decks/${id}` : '/decks', json(id ? 'PUT' : 'POST', payload)),
    remove: (id: number) => req<{ message: string }>(`/decks/${id}`, json('DELETE')),
    attach: (id: number, termId: number) => req<{ message: string }>(`/decks/${id}/terms`, json('POST', { term_id: termId })),
    detach: (id: number, termId: number) => req<{ message: string }>(`/decks/${id}/terms/${termId}`, json('DELETE')),
  },

  members: {
    list: (params: { q?: string; page?: number }) =>
      req<{ data: Pick<AdminUser, 'id' | 'name' | 'email' | 'created_at' | 'last_login_at'>[]; meta: AdminPaginationMeta }>(`/members${qs(params)}`),
  },

  admins: {
    list: () => req<{ data: AdminUser[] }>('/admins'),
    get: (id: number) => req<{ admin: AdminUser }>(`/admins/${id}`),
    save: (id: number | null, payload: { name: string; email: string; password?: string; role: string; allowed_menus: string[] }) =>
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
