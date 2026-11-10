'use client'

import { useEffect, useState } from 'react'
import Link from 'next/link'
import { adminApi, DECK_KINDS, LANGUAGES, type Deck } from '@/lib/adminApi'
import s from '@/styles/admin.module.css'

export default function DecksPage() {
  const [decks, setDecks] = useState<Deck[] | null>(null)
  const [error, setError] = useState('')

  useEffect(() => {
    adminApi.decks.list().then(({ data, error: e }) => (data ? setDecks(data.data) : setError(e ?? '')))
  }, [])

  return (
    <div>
      <div className={s.head}><h1 className={s.title}>단어장 관리</h1><Link href="/admin/decks/edit" className={s.btn}>단어장 추가</Link></div>
      {error && <p className={s.error}>{error}</p>}
      <div className={s.tableWrap}>
        <table className={s.table}>
          <thead><tr><th>언어</th><th>이름</th><th>종류</th><th>단어 수</th><th>순서</th><th>상태</th></tr></thead>
          <tbody>
            {decks?.map((d) => (
              <tr key={d.id}>
                <td>{LANGUAGES[d.language] ?? d.language}</td>
                <td><Link href={`/admin/decks/edit?id=${d.id}`} className={s.link}>{d.name}</Link></td>
                <td>{DECK_KINDS[d.kind] ?? d.kind}</td>
                <td className={s.num}>{(d.terms_count ?? 0).toLocaleString()}</td>
                <td className={s.num}>{d.sort_order}</td>
                <td>{d.is_active ? <span className={s.pillOk}>사용</span> : <span className={s.pillOff}>숨김</span>}</td>
              </tr>
            ))}
            {decks?.length === 0 && <tr><td colSpan={6}>단어장이 없습니다.</td></tr>}
          </tbody>
        </table>
      </div>
    </div>
  )
}
