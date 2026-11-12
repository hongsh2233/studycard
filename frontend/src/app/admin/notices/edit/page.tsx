'use client'

import { Suspense, useEffect, useState } from 'react'
import Link from 'next/link'
import { useRouter, useSearchParams } from 'next/navigation'
import { adminApi, firstError } from '@/lib/adminApi'
import { useAdminUser } from '@/components/admin/AdminAuthGuard'
import { canWrite } from '@/lib/permissions'
import { useConfirm } from '@/components/admin/ConfirmDialog'
import s from '@/styles/admin.module.css'

const toLocal = (v: string | null) => (v ? v.slice(0, 16) : '')

// 설계서 21.1 — 버튼: 임시저장 / 게시 / 종료
function NoticeEditor() {
  const router = useRouter()
  const writable = canWrite(useAdminUser(), 'notices')
  const id = Number(useSearchParams().get('id')) || null
  const [form, setForm] = useState({ title: '', body: '', starts_at: '', ends_at: '', is_popup: false, status: 'draft' })
  const [loaded, setLoaded] = useState(!id)
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [dialog, confirm] = useConfirm()

  useEffect(() => {
    if (!id) return
    adminApi.notices.get(id).then(({ data, error: e }) => {
      setLoaded(true)
      if (!data) return setError(e ?? '')
      const n = data.notice
      setForm({ title: n.title, body: n.body, starts_at: toLocal(n.starts_at), ends_at: toLocal(n.ends_at), is_popup: n.is_popup, status: n.status })
    })
  }, [id])

  async function save(status: string) {
    if (status === 'published' && !(await confirm({ title: '공지 게시', message: '게시기간 안이면 앱에 바로 보입니다.', confirmLabel: '게시' }))) return
    setError('')
    const { data, error: apiError, errors } = await adminApi.notices.save(id, { ...form, status, starts_at: form.starts_at || null, ends_at: form.ends_at || null })
    if (!data) return setError(firstError(apiError, errors))
    setMessage(data.message)
    setForm({ ...form, status })
    if (!id) router.replace(`/admin/notices/edit?id=${data.notice.id}`)
  }

  async function remove() {
    if (!id || !(await confirm({ title: '공지 삭제', message: `“${form.title}”을(를) 지웁니다.`, confirmLabel: '삭제', danger: true }))) return
    const { error: e } = await adminApi.notices.remove(id)
    if (e) return setError(e)
    router.replace('/admin/notices')
  }

  if (!loaded) return <p className={s.muted}>불러오는 중...</p>
  return (
    <div>
      {dialog}
      <div className={s.head}><h1 className={s.title}>{id ? '공지 편집' : '공지 작성'}</h1><Link href="/admin/notices" className={s.btnGhost}>목록</Link></div>
      {message && <p className={s.ok} role="status">{message}</p>}
      {error && <p className={s.error} role="alert">{error}</p>}
      <section className={s.card} style={{ maxWidth: '56rem' }}>
        <div className={s.field}><label className={s.label} htmlFor="title">제목<span className={s.req}>*</span></label><input id="title" className={s.input} value={form.title} maxLength={200} onChange={(e) => setForm({ ...form, title: e.target.value })} /></div>
        <div className={s.field}><label className={s.label} htmlFor="body">내용<span className={s.req}>*</span></label><textarea id="body" className={s.input} rows={8} value={form.body} onChange={(e) => setForm({ ...form, body: e.target.value })} /></div>
        <div className={s.row}>
          <div className={s.field}><label className={s.label} htmlFor="start">시작일</label><input id="start" type="datetime-local" className={s.input} value={form.starts_at} onChange={(e) => setForm({ ...form, starts_at: e.target.value })} /></div>
          <div className={s.field}><label className={s.label} htmlFor="end">종료일</label><input id="end" type="datetime-local" className={s.input} value={form.ends_at} onChange={(e) => setForm({ ...form, ends_at: e.target.value })} /></div>
          <div className={s.field}><span className={s.label}>표시</span><label className={s.check}><input type="checkbox" checked={form.is_popup} onChange={(e) => setForm({ ...form, is_popup: e.target.checked })} /> 앱 실행 시 팝업으로</label></div>
        </div>
        {writable && (
          <div className={s.actions}>
            <button type="button" className={s.btnGhost} onClick={() => save('draft')}>임시저장</button>
            <button type="button" className={s.btn} onClick={() => save('published')}>게시</button>
            {id && form.status === 'published' && <button type="button" className={s.btnGhost} onClick={() => save('ended')}>종료</button>}
            {id && <button type="button" className={s.btnDanger} style={{ marginLeft: 'auto' }} onClick={remove}>삭제</button>}
          </div>
        )}
      </section>
    </div>
  )
}

export default function NoticeEditPage() {
  return <Suspense fallback={null}><NoticeEditor /></Suspense>
}
