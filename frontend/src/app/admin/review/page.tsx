'use client'

import { useCallback, useEffect, useState } from 'react'
import Link from 'next/link'
import { adminApi, dt, WORD_SOURCES, type AdminPaginationMeta, type WordRow } from '@/lib/adminApi'
import Pagination from '@/components/admin/Pagination'
import s from '@/styles/admin.module.css'

// 설계서 15·19장 — 검수대기. AI 생성 콘텐츠는 여기서 승인해야만 공개된다. 오래 기다린 것부터.
export default function ReviewQueuePage() {
  const [source, setSource] = useState('')
  const [page, setPage] = useState(1)
  const [rows, setRows] = useState<WordRow[]>([])
  const [meta, setMeta] = useState<AdminPaginationMeta | null>(null)
  const [error, setError] = useState('')

  const load = useCallback(async () => {
    const { data, error: e } = await adminApi.review.list(page, source)
    if (!data) return setError(e ?? '')
    setRows(data.data)
    setMeta(data.meta)
  }, [page, source])

  useEffect(() => { load() }, [load])

  return (
    <div>
      <div className={s.head}><h1 className={s.title}>검수대기</h1></div>
      <p className={s.desc}>DRAFT → <b>REVIEW</b> → 승인/수정 → PUBLISHED → 사용자 노출. 검수대기 단어는 앱에 나가지 않습니다. 24시간 넘게 기다린 단어는 주황색으로 표시합니다.</p>
      <div className={s.tabs}>
        {[['', '전체'], ...Object.entries(WORD_SOURCES)].map(([k, v]) => (
          <button key={k} type="button" className={source === k ? s.tabActive : s.tab} onClick={() => { setSource(k); setPage(1) }}>{v}</button>
        ))}
      </div>
      {error && <p className={s.error}>{error}</p>}
      <div className={s.tableWrap}>
        <table className={s.table}>
          <thead><tr><th>단어</th><th>뜻(원본 또는 AI)</th><th>레벨</th><th>등록 경로</th><th>검수요청</th><th>빈 필수 칸</th><th /></tr></thead>
          <tbody>
            {rows.map((w) => (
              <tr key={w.id}>
                <td><b>{w.word}</b>{w.part_of_speech && <span className={s.muted}> {w.part_of_speech}</span>}</td>
                <td>{w.meaning_ko ?? '-'}</td>
                <td>{w.level ?? '-'}</td>
                <td>{WORD_SOURCES[w.source] ?? w.source}</td>
                <td style={w.overdue ? { color: 'var(--warning)', fontWeight: 600 } : undefined}>{dt(w.review_requested_at ?? null)}{w.overdue && ' · 24시간 초과'}</td>
                <td className={s.muted}>{w.missing.length ? w.missing.join(', ') : '없음'}</td>
                <td><Link href={`/admin/review/detail?id=${w.id}`} className={`${s.btn} ${s.btnSm}`}>검수하기</Link></td>
              </tr>
            ))}
            {meta && rows.length === 0 && <tr><td colSpan={7}>검수할 단어가 없습니다.</td></tr>}
          </tbody>
        </table>
      </div>
      {meta && <Pagination meta={meta} onPage={setPage} />}
    </div>
  )
}
