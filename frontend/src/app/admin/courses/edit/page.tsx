'use client'

import { Suspense, useEffect, useState } from 'react'
import Link from 'next/link'
import { useRouter, useSearchParams } from 'next/navigation'
import { ArrowDown, ArrowUp, GripVertical } from 'lucide-react'
import { adminApi, CEFR, firstError, OPEN_STATUSES, type Course, type StudySet } from '@/lib/adminApi'
import { useAdminUser } from '@/components/admin/AdminAuthGuard'
import { canWrite } from '@/lib/permissions'
import StatusBadge from '@/components/admin/StatusBadge'
import { useConfirm } from '@/components/admin/ConfirmDialog'
import { useDragOrder } from '@/components/admin/useDragOrder'
import s from '@/styles/admin.module.css'

// 설계서 20.2 — 과정명 · 설명 · 대상 레벨 · 커버 이미지 · StudySet 배열(드래그로 순서) · 공개/비공개
function CourseEditor() {
  const router = useRouter()
  const writable = canWrite(useAdminUser(), 'content')
  const id = Number(useSearchParams().get('id')) || null
  const [form, setForm] = useState({ title: '', description: '', level: '', status: 'draft', sort_order: 0 })
  const [course, setCourse] = useState<Course | null>(null)
  const [cover, setCover] = useState<File | null>(null)
  const [removeCover, setRemoveCover] = useState(false)
  const [sets, setSets] = useState<StudySet[]>([])
  const [members, setMembers] = useState(0)
  const [orderDirty, setOrderDirty] = useState(false)
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [loaded, setLoaded] = useState(!id)
  const [dialog, confirm] = useConfirm()
  const drag = useDragOrder(sets, (v) => { setSets(v); setOrderDirty(true) })

  const load = () => {
    if (!id) return
    adminApi.courses.get(id).then(({ data, error: e }) => {
      setLoaded(true)
      if (!data) return setError(e ?? '')
      const c = data.course
      setCourse(c)
      setForm({ title: c.title, description: c.description ?? '', level: c.level ?? '', status: c.status, sort_order: c.sort_order })
      setSets(data.study_sets)
      setMembers(data.members)
      setOrderDirty(false)
    })
  }
  // eslint-disable-next-line react-hooks/exhaustive-deps
  useEffect(load, [id])

  async function save(e: React.FormEvent) {
    e.preventDefault()
    setError('')
    const fd = new FormData()
    Object.entries(form).forEach(([k, v]) => fd.append(k, String(v)))
    if (cover) fd.append('cover', cover)
    if (removeCover) fd.append('remove_cover', '1')
    const { data, error: apiError, errors } = await adminApi.courses.save(id, fd)
    if (!data) return setError(firstError(apiError, errors))
    setMessage(data.message)
    setCover(null)
    setRemoveCover(false)
    if (!id) router.replace(`/admin/courses/edit?id=${data.course.id}`)
    else setCourse(data.course)
  }

  async function saveOrder() {
    if (!id) return
    const { data, error: e } = await adminApi.courses.reorder(id, sets.map((x) => x.id))
    if (!data) return setError(e ?? '')
    setMessage(data.message)
    load()
  }

  async function remove() {
    if (!id || !(await confirm({ title: '과정 삭제', message: <>“{form.title}” 과정을 지웁니다. 세트와 단어는 남고, 이 과정이 배정된 회원 {members}명은 다음 학습 때 다시 자동 배정됩니다.</>, confirmLabel: '삭제', danger: true }))) return
    const { error: e } = await adminApi.courses.remove(id)
    if (e) return setError(e)
    router.replace('/admin/courses')
  }

  if (!loaded) return <p className={s.muted}>불러오는 중...</p>
  return (
    <div>
      {dialog}
      <div className={s.head}><h1 className={s.title}>{id ? '과정 편집' : '과정 추가'}</h1><Link href="/admin/courses" className={s.btnGhost}>목록</Link></div>
      {message && <p className={s.ok} role="status">{message}</p>}
      {error && <p className={s.error} role="alert">{error}</p>}
      <form className={s.card} onSubmit={save}>
        <div className={s.row}>
          <div className={s.field}><label className={s.label} htmlFor="title">과정명<span className={s.req}>*</span></label><input id="title" className={s.input} value={form.title} required maxLength={120} placeholder="왕초보 생활영어" onChange={(e) => setForm({ ...form, title: e.target.value })} /></div>
          <div className={s.field}><label className={s.label} htmlFor="level">대상 레벨</label>
            <select id="level" className={s.input} value={form.level} onChange={(e) => setForm({ ...form, level: e.target.value })}><option value="">-</option>{CEFR.map((c) => <option key={c} value={c}>{c}</option>)}</select></div>
          <div className={s.field}><label className={s.label} htmlFor="status">공개 상태</label>
            <select id="status" className={s.input} value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value })}>{Object.entries(OPEN_STATUSES).map(([c, n]) => <option key={c} value={c}>{n}</option>)}</select></div>
          <div className={s.field}><label className={s.label} htmlFor="order">과정 순서</label><input id="order" type="number" min={0} className={s.input} value={form.sort_order} onChange={(e) => setForm({ ...form, sort_order: Number(e.target.value) })} /></div>
        </div>
        <div className={s.field}><label className={s.label} htmlFor="desc">설명</label><textarea id="desc" className={s.input} rows={2} value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} /></div>
        <div className={s.field}>
          <label className={s.label} htmlFor="cover">커버 이미지</label>
          {/* eslint-disable-next-line @next/next/no-img-element */}
          {course?.cover_url && !removeCover && <img src={course.cover_url} alt="커버" className={s.thumb} style={{ width: 200, height: 112, marginBottom: 6 }} />}
          {course?.cover_url && <label className={s.check}><input type="checkbox" checked={removeCover} onChange={(e) => setRemoveCover(e.target.checked)} /> 지우기</label>}
          <input id="cover" type="file" accept="image/*" onChange={(e) => setCover(e.target.files?.[0] ?? null)} />
        </div>
        {writable && <div className={s.actions}><button className={s.btn}>저장</button>{id && <button type="button" className={s.btnDanger} onClick={remove}>과정 삭제</button>}</div>}
      </form>
      {id && (
        <section className={s.card}>
          <div className={s.head} style={{ marginBottom: 12 }}>
            <h2 className={s.cardTitle} style={{ margin: 0 }}>학습세트 {sets.length}개 <span className={s.muted}>· 배정 회원 {members}명</span></h2>
            <div className={s.actions}>
              {writable && orderDirty && <button type="button" className={s.btn} onClick={saveOrder}>순서 저장</button>}
              {writable && <Link href={`/admin/study-sets/edit?course_id=${id}`} className={`${s.btnGhost} ${s.btnSm}`}>세트 추가</Link>}
            </div>
          </div>
          <div className={s.tableWrap}><table className={s.table}>
            <thead><tr><th style={{ width: 40 }} aria-label="끌어서 순서 바꾸기" /><th className={s.num}>#</th><th>세트</th><th className={s.num}>단어 수</th><th>상태</th><th /></tr></thead>
            <tbody>
              {sets.map((x, i) => (
                <tr key={x.id} {...(writable ? drag.rowProps(x.id) : {})} className={drag.overId === x.id ? s.dragOver : undefined}>
                  <td className={s.drag}><GripVertical size={16} aria-hidden /></td>
                  <td className={s.num}>{i + 1}</td>
                  <td><Link href={`/admin/study-sets/edit?id=${x.id}`} className={s.link}>{x.title}</Link></td>
                  <td className={s.num}>{x.words_count ?? 0}</td>
                  <td><StatusBadge status={x.status} label={OPEN_STATUSES[x.status]} /></td>
                  <td>{writable && <div className={s.actions} style={{ flexWrap: 'nowrap' }}>
                    <button type="button" className={`${s.btnGhost} ${s.btnSm}`} aria-label={`${x.title} 위로`} onClick={() => drag.move(x.id, -1)}><ArrowUp size={14} /></button>
                    <button type="button" className={`${s.btnGhost} ${s.btnSm}`} aria-label={`${x.title} 아래로`} onClick={() => drag.move(x.id, 1)}><ArrowDown size={14} /></button>
                  </div>}</td>
                </tr>
              ))}
              {sets.length === 0 && <tr><td colSpan={6}>세트가 없습니다.</td></tr>}
            </tbody>
          </table></div>
        </section>
      )}
    </div>
  )
}

export default function CourseEditPage() {
  return <Suspense fallback={null}><CourseEditor /></Suspense>
}
