'use client'

import { Suspense, useEffect, useState } from 'react'
import Link from 'next/link'
import { useRouter, useSearchParams } from 'next/navigation'
import { adminApi, ADMIN_MENU_OPTIONS, firstError } from '@/lib/adminApi'
import { useAdminUser } from '@/components/admin/AdminAuthGuard'
import s from '@/styles/admin.module.css'

function AdminEditor() {
  const router = useRouter()
  const me = useAdminUser()
  const id = Number(useSearchParams().get('id')) || null
  const [form, setForm] = useState({ name: '', email: '', password: '', role: 'admin', allowed_menus: [] as string[] })
  const [error, setError] = useState('')
  const [loaded, setLoaded] = useState(!id)

  useEffect(() => {
    if (!id) return
    adminApi.admins.get(id).then(({ data, error: e }) => {
      setLoaded(true)
      if (!data) return setError(e ?? '')
      const a = data.admin
      setForm({ name: a.name, email: a.email, password: '', role: a.role, allowed_menus: a.allowed_menus ?? [] })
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
  const toggle = (menu: string, on: boolean) => setForm({ ...form, allowed_menus: on ? [...form.allowed_menus, menu] : form.allowed_menus.filter((m) => m !== menu) })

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
        <div className={s.field}><label className={s.label} htmlFor="role">등급</label>
          <select id="role" className={s.input} value={form.role} disabled={id === me?.id} onChange={(e) => setForm({ ...form, role: e.target.value })}>
            <option value="admin">관리자 — 고른 메뉴만</option>
            <option value="superadmin">최고관리자 — 전체</option>
          </select></div>
        {form.role === 'admin' && (
          <div className={s.field}><span className={s.label}>메뉴 권한</span>
            {ADMIN_MENU_OPTIONS.map((o) => (
              <label key={o.value} className={s.check}><input type="checkbox" checked={form.allowed_menus.includes(o.value)} onChange={(e) => toggle(o.value, e.target.checked)} /> {o.label}</label>
            ))}
          </div>
        )}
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
