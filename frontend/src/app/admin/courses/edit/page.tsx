'use client'

import { Suspense, useEffect, useState } from 'react'
import Link from 'next/link'
import { useRouter, useSearchParams } from 'next/navigation'
import { adminApi, firstError, LANGUAGES, SET_STATUSES, type StudySet } from '@/lib/adminApi'
import { useAdminUser } from '@/components/admin/AdminAuthGuard'
import { canWrite } from '@/lib/permissions'
import s from '@/styles/admin.module.css'

function CourseEditor() {
  const router = useRouter()
  const writable = canWrite(useAdminUser(), 'content')
  const id = Number(useSearchParams().get('id')) || null
  const [form, setForm] = useState({ language: 'en', name: '', description: '', target_level: '', status: 'draft', sort_order: 0 })
  const [sets, setSets] = useState<StudySet[]>([])
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [loaded, setLoaded] = useState(!id)

  useEffect(() => {
    if (!id) return
    adminApi.courses.get(id).then(({ data, error: e }) => {
      setLoaded(true)
      if (!data) return setError(e ?? '')
      const c = data.course
      setForm({ language: c.language, name: c.name, description: c.description ?? '', target_level: c.target_level ?? '', status: c.status, sort_order: c.sort_order })
      setSets(data.study_sets)
    })
  }, [id])

  async function save(e: React.FormEvent) {
    e.preventDefault()
    setError('')
    const { data, error: apiError, errors } = await adminApi.courses.save(id, form)
    if (!data) return setError(firstError(apiError, errors))
    setMessage(data.message)
    if (!id) router.replace(`/admin/courses/edit?id=${data.course.id}`)
  }

  async function remove() {
    if (!id || !window.confirm('이 과정을 지울까요? 학습세트와 단어는 남습니다.')) return
    const { error: e } = await adminApi.courses.remove(id)
    if (e) return setError(e)
    router.replace('/admin/courses')
  }

  if (!loaded) return <p className={s.muted}>불러오는 중...</p>
  return (
    <div>
      <div className={s.head}><h1 className={s.title}>{id ? '과정 수정' : '과정 추가'}</h1><Link href="/admin/courses" className={s.btnGhost}>목록</Link></div>
      {message && <p className={s.ok}>{message}</p>}
      {error && <p className={s.error} role="alert">{error}</p>}
      <form className={s.card} onSubmit={save}>
        <div className={s.row}>
          <div className={s.field}><label className={s.label} htmlFor="name">과정명</label><input id="name" className={s.input} value={form.name} required maxLength={120} placeholder="왕초보 생활영어" onChange={(e) => setForm({ ...form, name: e.target.value })} /></div>
          <div className={s.field}><label className={s.label} htmlFor="language">언어</label>
            <select id="language" className={s.input} value={form.language} onChange={(e) => setForm({ ...form, language: e.target.value })}>{Object.entries(LANGUAGES).map(([c, n]) => <option key={c} value={c}>{n}</option>)}</select></div>
          <div className={s.field}><label className={s.label} htmlFor="target">대상 레벨</label><input id="target" className={s.input} value={form.target_level} placeholder="A1" onChange={(e) => setForm({ ...form, target_level: e.target.value })} /></div>
          <div className={s.field}><label className={s.label} htmlFor="status">공개상태</label>
            <select id="status" className={s.input} value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value })}>{Object.entries(SET_STATUSES).map(([c, n]) => <option key={c} value={c}>{n}</option>)}</select></div>
          <div className={s.field}><label className={s.label} htmlFor="order">순서</label><input id="order" type="number" min={0} className={s.input} value={form.sort_order} onChange={(e) => setForm({ ...form, sort_order: Number(e.target.value) })} /></div>
        </div>
        <div className={s.field}><label className={s.label} htmlFor="desc">설명</label><textarea id="desc" className={s.input} rows={2} value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} /></div>
        {writable && <div className={s.actions}><button className={s.btn}>저장</button>{id && <button type="button" className={s.btnDanger} onClick={remove}>과정 지우기</button>}</div>}
      </form>
      {id && (
        <section className={s.card}>
          <div className={s.head} style={{ marginBottom: '0.75rem' }}><h2 className={s.cardTitle} style={{ margin: 0 }}>학습세트 ({sets.length})</h2>
            {writable && <Link href={`/admin/study-sets/edit?course_id=${id}&language=${form.language}`} className={`${s.btnGhost} ${s.btnSm}`}>세트 추가</Link>}</div>
          <div className={s.tableWrap}><table className={s.table}>
            <thead><tr><th>순서</th><th>세트</th><th>단어 수</th><th>상태</th></tr></thead>
            <tbody>
              {sets.map((x) => <tr key={x.id}><td className={s.num}>{x.sort_order}</td><td><Link href={`/admin/study-sets/edit?id=${x.id}`} className={s.link}>{x.name}</Link></td><td className={s.num}>{x.terms_count ?? 0}</td><td>{SET_STATUSES[x.status]}</td></tr>)}
              {sets.length === 0 && <tr><td colSpan={4}>세트가 없습니다.</td></tr>}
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
