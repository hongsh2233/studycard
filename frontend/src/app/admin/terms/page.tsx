'use client'

import { Suspense, useCallback, useEffect, useState } from 'react'
import Link from 'next/link'
import { useSearchParams } from 'next/navigation'
import { adminApi, LANGUAGES, TERM_STATUSES, type AdminPaginationMeta, type TermRow } from '@/lib/adminApi'
import { useAdminUser } from '@/components/admin/AdminAuthGuard'
import { canWrite } from '@/lib/permissions'
import Pagination from '@/components/admin/Pagination'
import s from '@/styles/admin.module.css'

const PILL: Record<string, string> = { published: 'pillOk', review: 'pillWarn', failed: 'pillWarn', hidden: 'pillOff', draft: 'pill' }

// 설계서 16장 — 표 중심, 대량 작업. 상태 탭 + 여러 개 골라 일괄 승인/숨김
function TermsList() {
  const me = useAdminUser()
  const writable = canWrite(me, 'content')
  const initialStatus = useSearchParams().get('status') ?? ''
  const [filters, setFilters] = useState({ language: '', level: '', category: '', q: '' })
  const [query, setQuery] = useState({ language: '', level: '', category: '', q: '', status: initialStatus, page: 1 })
  const [rows, setRows] = useState<TermRow[]>([])
  const [meta, setMeta] = useState<AdminPaginationMeta | null>(null)
  const [levels, setLevels] = useState<string[]>([])
  const [categories, setCategories] = useState<string[]>([])
  const [counts, setCounts] = useState<Record<string, number>>({})
  const [picked, setPicked] = useState<number[]>([])
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')

  const load = useCallback(async () => {
    const { data, error: e } = await adminApi.terms.list(query)
    if (!data) return setError(e ?? '')
    setRows(data.data)
    setMeta(data.meta)
    setLevels(data.levels)
    setCategories(data.categories)
    setCounts(data.status_counts)
    setPicked([])
  }, [query])

  useEffect(() => { load() }, [load])

  async function bulk(status: string) {
    const { data, error: e } = await adminApi.terms.bulkStatus(picked, status)
    if (!data) return setError(e ?? '')
    setMessage(data.message)
    load()
  }

  const total = Object.values(counts).reduce((a, b) => a + b, 0)

  return (
    <div>
      <div className={s.head}>
        <h1 className={s.title}>단어</h1>
        {writable && (
          <div className={s.actions}>
            <Link href="/admin/import" className={s.btnGhost}>CSV 가져오기</Link>
            <Link href="/admin/terms/edit" className={s.btn}>새 단어 등록</Link>
          </div>
        )}
      </div>
      <div className={s.filters}>
        {[['', `전체 ${total}`], ...Object.entries(TERM_STATUSES).map(([k, v]) => [k, `${v} ${counts[k] ?? 0}`])].map(([k, label]) => (
          <button key={k} type="button" className={`${query.status === k ? s.btn : s.btnGhost} ${s.btnSm}`} onClick={() => setQuery({ ...query, status: k, page: 1 })}>{label}</button>
        ))}
      </div>
      <form className={s.filters} onSubmit={(e) => { e.preventDefault(); setQuery({ ...query, ...filters, page: 1 }) }}>
        <select className={s.inputAuto} value={filters.language} onChange={(e) => setFilters({ ...filters, language: e.target.value })} aria-label="언어">
          <option value="">모든 언어</option>
          {Object.entries(LANGUAGES).map(([c, n]) => <option key={c} value={c}>{n}</option>)}
        </select>
        <select className={s.inputAuto} value={filters.level} onChange={(e) => setFilters({ ...filters, level: e.target.value })} aria-label="레벨">
          <option value="">모든 레벨</option>
          {levels.map((l) => <option key={l} value={l}>{l}</option>)}
        </select>
        <select className={s.inputAuto} value={filters.category} onChange={(e) => setFilters({ ...filters, category: e.target.value })} aria-label="카테고리">
          <option value="">모든 카테고리</option>
          {categories.map((c) => <option key={c} value={c}>{c}</option>)}
        </select>
        <input className={s.inputAuto} value={filters.q} onChange={(e) => setFilters({ ...filters, q: e.target.value })} placeholder="단어 / 뜻 검색" aria-label="검색" />
        <button className={s.btnGhost}>찾기</button>
      </form>
      {message && <p className={s.ok}>{message}</p>}
      {error && <p className={s.error}>{error}</p>}
      {writable && picked.length > 0 && (
        <div className={s.actions} style={{ marginBottom: '0.75rem' }}>
          <span className={s.muted}>{picked.length}개 선택</span>
          <button type="button" className={`${s.btn} ${s.btnSm}`} onClick={() => bulk('published')}>승인·게시</button>
          <button type="button" className={`${s.btnGhost} ${s.btnSm}`} onClick={() => bulk('review')}>검수대기로</button>
          <button type="button" className={`${s.btnGhost} ${s.btnSm}`} onClick={() => bulk('hidden')}>숨김</button>
        </div>
      )}
      <div className={s.tableWrap}>
        <table className={s.table}>
          <thead><tr>
            {writable && <th><input type="checkbox" aria-label="전체 선택" checked={rows.length > 0 && picked.length === rows.length} onChange={(e) => setPicked(e.target.checked ? rows.map((r) => r.id) : [])} /></th>}
            <th>단어</th><th>뜻</th><th>레벨</th><th>카테고리</th><th>언어</th><th>예문</th><th>발음</th><th>상태</th>
          </tr></thead>
          <tbody>
            {rows.map((t) => (
              <tr key={t.id}>
                {writable && <td><input type="checkbox" aria-label={`${t.text} 선택`} checked={picked.includes(t.id)} onChange={(e) => setPicked(e.target.checked ? [...picked, t.id] : picked.filter((x) => x !== t.id))} /></td>}
                <td><Link href={`/admin/terms/edit?id=${t.id}`} className={s.link}>{t.text}</Link>{t.part_of_speech && <> <span className={s.pill}>{t.part_of_speech}</span></>}</td>
                <td>{t.meanings.join(', ')}</td>
                <td>{t.level}</td>
                <td>{t.category}</td>
                <td>{LANGUAGES[t.language] ?? t.language}</td>
                <td className={s.num}>{t.examples_count}</td>
                <td className={s.num}>{t.audios_count}</td>
                <td><span className={s[PILL[t.status] ?? 'pill']}>{TERM_STATUSES[t.status] ?? t.status}</span></td>
              </tr>
            ))}
            {meta && rows.length === 0 && <tr><td colSpan={9}>단어가 없습니다.</td></tr>}
          </tbody>
        </table>
      </div>
      {meta && <Pagination meta={meta} onPage={(page) => setQuery({ ...query, page })} />}
    </div>
  )
}

export default function TermsPage() {
  return <Suspense fallback={null}><TermsList /></Suspense>
}
