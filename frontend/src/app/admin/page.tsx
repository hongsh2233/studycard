'use client'

import { useEffect, useState } from 'react'
import Link from 'next/link'
import { adminApi, LANGUAGES, type Dashboard } from '@/lib/adminApi'
import s from '@/styles/admin.module.css'

// 설계서 10장 — 운영자가 "오늘 어디에 문제가 있는지" 한 번에
export default function DashboardPage() {
  const [d, setD] = useState<Dashboard | null>(null)
  const [error, setError] = useState('')

  useEffect(() => {
    adminApi.dashboard().then(({ data, error: e }) => (data ? setD(data) : setError(e ?? '')))
  }, [])

  const tile = (value: number, label: string, href?: string) => (
    <div className={s.card}>
      <div className={s.stat}>{value.toLocaleString()}</div>
      {href ? <Link href={href} className={s.muted}>{label} →</Link> : <span className={s.muted}>{label}</span>}
    </div>
  )

  return (
    <div>
      <div className={s.head}><h1 className={s.title}>대시보드</h1></div>
      {error && <p className={s.error}>{error}</p>}
      {d && (
        <>
          <div className={s.grid}>
            {tile(d.members, '전체 회원', '/admin/members')}
            {tile(d.new_today, '오늘 신규')}
            {tile(d.dau, '오늘 학습한 회원(DAU)')}
            {tile(d.review_queue, '검수대기', '/admin/terms?status=review')}
          </div>
          <div className={s.grid}>
            <section className={s.card}>
              <h2 className={s.cardTitle}>운영 경고</h2>
              {d.warnings.length === 0 ? <p className={s.muted}>지금은 경고가 없습니다.</p> : (
                <ul style={{ margin: 0, paddingLeft: '1.1rem', display: 'grid', gap: '0.35rem' }}>
                  {d.warnings.map((w) => <li key={w.text} style={{ color: w.level === 'error' ? '#dc2626' : '#b45309' }}>{w.text}</li>)}
                </ul>
              )}
            </section>
            <section className={s.card}>
              <h2 className={s.cardTitle}>게시된 단어</h2>
              {Object.entries(LANGUAGES).map(([c, n]) => (
                <div key={c} className={s.actions} style={{ justifyContent: 'space-between' }}><span>{n}</span><b className={s.num}>{(d.term_counts[c] ?? 0).toLocaleString()}</b></div>
              ))}
            </section>
            <section className={s.card}>
              <h2 className={s.cardTitle}>최근 활동</h2>
              {d.recent_activity.length === 0 ? <p className={s.muted}>기록이 없습니다.</p> : d.recent_activity.map((a, i) => (
                <div key={i} className={s.muted} style={{ marginBottom: '0.25rem' }}>{a.actor} · {a.action} · {a.created_at.slice(5, 16).replace('T', ' ')}</div>
              ))}
            </section>
          </div>
        </>
      )}
    </div>
  )
}
