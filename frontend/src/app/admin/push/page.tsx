'use client'

import { useCallback, useEffect, useState } from 'react'
import { adminApi, CEFR, dt, firstError, PUSH_STATUSES, PUSH_TARGETS, type AdminPaginationMeta, type PushMessage } from '@/lib/adminApi'
import { useAdminUser } from '@/components/admin/AdminAuthGuard'
import { canWrite } from '@/lib/permissions'
import Pagination from '@/components/admin/Pagination'
import StatusBadge from '@/components/admin/StatusBadge'
import { useConfirm } from '@/components/admin/ConfirmDialog'
import s from '@/styles/admin.module.css'

// 설계서 21.2 — 대상: 전체 / 특정 회원 / 특정 레벨 / 오늘 미학습 / 7일 미접속, 예약 발송
export default function PushPage() {
  const writable = canWrite(useAdminUser(), 'notices')
  const [form, setForm] = useState({ title: '', body: '', target: 'not_studied_today', target_value: '', scheduled_at: '' })
  const [recipients, setRecipients] = useState<number | null>(null)
  const [page, setPage] = useState(1)
  const [rows, setRows] = useState<PushMessage[]>([])
  const [meta, setMeta] = useState<AdminPaginationMeta | null>(null)
  const [driver, setDriver] = useState('')
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [dialog, confirm] = useConfirm()

  const load = useCallback(() => adminApi.push.list(page).then(({ data }) => { if (data) { setRows(data.data); setMeta(data.meta); setDriver(data.driver) } }), [page])
  useEffect(() => { load() }, [load])
  useEffect(() => {
    if (!writable || (['member', 'level'].includes(form.target) && !form.target_value)) return setRecipients(null)
    const t = setTimeout(() => adminApi.push.preview(form.target, form.target_value).then(({ data }) => setRecipients(data?.recipients ?? null)), 300)
    return () => clearTimeout(t)
  }, [form.target, form.target_value, writable])

  async function send(e: React.FormEvent) {
    e.preventDefault()
    const when = form.scheduled_at ? `${form.scheduled_at.replace('T', ' ')}에 예약` : '지금 바로 발송'
    if (!(await confirm({ title: '푸시 발송', message: <>“{PUSH_TARGETS[form.target]}” 대상 {recipients ?? '?'}명에게 {when}합니다.</>, confirmLabel: form.scheduled_at ? '예약' : '발송' }))) return
    setError('')
    const { data, error: apiError, errors } = await adminApi.push.send({ ...form, scheduled_at: form.scheduled_at || null })
    if (!data) return setError(firstError(apiError, errors))
    setMessage(data.message)
    setForm({ ...form, title: '', body: '', scheduled_at: '' })
    load()
  }

  async function cancel(p: PushMessage) {
    if (!(await confirm({ title: '예약 취소', message: `“${p.title}” 예약을 취소합니다.`, confirmLabel: '예약 취소', danger: true }))) return
    const { data, error: e } = await adminApi.push.cancel(p.id)
    if (!data) return setError(e ?? '')
    setMessage(data.message)
    load()
  }

  return (
    <div>
      {dialog}
      <div className={s.head}><h1 className={s.title}>푸시</h1></div>
      {driver === 'LogPushSender' && <p className={s.note}>사용자 앱이 아직 정해지지 않아 실제 휴대폰 발송 수단(FCM 등)이 연결되지 않았습니다. 지금은 대상 계산·예약·기록만 되고 발송 내용은 서버 로그에 남습니다.</p>}
      {message && <p className={s.ok} role="status">{message}</p>}
      {error && <p className={s.error} role="alert">{error}</p>}
      {writable && (
        <form className={s.card} onSubmit={send} style={{ maxWidth: '56rem' }}>
          <div className={s.row}>
            <div className={s.field}><label className={s.label} htmlFor="target">대상</label>
              <select id="target" className={s.input} value={form.target} onChange={(e) => setForm({ ...form, target: e.target.value, target_value: '' })}>{Object.entries(PUSH_TARGETS).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></div>
            {form.target === 'member' && <div className={s.field}><label className={s.label} htmlFor="tv">회원번호 (쉼표로)</label><input id="tv" className={s.input} value={form.target_value} onChange={(e) => setForm({ ...form, target_value: e.target.value })} placeholder="12, 35" /></div>}
            {form.target === 'level' && <div className={s.field}><label className={s.label} htmlFor="tv">레벨</label>
              <select id="tv" className={s.input} value={form.target_value} onChange={(e) => setForm({ ...form, target_value: e.target.value })}><option value="">선택</option>{CEFR.map((c) => <option key={c} value={c}>{c}</option>)}</select></div>}
            <div className={s.field}><label className={s.label} htmlFor="when">예약 시간 (비우면 즉시)</label><input id="when" type="datetime-local" className={s.input} value={form.scheduled_at} onChange={(e) => setForm({ ...form, scheduled_at: e.target.value })} /></div>
          </div>
          <div className={s.field}><label className={s.label} htmlFor="ptitle">제목</label><input id="ptitle" className={s.input} value={form.title} maxLength={120} required onChange={(e) => setForm({ ...form, title: e.target.value })} placeholder="오늘 학습" /></div>
          <div className={s.field}><label className={s.label} htmlFor="pbody">내용</label><textarea id="pbody" className={s.input} rows={2} value={form.body} maxLength={500} required onChange={(e) => setForm({ ...form, body: e.target.value })} placeholder="오늘 학습 3개만 남았어요." /></div>
          <div className={s.actions}>
            <button className={s.btn}>{form.scheduled_at ? '예약' : '발송'}</button>
            <span className={s.muted}>{recipients === null ? '' : `대상 ${recipients.toLocaleString()}명`}</span>
          </div>
        </form>
      )}
      <div className={s.tableWrap}>
        <table className={s.table}>
          <thead><tr><th>제목 · 내용</th><th>대상</th><th>예약</th><th>상태</th><th className={s.num}>수신</th><th>발송</th><th /></tr></thead>
          <tbody>
            {rows.map((p) => (
              <tr key={p.id}>
                <td><b>{p.title}</b><div className={s.muted}>{p.body}</div>{p.error && <div style={{ color: 'var(--error)' }}>{p.error}</div>}</td>
                <td>{PUSH_TARGETS[p.target]}{p.target_value && ` · ${p.target_value}`}</td>
                <td>{dt(p.scheduled_at)}</td>
                <td><StatusBadge status={p.status} label={PUSH_STATUSES[p.status]} /></td>
                <td className={s.num}>{p.recipient_count.toLocaleString()}</td>
                <td>{dt(p.sent_at)}</td>
                <td>{writable && p.status === 'scheduled' && <button type="button" className={`${s.btnDanger} ${s.btnSm}`} onClick={() => cancel(p)}>예약 취소</button>}</td>
              </tr>
            ))}
            {meta && rows.length === 0 && <tr><td colSpan={7}>보낸 푸시가 없습니다.</td></tr>}
          </tbody>
        </table>
      </div>
      {meta && <Pagination meta={meta} onPage={setPage} />}
    </div>
  )
}
