'use client'

import { Suspense, useEffect, useState } from 'react'
import Link from 'next/link'
import { useRouter, useSearchParams } from 'next/navigation'
import { adminApi, ADMIN_ROLES, firstError } from '@/lib/adminApi'
import { useAdminUser } from '@/components/admin/AdminAuthGuard'
import s from '@/styles/admin.module.css'

function AdminEditor() {
  const router = useRouter()
  const me = useAdminUser()
  const id = Number(useSearchParams().get('id')) || null
  const [form, setForm] = useState({ name: '', email: '', password: '', role: 'content_admin', status: 'active' })
  const [error, setError] = useState('')
  const [loaded, setLoaded] = useState(!id)

  useEffect(() => {
    if (!id) return
    adminApi.admins.get(id).then(({ data, error: e }) => {
      setLoaded(true)
      if (!data) return setError(e ?? '')
      const a = data.admin
      setForm({ name: a.name, email: a.email, password: '', role: a.role, status: a.status })
    })
  }, [id])

  async function save(e: React.FormEvent) {
    e.preventDefault()
    setError('')
    const payload = { ...form, password: form.password || undefined }
    const { data, error: apiError, errors } = await adminApi.admins.save(id, payload)
    if (!data) return setError(firstError(apiError, errors))
    router.replace('/admin/admins')
  }

  async function remove() {
    if (!id || !window.confirm('이 관리자를 지울까요?')) return
    const { error: e } = await adminApi.admins.remove(id)
    if (e) return setError(e)
    router.replace('/admin/admins')
  }

  if (!loaded) return <p className={s.muted}>불러오는 중...</p>

  return (
    <div>
      <div className={s.head}><h1 className={s.title}>{id ? '관리자 수정' : '관리자 추가'}</h1><Link href="/admin/admins" className={s.btnGhost}>목록</Link></div>
      {error && <p className={s.error} role="alert">{error}</p>}
      <form className={s.card} style={{ maxWidth: '40rem' }} onSubmit={save}>
        <div className={s.row}>
          <div className={s.field}><label className={s.label} htmlFor="name">이름</label><input id="name" className={s.input} value={form.name} required onChange={(e) => setForm({ ...form, name: e.target.value })} /></div>
          <div className={s.field}><label className={s.label} htmlFor="email">이메일</label><input id="email" type="email" className={s.input} value={form.email} required onChange={(e) => setForm({ ...form, email: e.target.value })} /></div>
        </div>
        <div className={s.field}><label className={s.label} htmlFor="password">비밀번호{id ? ' (바꿀 때만)' : ''}</label>
          <input id="password" type="password" className={s.input} value={form.password} required={!id} minLength={8} autoComplete="new-password" onChange={(e) => setForm({ ...form, password: e.target.value })} /></div>
        <div className={s.row}>
          <div className={s.field}><label className={s.label} htmlFor="role">역할</label>
            <select id="role" className={s.input} value={form.role} disabled={id === me?.id} onChange={(e) => setForm({ ...form, role: e.target.value })}>
              {Object.entries(ADMIN_ROLES).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
            </select></div>
          <div className={s.field}><label className={s.label} htmlFor="status">상태</label>
            <select id="status" className={s.input} value={form.status} disabled={id === me?.id} onChange={(e) => setForm({ ...form, status: e.target.value })}>
              <option value="active">정상</option><option value="suspended">정지</option>
            </select></div>
        </div>
        <table className={s.table} style={{ marginBottom: '1rem' }}>
          <thead><tr><th>역할</th><th>콘텐츠</th><th>회원</th><th>통계·감사로그</th><th>관리자·설정</th></tr></thead>
          <tbody>
            <tr><td>최고관리자</td><td>수정</td><td>수정</td><td>조회</td><td>수정</td></tr>
            <tr><td>콘텐츠 관리자</td><td>수정</td><td>-</td><td>조회</td><td>-</td></tr>
            <tr><td>회원 관리자</td><td>-</td><td>수정</td><td>조회</td><td>-</td></tr>
            <tr><td>조회 전용</td><td>조회</td><td>조회</td><td>조회</td><td>-</td></tr>
          </tbody>
        </table>
        <div className={s.actions}>
          <button className={s.btn}>저장</button>
          {id && id !== me?.id && <button type="button" className={s.btnDanger} onClick={remove}>관리자 지우기</button>}
        </div>
      </form>
    </div>
  )
}

export default function AdminEditPage() {
  return <Suspense fallback={null}><AdminEditor /></Suspense>
}
