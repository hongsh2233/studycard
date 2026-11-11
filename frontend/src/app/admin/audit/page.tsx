'use client'

import { useCallback, useEffect, useState } from 'react'
import { adminApi, type AdminPaginationMeta, type AuditRow } from '@/lib/adminApi'
import Pagination from '@/components/admin/Pagination'
import s from '@/styles/admin.module.css'

// 설계서 15·17장 — 누가·언제·무엇을·이전값→변경값
export default function AuditPage() {
  const [page, setPage] = useState(1)
  const [rows, setRows] = useState<AuditRow[]>([])
  const [meta, setMeta] = useState<AdminPaginationMeta | null>(null)
  const [error, setError] = useState('')

  const load = useCallback(async () => {
    const { data, error: e } = await adminApi.auditLogs(page)
    if (!data) return setError(e ?? '')
    setRows(data.data)
    setMeta(data.meta)
  }, [page])

  useEffect(() => { load() }, [load])
  const short = (v: Record<string, unknown> | null) => (v ? JSON.stringify(v).slice(0, 160) : '')

  return (
    <div>
      <div className={s.head}><h1 className={s.title}>감사로그</h1></div>
      {error && <p className={s.error}>{error}</p>}
      <div className={s.tableWrap}>
        <table className={s.table}>
          <thead><tr><th>시각</th><th>누가</th><th>무엇을</th><th>대상</th><th>이전 → 변경</th></tr></thead>
          <tbody>
            {rows.map((r) => (
              <tr key={r.id}>
                <td className={s.num}>{r.created_at.slice(0, 16).replace('T', ' ')}</td>
                <td>{r.actor}</td>
                <td><code>{r.action}</code></td>
                <td>{r.target_type ? `${r.target_type} #${r.target_id}` : '-'}</td>
                <td className={s.muted} style={{ whiteSpace: 'normal', maxWidth: '28rem' }}>{short(r.before)}{r.before && r.after ? ' → ' : ''}{short(r.after)}</td>
              </tr>
            ))}
            {meta && rows.length === 0 && <tr><td colSpan={5}>기록이 없습니다.</td></tr>}
          </tbody>
        </table>
      </div>
      {meta && <Pagination meta={meta} onPage={setPage} />}
    </div>
  )
}
