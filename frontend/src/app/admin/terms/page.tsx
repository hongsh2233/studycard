'use client'

import { useCallback, useEffect, useState } from 'react'
import Link from 'next/link'
import { adminApi, LANGUAGES, type AdminPaginationMeta, type TermRow } from '@/lib/adminApi'
import Pagination from '@/components/admin/Pagination'
import s from '@/styles/admin.module.css'

export default function TermsPage() {
  const [filters, setFilters] = useState({ language: '', level: '', q: '' })
  const [query, setQuery] = useState({ language: '', level: '', q: '', page: 1 })
  const [rows, setRows] = useState<TermRow[]>([])
  const [meta, setMeta] = useState<AdminPaginationMeta | null>(null)
  const [levels, setLevels] = useState<string[]>([])
  const [error, setError] = useState('')

  const load = useCallback(async () => {
    const { data, error: e } = await adminApi.terms.list(query)
    if (!data) return setError(e ?? '')
    setRows(data.data)
    setMeta(data.meta)
    setLevels(data.levels)
  }, [query])

  useEffect(() => { load() }, [load])

  return (
    <div>
      <div className={s.head}>
        <h1 className={s.title}>단어 관리</h1>
        <div className={s.actions}>
          <Link href="/admin/import" className={s.btnGhost}>CSV 가져오기</Link>
          <Link href="/admin/terms/edit" className={s.btn}>단어 추가</Link>
        </div>
      </div>
      <form className={s.filters} onSubmit={(e) => { e.preventDefault(); setQuery({ ...filters, page: 1 }) }}>
        <select className={s.inputAuto} value={filters.language} onChange={(e) => setFilters({ ...filters, language: e.target.value })} aria-label="언어">
          <option value="">모든 언어</option>
          {Object.entries(LANGUAGES).map(([c, n]) => <option key={c} value={c}>{n}</option>)}
        </select>
        <select className={s.inputAuto} value={filters.level} onChange={(e) => setFilters({ ...filters, level: e.target.value })} aria-label="등급">
          <option value="">모든 등급</option>
          {levels.map((l) => <option key={l} value={l}>{l}</option>)}
        </select>
        <input className={s.inputAuto} value={filters.q} onChange={(e) => setFilters({ ...filters, q: e.target.value })} placeholder="단어 또는 뜻 검색" aria-label="검색" />
        <button className={s.btnGhost}>찾기</button>
      </form>
      {error && <p className={s.error}>{error}</p>}
      <div className={s.tableWrap}>
        <table className={s.table}>
          <thead><tr><th>언어</th><th>단어</th><th>발음</th><th>뜻</th><th>등급</th><th>예문</th><th>그림·음성</th><th>상태</th></tr></thead>
          <tbody>
            {rows.map((t) => (
              <tr key={t.id}>
                <td>{LANGUAGES[t.language] ?? t.language}</td>
                <td><Link href={`/admin/terms/edit?id=${t.id}`} className={s.link}>{t.text}</Link>{t.part_of_speech && <> <span className={s.pill}>{t.part_of_speech}</span></>}</td>
                <td>{t.reading}</td>
                <td>{t.meanings.join(', ')}</td>
                <td>{t.level}</td>
                <td className={s.num}>{t.examples_count}</td>
                <td className={s.num}>{t.images_count} · {t.audios_count}</td>
                <td>{t.is_active ? <span className={s.pillOk}>사용</span> : <span className={s.pillOff}>숨김</span>}</td>
              </tr>
            ))}
            {meta && rows.length === 0 && <tr><td colSpan={8}>단어가 없습니다. &quot;단어 추가&quot;나 &quot;CSV 가져오기&quot;로 넣어 주세요.</td></tr>}
          </tbody>
        </table>
      </div>
      {meta && <Pagination meta={meta} onPage={(page) => setQuery({ ...query, page })} />}
    </div>
  )
}
