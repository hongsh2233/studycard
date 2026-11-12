'use client'

import { useEffect, useState } from 'react'
import Link from 'next/link'
import { adminApi, dt, NOTICE_STATUSES, type AdminPaginationMeta, type Notice } from '@/lib/adminApi'
import { useAdminUser } from '@/components/admin/AdminAuthGuard'
import { canWrite } from '@/lib/permissions'
import Pagination from '@/components/admin/Pagination'
import StatusBadge from '@/components/admin/StatusBadge'
import s from '@/styles/admin.module.css'

// 설계서 21.1 — 공지: 제목 · 내용 · 게시기간 · 팝업 여부 · 공개상태(임시저장 / 게시 / 종료)
export default function NoticesPage() {
  const writable = canWrite(useAdminUser(), 'notices')
  const [page, setPage] = useState(1)
  const [rows, setRows] = useState<Notice[]>([])
  const [meta, setMeta] = useState<AdminPaginationMeta | null>(null)
  const [error, setError] = useState('')

  useEffect(() => {
    adminApi.notices.list(page).then(({ data, error: e }) => { if (!data) return setError(e ?? ''); setRows(data.data); setMeta(data.meta) })
  }, [page])

  return (
    <div>
      <div className={s.head}><h1 className={s.title}>공지</h1>{writable && <Link href="/admin/notices/edit" className={s.btn}>공지 작성</Link>}</div>
      {error && <p className={s.error}>{error}</p>}
      <div className={s.tableWrap}>
        <table className={s.table}>
          <thead><tr><th>제목</th><th>게시기간</th><th>팝업</th><th>상태</th><th>작성</th></tr></thead>
          <tbody>
            {rows.map((n) => (
              <tr key={n.id}>
                <td><Link href={`/admin/notices/edit?id=${n.id}`} className={s.link}>{n.title}</Link></td>
                <td>{n.starts_at || n.ends_at ? `${dt(n.starts_at)} ~ ${dt(n.ends_at)}` : '항상'}</td>
                <td>{n.is_popup ? '팝업' : '-'}</td>
                <td><StatusBadge status={n.status} label={NOTICE_STATUSES[n.status]} /></td>
                <td>{dt(n.created_at, 10)}</td>
              </tr>
            ))}
            {meta && rows.length === 0 && <tr><td colSpan={5}>공지가 없습니다.</td></tr>}
          </tbody>
        </table>
      </div>
      {meta && <Pagination meta={meta} onPage={setPage} />}
    </div>
  )
}
