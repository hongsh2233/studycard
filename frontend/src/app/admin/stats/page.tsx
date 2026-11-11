'use client'

import { useEffect, useState } from 'react'
import Link from 'next/link'
import { adminApi, type Stats } from '@/lib/adminApi'
import s from '@/styles/admin.module.css'

// 통계 — 많이 본 단어 · 많이 본 예문 · 활동 많은 회원 (대표님 요청 2026-11-11)
export default function StatsPage() {
  const [days, setDays] = useState(30)
  const [st, setSt] = useState<Stats | null>(null)
  const [error, setError] = useState('')

  useEffect(() => { adminApi.stats(days).then(({ data, error: e }) => (data ? setSt(data) : setError(e ?? ''))) }, [days])

  return (
    <div>
      <div className={s.head}>
        <h1 className={s.title}>통계</h1>
        <select className={s.inputAuto} value={days} onChange={(e) => setDays(Number(e.target.value))} aria-label="기간">
          <option value={1}>오늘</option><option value={7}>최근 7일</option><option value={30}>최근 30일</option><option value={90}>최근 90일</option>
        </select>
      </div>
      <p className={s.desc}>앱에서 보낸 학습 기록으로 집계합니다. 앱이 연결되면 쌓이기 시작합니다.</p>
      {error && <p className={s.error}>{error}</p>}
      {st && (
        <>
          <div className={s.grid}>
            <div className={s.card}><div className={s.stat}>{st.totals.active_members.toLocaleString()}</div><span className={s.muted}>학습한 회원</span></div>
            <div className={s.card}><div className={s.stat}>{st.totals.term_views.toLocaleString()}</div><span className={s.muted}>단어 조회</span></div>
            <div className={s.card}><div className={s.stat}>{st.totals.example_views.toLocaleString()}</div><span className={s.muted}>예문 조회</span></div>
            <div className={s.card}><div className={s.stat}>{st.totals.events.toLocaleString()}</div><span className={s.muted}>전체 학습 활동</span></div>
          </div>
          <div className={s.grid}>
            <section className={s.card}>
              <h2 className={s.cardTitle}>많이 본 단어</h2>
              <table className={s.table}><thead><tr><th>#</th><th>단어</th><th>조회</th><th>회원</th></tr></thead><tbody>
                {st.top_terms.map((t, i) => <tr key={t.id}><td className={s.num}>{i + 1}</td><td><Link href={`/admin/terms/edit?id=${t.id}`} className={s.link}>{t.text}</Link></td><td className={s.num}>{t.views}</td><td className={s.num}>{t.members}</td></tr>)}
                {st.top_terms.length === 0 && <tr><td colSpan={4}>기록이 없습니다.</td></tr>}
              </tbody></table>
            </section>
            <section className={s.card}>
              <h2 className={s.cardTitle}>활동 많은 회원</h2>
              <table className={s.table}><thead><tr><th>#</th><th>닉네임</th><th>활동</th><th>학습일</th></tr></thead><tbody>
                {st.top_members.map((m, i) => <tr key={m.id}><td className={s.num}>{i + 1}</td><td><Link href={`/admin/members/detail?id=${m.id}`} className={s.link}>{m.nickname ?? m.email}</Link></td><td className={s.num}>{m.events}</td><td className={s.num}>{m.active_days}</td></tr>)}
                {st.top_members.length === 0 && <tr><td colSpan={4}>기록이 없습니다.</td></tr>}
              </tbody></table>
            </section>
          </div>
          <section className={s.card}>
            <h2 className={s.cardTitle}>많이 본 예문</h2>
            <table className={s.table}><thead><tr><th>#</th><th>예문</th><th>단어</th><th>조회</th></tr></thead><tbody>
              {st.top_examples.map((x, i) => <tr key={x.id}><td className={s.num}>{i + 1}</td><td>{x.text}</td><td>{x.term}</td><td className={s.num}>{x.views}</td></tr>)}
              {st.top_examples.length === 0 && <tr><td colSpan={4}>기록이 없습니다.</td></tr>}
            </tbody></table>
          </section>
        </>
      )}
    </div>
  )
}
