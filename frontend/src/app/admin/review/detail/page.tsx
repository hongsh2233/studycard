'use client'

import { Suspense, useEffect, useState } from 'react'
import Link from 'next/link'
import { useRouter, useSearchParams } from 'next/navigation'
import { RefreshCw } from 'lucide-react'
import { adminApi, CEFR, dt, firstError, WORD_SOURCES, WORD_STATUSES, type Category, type WordDetail } from '@/lib/adminApi'
import { useAdminUser, useRefreshBadges } from '@/components/admin/AdminAuthGuard'
import { canPublish, canWrite } from '@/lib/permissions'
import StatusBadge from '@/components/admin/StatusBadge'
import { useConfirm } from '@/components/admin/ConfirmDialog'
import s from '@/styles/admin.module.css'

type Values = { part_of_speech: string; meaning_ko: string; definition_en: string; example_en: string; example_ko: string; level: string; category_id: string; synonyms: string; antonyms: string; image_prompt: string }
const FIELDS: [keyof Values, string, boolean][] = [
  ['part_of_speech', '품사', true], ['meaning_ko', '한국어 뜻', true], ['definition_en', '영영 정의', true], ['example_en', '영문 예문', true],
  ['example_ko', '예문 해석', true], ['level', 'CEFR', true], ['category_id', '카테고리', true], ['synonyms', '유의어', false], ['antonyms', '반의어', false], ['image_prompt', '이미지 프롬프트', false],
]

