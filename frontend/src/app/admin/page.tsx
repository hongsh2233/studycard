'use client'

import { useEffect, useState } from 'react'
import { adminApi, LANGUAGES } from '@/lib/adminApi'
import s from '@/styles/admin.module.css'

type Stats = { term_counts: Record<string, number>; draft_examples: number; decks: number; members: number }

export default function DashboardPage() {
  const [stats, setStats] = useState<Stats | null>(null)
  const [error, setError] = useState('')

  useEffect(() => {
    adminApi.dashboard().then(({ data, error: e }) => (data ? setStats(data) : setError(e ?? '')))
  }, [])

  return (
    <div>
      <div className={s.head}><h1 className={s.title}>대시보드</h1></div>
      {error && <p className={s.error}>{error}</p>}
      {stats && (
        <div className={s.grid}>
          {Object.entries(LANGUAGES).map(([code, name]) => (
            <div key={code} className={s.card}><div className={s.stat}>{(stats.term_counts[code] ?? 0).toLocaleString()}</div><span className={s.muted}>{name} 단어</span></div>
          ))}
          <div className={s.card}><div className={s.stat}>{stats.draft_examples.toLocaleString()}</div><span className={s.muted}>검수 기다리는 예문</span></div>
          <div className={s.card}><div className={s.stat}>{stats.decks.toLocaleString()}</div><span className={s.muted}>단어장</span></div>
          <div className={s.card}><div className={s.stat}>{stats.members.toLocaleString()}</div><span className={s.muted}>회원</span></div>
        </div>
      )}
    </div>
  )
}
