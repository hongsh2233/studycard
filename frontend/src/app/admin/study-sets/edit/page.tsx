'use client'

import { Suspense, useCallback, useEffect, useState } from 'react'
import Link from 'next/link'
import { useRouter, useSearchParams } from 'next/navigation'
import { ArrowDown, ArrowUp, GripVertical } from 'lucide-react'
import { adminApi, CEFR, firstError, OPEN_STATUSES, WORD_STATUSES, type Category, type Course, type SetWord } from '@/lib/adminApi'
import { useAdminUser } from '@/components/admin/AdminAuthGuard'
import { canWrite } from '@/lib/permissions'
import StatusBadge from '@/components/admin/StatusBadge'
import { useConfirm } from '@/components/admin/ConfirmDialog'
import { useDragOrder } from '@/components/admin/useDragOrder'
import s from '@/styles/admin.module.css'

// 설계서 20.1 — 학습세트. 단어 순서는 드래그 앤 드롭(↑↓ 버튼도).
function SetEditor() {
  const router = useRouter()
  const writable = canWrite(useAdminUser(), 'content')
  const params = useSearchParams()
  const id = Number(params.get('id')) || null
  const [form, setForm] = useState({ course_id: params.get('course_id') ?? '', title: '', description: '', level: '', category_id: '', status: 'draft', sequence: 0 })
  const [courses, setCourses] = useState<Course[]>([])
  const [categories, setCategories] = useState<Category[]>([])
  const [words, setWords] = useState<SetWord[]>([])
  const [orderDirty, setOrderDirty] = useState(false)
  const [candidates, setCandidates] = useState<SetWord[]>([])
  const [picked, setPicked] = useState<number[]>([])
  const [q, setQ] = useState('')
  const [searched, setSearched] = useState('')
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [loaded, setLoaded] = useState(!id)
  const [dialog, confirm] = useConfirm()
  const drag = useDragOrder(words, (v) => { setWords(v); setOrderDirty(true) })

  const load = useCallback(async (search = '') => {
    if (!id) return
    const { data, error: e } = await adminApi.studySets.get(id, search)
    setLoaded(true)
    if (!data) return setError(e ?? '')
    const x = data.study_set
    setForm({ course_id: x.course_id ? String(x.course_id) : '', title: x.title, description: x.description ?? '', level: x.level ?? '', category_id: x.category_id ? String(x.category_id) : '', status: x.status, sequence: x.sequence })
    setWords(data.words)
    setOrderDirty(false)
    setCandidates(data.candidates)
    setPicked([])
    setSearched(search)
  }, [id])

  useEffect(() => { load() }, [load])
  useEffect(() => {
    adminApi.courses.list().then(({ data }) => setCourses(data?.data ?? []))
    adminApi.categories.list().then(({ data }) => setCategories(data?.data ?? []))
  }, [])

  async function save(e: React.FormEvent) {
    e.preventDefault()
    setError('')
    const payload = { ...form, course_id: form.course_id ? Number(form.course_id) : null, category_id: form.category_id ? Number(form.category_id) : null, level: form.level || null }
    const { data, error: apiError, errors } = await adminApi.studySets.save(id, payload)
    if (!data) return setError(firstError(apiError, errors))
    setMessage(data.message)
    if (!id) router.replace(`/admin/study-sets/edit?id=${data.study_set.id}`)
  }

  async function act(fn: () => Promise<{ data: { message: string } | null; error: string | null }>) {
    const { data, error: e } = await fn()
    if (!data) return setError(e ?? '')
    setMessage(data.message)
    load(searched)
  }

  async function remove() {
    if (!id || !(await confirm({ title: '학습세트 삭제', message: `“${form.title}” 세트를 지웁니다. 단어는 남습니다.`, confirmLabel: '삭제', danger: true }))) return
    const { error: e } = await adminApi.studySets.remove(id)
    if (e) return setError(e)
    router.replace('/admin/study-sets')
  }

  if (!loaded) return <p className={s.muted}>불러오는 중...</p>
  const published = words.filter((w) => w.status === 'published').length

  return (
    <div>
      {dialog}
      <div className={s.head}><h1 className={s.title}>{id ? '학습세트 편집' : '학습세트 추가'}</h1><Link href="/admin/study-sets" className={s.btnGhost}>목록</Link></div>
      {message && <p className={s.ok} role="status">{message}</p>}
      {error && <p className={s.error} role="alert">{error}</p>}
      <form className={s.card} onSubmit={save}>
        <div className={s.row}>
          <div className={s.field}><label className={s.label} htmlFor="title">제목<span className={s.req}>*</span></label><input id="title" className={s.input} value={form.title} required maxLength={120} placeholder="1주차 · 기본 인사" onChange={(e) => setForm({ ...form, title: e.target.value })} /></div>
          <div className={s.field}><label className={s.label} htmlFor="course">과정</label>
            <select id="course" className={s.input} value={form.course_id} onChange={(e) => setForm({ ...form, course_id: e.target.value })}>
              <option value="">단독(과정 없음)</option>{courses.map((c) => <option key={c.id} value={c.id}>{c.title}</option>)}
            </select></div>
          <div className={s.field}><label className={s.label} htmlFor="level">난이도</label>
            <select id="level" className={s.input} value={form.level} onChange={(e) => setForm({ ...form, level: e.target.value })}><option value="">-</option>{CEFR.map((c) => <option key={c} value={c}>{c}</option>)}</select></div>
          <div className={s.field}><label className={s.label} htmlFor="cat">카테고리</label>
            <select id="cat" className={s.input} value={form.category_id} onChange={(e) => setForm({ ...form, category_id: e.target.value })}><option value="">-</option>{categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></div>
          <div className={s.field}><label className={s.label} htmlFor="status">게시 상태</label>
            <select id="status" className={s.input} value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value })}>{Object.entries(OPEN_STATUSES).map(([c, n]) => <option key={c} value={c}>{n}</option>)}</select></div>
        </div>
        <div className={s.field}><label className={s.label} htmlFor="desc">설명</label><textarea id="desc" className={s.input} rows={2} value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} /></div>
        {writable && <div className={s.actions}><button className={s.btn}>저장</button>{id && <button type="button" className={s.btnDanger} onClick={remove}>세트 삭제</button>}</div>}
      </form>

      {id && (
        <section className={s.card}>
          <div className={s.head} style={{ marginBottom: 12 }}>
            <h2 className={s.cardTitle} style={{ margin: 0 }}>단어 {words.length}개 <span className={s.muted}>(게시 {published}개만 앱에 노출)</span></h2>
            {writable && orderDirty && <button type="button" className={s.btn} onClick={() => act(() => adminApi.studySets.reorder(id, words.map((w) => w.id)))}>순서 저장</button>}
          </div>
          {writable && (
            <form className={s.filters} onSubmit={(e) => { e.preventDefault(); load(q.trim()) }}>
              <input className={s.inputAuto} style={{ minWidth: '16rem' }} value={q} onChange={(e) => setQ(e.target.value)} placeholder="넣을 단어 검색(단어·뜻)" aria-label="넣을 단어 검색" />
              <button className={s.btnGhost}>찾기</button>
              {picked.length > 0 && <button type="button" className={s.btn} onClick={() => act(() => adminApi.studySets.attach(id, picked))}>{picked.length}개 넣기</button>}
            </form>
          )}
          {searched && (
            <div className={s.tableWrap} style={{ maxHeight: 260, marginBottom: 16 }}>
              <table className={s.table}><tbody>
                {candidates.map((w) => (
                  <tr key={w.id}>
                    <td style={{ width: 32 }}><input type="checkbox" aria-label={`${w.word} 고르기`} checked={picked.includes(w.id)} onChange={(e) => setPicked(e.target.checked ? [...picked, w.id] : picked.filter((x) => x !== w.id))} /></td>
                    <td><b>{w.word}</b> <span className={s.muted}>{w.part_of_speech}</span></td><td>{w.meaning_ko}</td><td>{w.level}</td>
                    <td><StatusBadge status={w.status} label={WORD_STATUSES[w.status]} /></td>
                  </tr>
                ))}
                {candidates.length === 0 && <tr><td>찾는 단어가 없거나 이미 들어 있습니다.</td></tr>}
              </tbody></table>
            </div>
          )}
          <div className={s.tableWrap}>
            <table className={s.table}>
              <thead><tr><th style={{ width: 40 }} aria-label="끌어서 순서 바꾸기" /><th className={s.num}>#</th><th>단어</th><th>뜻</th><th>레벨</th><th>상태</th><th /></tr></thead>
              <tbody>
                {words.map((w, i) => (
                  <tr key={w.id} {...(writable ? drag.rowProps(w.id) : {})} className={drag.overId === w.id ? s.dragOver : undefined}>
                    <td className={s.drag}><GripVertical size={16} aria-hidden /></td>
                    <td className={s.num}>{i + 1}</td>
                    <td><Link href={`/admin/words/edit?id=${w.id}`} className={s.link}>{w.word}</Link></td>
                    <td>{w.meaning_ko}</td><td>{w.level}</td>
                    <td><StatusBadge status={w.status} label={WORD_STATUSES[w.status]} /></td>
                    <td>{writable && <div className={s.actions} style={{ flexWrap: 'nowrap' }}>
                      <button type="button" className={`${s.btnGhost} ${s.btnSm}`} aria-label={`${w.word} 위로`} onClick={() => drag.move(w.id, -1)}><ArrowUp size={14} /></button>
                      <button type="button" className={`${s.btnGhost} ${s.btnSm}`} aria-label={`${w.word} 아래로`} onClick={() => drag.move(w.id, 1)}><ArrowDown size={14} /></button>
                      <button type="button" className={`${s.btnDanger} ${s.btnSm}`} onClick={() => act(() => adminApi.studySets.detach(id, w.id))}>빼기</button>
                    </div>}</td>
                  </tr>
                ))}
                {words.length === 0 && <tr><td colSpan={7}>아직 단어가 없습니다. 위에서 찾아 넣거나 CSV 등록·AI 대량생성에서 이 세트를 고르세요.</td></tr>}
              </tbody>
            </table>
          </div>
        </section>
      )}
    </div>
  )
}

export default function StudySetEditPage() {
  return <Suspense fallback={null}><SetEditor /></Suspense>
}
