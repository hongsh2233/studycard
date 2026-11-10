'use client'

import type { AdminPaginationMeta } from '@/lib/adminApi'
import s from '@/styles/admin.module.css'

export default function Pagination({ meta, onPage }: { meta: AdminPaginationMeta; onPage: (page: number) => void }) {
  if (meta.last_page <= 1) return <p className={s.muted} style={{ marginTop: '0.75rem' }}>전체 {meta.total.toLocaleString()}개</p>
  const from = Math.max(1, meta.current_page - 4)
  const to = Math.min(meta.last_page, meta.current_page + 4)
  const pages = Array.from({ length: to - from + 1 }, (_, i) => from + i)
  return (
    <nav className={s.pager} aria-label="페이지">
      {pages.map((p) => (
        <button key={p} type="button" className={p === meta.current_page ? s.current : undefined} onClick={() => onPage(p)} aria-current={p === meta.current_page ? 'page' : undefined}>
          {p}
        </button>
      ))}
      <span className={s.muted}>전체 {meta.total.toLocaleString()}개</span>
    </nav>
  )
}
