'use client'

import { Suspense, useCallback, useEffect, useState } from 'react'
import Link from 'next/link'
import { useRouter, useSearchParams } from 'next/navigation'
import { adminApi, firstError, LANGUAGES, SET_STATUSES, TERM_STATUSES, type Course, type SetTerm } from '@/lib/adminApi'
import { useAdminUser } from '@/components/admin/AdminAuthGuard'
import { canWrite } from '@/lib/permissions'
import s from '@/styles/admin.module.css'

function SetEditor() {
  const router = useRouter()
  const writable = canWrite(useAdminUser(), 'content')
  const params = useSearchParams()
  const id = Number(params.get('id')) || null
  const [form, setForm] = useState({ course_id: params.get('course_id') ?? '', language: params.get('language') ?? 'en', name: '', description: '', status: 'draft', sort_order: 0 })
  const [courses, setCourses] = useState<Course[]>([])
  const [terms, setTerms] = useState<SetTerm[]>([])
  const [candidates, setCandidates] = useState<SetTerm[]>([])
  const [q, setQ] = useState('')
  const [searched, setSearched] = useState('')
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [loaded, setLoaded] = useState(!id)

  const load = useCallback(async (search = '') => {
    if (!id) return
    const { data, error: e } = await adminApi.studySets.get(id, search)
    setLoaded(true)
    if (!data) return setError(e ?? '')
    const x = data.study_set
    setForm({ course_id: x.course_id ? String(x.course_id) : '', language: x.language, name: x.name, description: x.description ?? '', status: x.status, sort_order: x.sort_order })
    setTerms(data.terms)
    setCandidates(data.candidates)
    setSearched(search)
  }, [id])

  useEffect(() => { load() }, [load])
  useEffect(() => { adminApi.courses.list().then(({ data }) => setCourses(data?.data ?? [])) }, [])

  async function save(e: React.FormEvent) {
    e.preventDefault()
    setError('')
    const payload = { ...form, course_id: form.course_id ? Number(form.course_id) : null }
    const { data, error: apiError, errors } = await adminApi.studySets.save(id, payload)
    if (!data) return setError(firstError(apiError, errors))
    setMessage(data.message)
    if (!id) router.replace(`/admin/study-sets/edit?id=${data.study_set.id}`)
  }

  async function act(fn: () => Promise<{ error: string | null }>) {
    const { error: e } = await fn()
    if (e) return setError(e)
    load(searched)
  }

  async function remove() {
    if (!id || !window.confirm('학습세트를 지울까요? 단어는 남습니다.')) return
    const { error: e } = await adminApi.studySets.remove(id)
    if (e) return setError(e)
    router.replace('/admin/study-sets')
  }

  if (!loaded) return <p className={s.muted}>불러오는 중...</p>
  const locked = !!id && terms.length > 0

  return (
    <div>
      <div className={s.head}><h1 className={s.title}>{id ? '학습세트 수정' : '학습세트 추가'}</h1><Link href="/admin/study-sets" className={s.btnGhost}>목록</Link></div>
      {message && <p className={s.ok}>{message}</p>}
      {error && <p className={s.error} role="alert">{error}</p>}
      <form className={s.card} onSubmit={save}>
        <div className={s.row}>
          <div className={s.field}><label className={s.label} htmlFor="name">세트명</label><input id="name" className={s.input} value={form.name} required maxLength={120} placeholder="1주차 · 기본 인사" onChange={(e) => setForm({ ...form, name: e.target.value })} /></div>
          <div className={s.field}><label className={s.label} htmlFor="course">과정</label>
            <select id="course" className={s.input} value={form.course_id} onChange={(e) => setForm({ ...form, course_id: e.target.value })}>
              <option value="">단독(과정 없음)</option>
              {courses.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
            </select></div>
          <div className={s.field}><label className={s.label} htmlFor="language">언어</label>
            <select id="language" className={s.input} value={form.language} disabled={locked} onChange={(e) => setForm({ ...form, language: e.target.value })}>{Object.entries(LANGUAGES).map(([c, n]) => <option key={c} value={c}>{n}</option>)}</select></div>
          <div className={s.field}><label className={s.label} htmlFor="status">공개상태</label>
            <select id="status" className={s.input} value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value })}>{Object.entries(SET_STATUSES).map(([c, n]) => <option key={c} value={c}>{n}</option>)}</select></div>
          <div className={s.field}><label className={s.label} htmlFor="order">순서</label><input id="order" type="number" min={0} className={s.input} value={form.sort_order} onChange={(e) => setForm({ ...form, sort_order: Number(e.target.value) })} /></div>
        </div>
        <div className={s.field}><label className={s.label} htmlFor="desc">설명</label><textarea id="desc" className={s.input} rows={2} value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} /></div>
        {writable && <div className={s.actions}><button className={s.btn}>저장</button>{id && <button type="button" className={s.btnDanger} onClick={remove}>세트 지우기</button>}</div>}
      </form>

      {id && (
        <section className={s.card}>
          <h2 className={s.cardTitle}>단어 ({terms.length}개)</h2>
          {writable && (
            <form className={s.filters} onSubmit={(e) => { e.preventDefault(); load(q.trim()) }}>
              <input className={s.inputAuto} value={q} onChange={(e) => setQ(e.target.value)} placeholder="넣을 단어 검색" aria-label="넣을 단어 검색" />
              <button className={s.btnGhost}>찾기</button>
            </form>
          )}
          {searched && (candidates.length ? candidates.map((t) => (
            <div key={t.id} className={s.actions} style={{ marginBottom: '0.4rem' }}>
              <b>{t.text}</b><span className={s.muted}>{t.meanings.join(', ')} · {TERM_STATUSES[t.status]}</span>
              <button type="button" className={`${s.btnGhost} ${s.btnSm}`} onClick={() => act(() => adminApi.studySets.attach(id, t.id))}>넣기</button>
            </div>
          )) : <p className={s.muted}>찾는 단어가 없거나 이미 들어 있습니다.</p>)}
          <div className={s.tableWrap} style={{ marginTop: '1rem' }}>
            <table className={s.table}>
              <thead><tr><th>#</th><th>단어</th><th>뜻</th><th>상태</th><th /></tr></thead>
              <tbody>
                {terms.map((t, i) => (
                  <tr key={t.id}>
                    <td className={s.num}>{i + 1}</td>
                    <td><Link href={`/admin/terms/edit?id=${t.id}`} className={s.link}>{t.text}</Link></td>
                    <td>{t.meanings.join(', ')}</td>
                    <td>{TERM_STATUSES[t.status]}</td>
                    <td>{writable && <button type="button" className={`${s.btnDanger} ${s.btnSm}`} onClick={() => act(() => adminApi.studySets.detach(id, t.id))}>빼기</button>}</td>
                  </tr>
                ))}
                {terms.length === 0 && <tr><td colSpan={5}>아직 단어가 없습니다. 위에서 찾아 넣거나 CSV 가져오기에서 이 세트를 고르세요.</td></tr>}
              </tbody>
            </table>
          </div>
          <p className={s.muted}>앱에는 이 세트의 단어 중 &quot;게시&quot; 상태인 것만 나갑니다.</p>
        </section>
      )}
    </div>
  )
}

export default function StudySetEditPage() {
  return <Suspense fallback={null}><SetEditor /></Suspense>
}
