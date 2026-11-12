'use client'

import { useCallback, useEffect, useState } from 'react'
import { adminApi, dt, type AdminPaginationMeta, type AuditRow } from '@/lib/adminApi'
import { ACTION_GROUPS, actionLabel } from '@/lib/auditLabels'
import Pagination from '@/components/admin/Pagination'
import s from '@/styles/admin.module.css'

// 설계서 15·29장 — 누가 · 언제 · 무엇을 · 이전값 → 변경값
export default function AuditPage() {
  const [page, setPage] = useState(1)
  const [group, setGroup] = useState('')
  const [rows, setRows] = useState<AuditRow[]>([])
  const [meta, setMeta] = useState<AdminPaginationMeta | null>(null)
  const [error, setError] = useState('')

  const load = useCallback(async () => {
    const { data, error: e } = await adminApi.auditLogs(page, group ? `${group}.` : undefined)
    if (!data) return setError(e ?? '')
    setRows(data.data)
    setMeta(data.meta)
  }, [page, group])

  useEffect(() => { load() }, [load])

  const diff = (r: AuditRow) => {
    const keys = Array.from(new Set([...Object.keys(r.before ?? {}), ...Object.keys(r.after ?? {})]))
    if (!keys.length) return <span className={s.muted}>-</span>
    const show = (v: unknown) => (v === null || v === undefined || v === '' ? '∅' : typeof v === 'object' ? JSON.stringify(v) : String(v))
    return (
      <div style={{ display: 'grid', gap: 2, fontSize: '0.8125rem' }}>
        {keys.slice(0, 8).map((k) => {
          const b = r.before?.[k]
          const a = r.after?.[k]
          if (r.before && r.after && JSON.stringify(a) === JSON.stringify(b)) return null
          return <div key={k}><span className={s.muted}>{k}</span> {r.before && <s style={{ color: 'var(--error)' }}>{show(b).slice(0, 60)}</s>}{r.before && r.after && ' → '}{r.after && <span style={{ color: 'var(--success)' }}>{show(a).slice(0, 60)}</span>}</div>
        })}
      </div>
    )
  }

  return (
    <div>
      <div className={s.head}><h1 className={s.title}>감사로그</h1></div>
      <div className={s.tabs}>
        {[['', '전체'], ...Object.entries(ACTION_GROUPS)].map(([k, v]) => <button key={k} type="button" className={group === k ? s.tabActive : s.tab} onClick={() => { setGroup(k); setPage(1) }}>{v}</button>)}
      </div>
      {error && <p className={s.error}>{error}</p>}
      <div className={s.tableWrap}>
        <table className={s.table}>
          <thead><tr><th>언제</th><th>누가</th><th>무엇을</th><th>대상</th><th>이전값 → 변경값</th><th>IP</th></tr></thead>
          <tbody>
            {rows.map((r) => (
              <tr key={r.id} style={{ verticalAlign: 'top' }}>
                <td style={{ whiteSpace: 'nowrap' }}>{dt(r.created_at)}</td>
                <td>{r.actor}</td>
                <td>{actionLabel(r.action, r.after)}<div className={s.muted}><code>{r.action}</code></div></td>
                <td>{r.target_type ? `${r.target_type} #${r.target_id}` : '-'}</td>
                <td style={{ maxWidth: '32rem' }}>{diff(r)}</td>
                <td className={s.muted}>{r.ip ?? '-'}</td>
              </tr>
            ))}
            {meta && rows.length === 0 && <tr><td colSpan={6}>기록이 없습니다.</td></tr>}
          </tbody>
        </table>
      </div>
      {meta && <Pagination meta={meta} onPage={setPage} />}
    </div>
  )
}