// 설계서 19장 — 검수화면 2-column: 좌 원본/입력값, 우 AI 생성/수정값. 행동: 승인 · 수정 후 승인 · 반려 · 재생성
function ReviewDetail() {
  const router = useRouter()
  const refreshBadges = useRefreshBadges()
  const id = Number(useSearchParams().get('id'))
  const me = useAdminUser()
  const writable = canWrite(me, 'content')
  const publishable = canPublish(me)
  const [word, setWord] = useState<WordDetail | null>(null)
  const [categories, setCategories] = useState<Category[]>([])
  const [initial, setInitial] = useState<Values | null>(null)
  const [values, setValues] = useState<Values | null>(null)
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  const [busy, setBusy] = useState('')
  const [dialog, confirm] = useConfirm()

  function apply(w: WordDetail) {
    setWord(w)
    const src = w.ai_draft ?? {}
    const pick = (k: keyof Values) => {
      if (k === 'category_id') return w.category_id ? String(w.category_id) : ''
      const ai = (src as Record<string, unknown>)[k]
      const own = (w as unknown as Record<string, unknown>)[k]
      const v = ai ?? own
      return Array.isArray(v) ? v.join(', ') : (v as string | null) ?? ''
    }
    const v = Object.fromEntries(FIELDS.map(([k]) => [k, pick(k)])) as Values
    setInitial(v)
    setValues(v)
  }

  useEffect(() => {
    adminApi.categories.list().then(({ data }) => setCategories(data?.data ?? []))
    adminApi.words.get(id).then(({ data, error: e }) => (data ? apply(data.word) : setError(e ?? '')))
  }, [id])

  const edited = !!values && !!initial && FIELDS.some(([k]) => values[k] !== initial[k])
  const list = (v: string) => v.split(/[,;]/).map((x) => x.trim()).filter(Boolean)

  async function approve() {
    if (!values || !word) return
    const ok = await confirm({ title: edited ? '수정 후 승인' : '승인', message: <>“{word.word}”을(를) 승인하고 <b>게시</b>합니다. 사용자 앱에 바로 노출됩니다.</>, confirmLabel: edited ? '수정 후 승인' : '승인' })
    if (!ok) return
    setBusy('approve')
    setError('')
    // 승인: 오른쪽(AI 생성값) 그대로 → 서버가 ai_draft를 반영 / 수정 후 승인: 고친 오른쪽 값을 보낸다(카테고리 선택 포함)
    const payload = { ...values, synonyms: list(values.synonyms), antonyms: list(values.antonyms), category_id: values.category_id ? Number(values.category_id) : null }
    const { data, error: apiError, errors } = await adminApi.review.approve(word.id, edited ? payload : undefined)
    setBusy('')
    if (!data) return setError(firstError(apiError, errors))
    refreshBadges()
    setMessage(data.message)
    setWord(data.word)
  }

  async function reject() {
    if (!word) return
    const r = await confirm({ title: '반려', message: '단어를 임시저장으로 돌려보냅니다. 사유는 단어 편집 화면에 표시됩니다.', confirmLabel: '반려', danger: true, reasonLabel: '반려 사유', reasonRequired: true })
    if (!r) return
    const { data, error: e } = await adminApi.review.reject(word.id, r.reason)
    if (!data) return setError(e ?? '')
    refreshBadges()
    router.replace('/admin/review')
  }

  async function regenerate() {
    if (!word) return
    if (edited && !(await confirm({ title: '재생성', message: '오른쪽에서 고친 내용이 새 AI 생성값으로 바뀝니다.', confirmLabel: '재생성' }))) return
    setBusy('regen')
    setError('')
    const { data, error: e } = await adminApi.review.regenerate(word.id)
    setBusy('')
    if (!data) return setError(e ?? '')
    setMessage(data.message)
    apply(data.word)
  }

  if (!word || !values) return error ? <p className={s.error}>{error}</p> : <p className={s.muted}>불러오는 중...</p>
  const original = (k: keyof Values) => {
    if (k === 'category_id') return word.category ?? ''
    const v = (word as unknown as Record<string, unknown>)[k]
    return Array.isArray(v) ? v.join(', ') : (v as string | null) ?? ''
  }
  const isReview = word.status === 'review'

  return (
    <div>
      {dialog}
      <div className={s.head}>
        <h1 className={s.title}>검수 · {word.word} <span className={s.muted}>{word.part_of_speech}</span></h1>
        <div className={s.actions}>
          <StatusBadge status={word.status} label={WORD_STATUSES[word.status]} />
          <Link href={`/admin/words/edit?id=${word.id}`} className={s.btnGhost}>단어 편집</Link>
          <Link href="/admin/review" className={s.btnGhost}>검수대기 목록</Link>
        </div>
      </div>
      <p className={s.desc}>등록 경로 {WORD_SOURCES[word.source] ?? word.source} · 검수요청 {dt(word.review_requested_at)}{word.ai_draft ? ' · 오른쪽은 AI 생성값입니다. 고치면 “수정 후 승인”이 됩니다.' : ' · 오른쪽에서 고치면 “수정 후 승인”이 됩니다.'}</p>
      {message && <p className={s.ok} role="status">{message}</p>}
      {error && <p className={s.error} role="alert">{error}</p>}

      <div className={s.compare} role="table" aria-label="원본과 AI 생성값 비교">
        <div className={s.compareHead} role="columnheader">항목</div>
        <div className={s.compareHead} role="columnheader">원본 / 입력값</div>
        <div className={s.compareHead} role="columnheader">{word.ai_draft ? 'AI 생성 / 수정값' : '수정값'}</div>
        {FIELDS.map(([k, name, required]) => {
          const changed = values[k] !== initial?.[k]
          const inputId = `v-${k}`
          return [
            <div key={`${k}-l`} role="rowheader"><label htmlFor={inputId}><b>{name}</b>{required && <span className={s.req}>*</span>}</label></div>,
            <div key={`${k}-o`} className={s.muted} style={{ color: original(k) ? 'var(--text)' : undefined }}>{original(k) || '(비어 있음)'}</div>,
            <div key={`${k}-v`} className={changed ? s.diff : undefined}>
              {k === 'level' ? (
                <select id={inputId} className={s.input} value={values.level} disabled={!isReview || !writable} onChange={(e) => setValues({ ...values, level: e.target.value })}>
                  <option value="">선택</option>{CEFR.map((c) => <option key={c} value={c}>{c}</option>)}
                </select>
              ) : k === 'category_id' ? (
                <select id={inputId} className={values.category_id ? s.input : s.inputBad} value={values.category_id} disabled={!isReview || !writable} onChange={(e) => setValues({ ...values, category_id: e.target.value })}>
                  <option value="">카테고리 선택</option>{categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                </select>
              ) : (
                <textarea id={inputId} className={s.input} rows={['definition_en', 'example_en', 'example_ko', 'image_prompt'].includes(k) ? 2 : 1} value={values[k]} disabled={!isReview || !writable}
                  onChange={(e) => setValues({ ...values, [k]: e.target.value })} />
              )}
            </div>,
          ]
        })}
      </div>

      {isReview && writable && (
        <div className={s.actions} style={{ marginTop: 20 }}>
          {publishable
            ? <button type="button" className={s.btn} onClick={approve} disabled={!!busy}>{busy === 'approve' ? '처리 중...' : edited ? '수정 후 승인' : '승인'}</button>
            : <span className={s.muted}>게시 권한이 없어 승인할 수 없습니다(서비스 설정 “콘텐츠 관리자 게시 허용”).</span>}
          <button type="button" className={s.btnDanger} onClick={reject} disabled={!!busy}>반려</button>
          <button type="button" className={s.btnGhost} onClick={regenerate} disabled={!!busy}><RefreshCw size={15} aria-hidden />{busy === 'regen' ? 'AI 생성 중...' : '재생성'}</button>
          {edited && <button type="button" className={s.btnGhost} onClick={() => initial && setValues(initial)}>고친 내용 되돌리기</button>}
        </div>
      )}
      {!isReview && <p className={s.note} style={{ marginTop: 20 }}>검수대기 상태가 아닙니다. 내용은 <Link href={`/admin/words/edit?id=${word.id}`} className={s.link}>단어 편집</Link>에서 고치세요.</p>}
    </div>
  )
}

export default function ReviewDetailPage() {
  return <Suspense fallback={null}><ReviewDetail /></Suspense>
}
