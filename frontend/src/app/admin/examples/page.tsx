'use client'

import { useCallback, useEffect, useState } from 'react'
import Link from 'next/link'
import { adminApi, type AdminPaginationMeta, type ExampleRow } from '@/lib/adminApi'
import Pagination from '@/components/admin/Pagination'
import s from '@/styles/admin.module.css'

const TABS: Record<string, string> = { draft: '검수 전', reviewed: '검수 완료', all: '전체' }
const SOURCES: Record<string, string> = { self: '자체 작성', ai_draft: 'AI 초안' }

export default function ExamplesPage() {
  const [status, setStatus] = useState('draft')
  const [page, setPage] = useState(1)
  const [rows, setRows] = useState<ExampleRow[]>([])
  const [meta, setMeta] = useState<AdminPaginationMeta | null>(null)
  const [error, setError] = useState('')

  const load = useCallback(async () => {
    const { data, error: e } = await adminApi.examples.list(status, page)
    if (!data) return setError(e ?? '')
    setRows(data.data)
    setMeta(data.meta)
  }, [status, page])

  useEffect(() => { load() }, [load])

  async function approve(id: number) {
    const { error: e } = await adminApi.examples.approve(id)
    if (e) return setError(e)
    load()
  }

  return (
    <div>
      <div className={s.head}><h1 className={s.title}>예문 검수</h1></div>
      <p className={s.desc}>AI 초안과 자체 작성 예문 모두 여기서 확인한 뒤에만 앱에 나갑니다.</p>
      <div className={s.filters}>
        {Object.entries(TABS).map(([k, v]) => (
          <button key={k} type="button" className={`${k === status ? s.btn : s.btnGhost} ${s.btnSm}`} onClick={() => { setStatus(k); setPage(1) }}>{v}</button>
        ))}
      </div>
      {error && <p className={s.error}>{error}</p>}
      <div className={s.tableWrap}>
        <table className={s.table}>
          <thead><tr><th>단어</th><th>예문</th><th>해석</th><th>출처</th><th>상태</th><th /></tr></thead>
          <tbody>
            {rows.map((ex) => (
              <tr key={ex.id}>
                <td>{ex.term && <Link href={`/admin/terms/edit?id=${ex.term.id}`} className={s.link}>{ex.term.text}</Link>}</td>
                <td>{ex.text}</td>
                <td>{ex.translation}</td>
                <td>{SOURCES[ex.source] ?? ex.source}</td>
                <td>{ex.review_status === 'reviewed'
                  ? <><span className={s.pillOk}>검수 완료</span><div className={s.muted}>{ex.reviewer?.name} · {ex.reviewed_at?.slice(0, 10)}</div></>
                  : <span className={s.pillWarn}>검수 전</span>}</td>
                <td>{ex.review_status !== 'reviewed' && <button type="button" className={`${s.btn} ${s.btnSm}`} onClick={() => approve(ex.id)}>검수 완료</button>}</td>
              </tr>
            ))}
            {meta && rows.length === 0 && <tr><td colSpan={6}>예문이 없습니다.</td></tr>}
          </tbody>
        </table>
      </div>
      {meta && <Pagination meta={meta} onPage={setPage} />}
    </div>
  )
}
