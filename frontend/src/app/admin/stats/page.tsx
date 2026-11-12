'use client'

import { useEffect, useState } from 'react'
import Link from 'next/link'
import { adminApi, type Stats } from '@/lib/adminApi'
import s from '@/styles/admin.module.css'

const pct = (v: number | null) => (v === null ? '-' : `${v}%`)
const dur = (sec: number) => (sec >= 60 ? `${Math.floor(sec / 60)}분 ${sec % 60}초` : `${sec}초`)

// 설계서 30장 관리 KPI — DAU/WAU · 가입→첫 학습 전환율 · 일일 학습 완료율 · 7일 잔존율 · 평균 세션 시간 · 단어당 오답률 · 레벨별 이탈
// + 많이 본 단어·예문, 활동 많은 회원(대표님 요청 2026-11-11)
export default function StatsPage() {
  const [days, setDays] = useState(30)
  const [st, setSt] = useState<Stats | null>(null)
  const [error, setError] = useState('')

  useEffect(() => { adminApi.stats(days).then(({ data, error: e }) => (data ? setSt(data) : setError(e ?? ''))) }, [days])

  const kpi = (label: string, value: string, hint?: string) => (
    <div className={s.kpi}><div className={s.kpiLabel}>{label}</div><div className={s.stat}>{value}</div>{hint && <div className={s.muted}>{hint}</div>}</div>
  )

  return (
    <div>
      <div className={s.head}>
        <h1 className={s.title}>통계</h1>
        <select className={s.inputAuto} value={days} onChange={(e) => setDays(Number(e.target.value))} aria-label="기간">
          <option value={1}>오늘</option><option value={7}>최근 7일</option><option value={30}>최근 30일</option><option value={90}>최근 90일</option>
        </select>
      </div>
      {error && <p className={s.error}>{error}</p>}
      {st && (
        <>
          <div className={s.grid}>
            {kpi('DAU / WAU', `${st.kpi.dau.toLocaleString()} / ${st.kpi.wau.toLocaleString()}`)}
            {kpi('가입 → 첫 학습', pct(st.kpi.signup_to_first_study), `기간 내 가입 ${st.kpi.signups}명`)}
            {kpi('오늘 학습 완료율', pct(st.kpi.daily_completion_rate))}
            {kpi('7일 잔존율', pct(st.kpi.retention_7d), '8~14일 전 가입자')}
            {kpi('평균 세션 시간', dur(st.kpi.avg_session_seconds))}
            {kpi('학습한 회원', st.totals.active_members.toLocaleString(), `단어 조회 ${st.totals.word_views.toLocaleString()} · 예문 조회 ${st.totals.example_views.toLocaleString()}`)}
          </div>
          <div className={s.grid2}>
            <section className={s.card}>
              <h2 className={s.cardTitle}>오답률 높은 단어</h2>
              <table className={s.table}><thead><tr><th>단어</th><th className={s.num}>시도</th><th className={s.num}>오답</th><th className={s.num}>오답률</th></tr></thead><tbody>
                {st.wrong_words.map((w) => <tr key={w.id}><td><Link href={`/admin/words/edit?id=${w.id}`} className={s.link}>{w.word}</Link></td><td className={s.num}>{w.attempts}</td><td className={s.num}>{w.wrong}</td><td className={s.num}>{w.rate}%</td></tr>)}
                {st.wrong_words.length === 0 && <tr><td colSpan={4}>기록이 없습니다.</td></tr>}
              </tbody></table>
            </section>
            <section className={s.card}>
              <h2 className={s.cardTitle}>레벨별 이탈 (7일 미접속)</h2>
              <table className={s.table}><thead><tr><th>레벨</th><th className={s.num}>회원</th><th className={s.num}>미접속</th><th className={s.num}>비율</th></tr></thead><tbody>
                {st.level_churn.map((r) => <tr key={r.level}><td>{r.level}</td><td className={s.num}>{r.members}</td><td className={s.num}>{r.inactive}</td><td className={s.num}>{r.rate}%</td></tr>)}
                {st.level_churn.length === 0 && <tr><td colSpan={4}>회원이 없습니다.</td></tr>}
              </tbody></table>
            </section>
            <section className={s.card}>
              <h2 className={s.cardTitle}>많이 본 단어</h2>
              <table className={s.table}><thead><tr><th className={s.num}>#</th><th>단어</th><th className={s.num}>조회</th><th className={s.num}>회원</th></tr></thead><tbody>
                {st.top_words.map((t, i) => <tr key={t.id}><td className={s.num}>{i + 1}</td><td><Link href={`/admin/words/edit?id=${t.id}`} className={s.link}>{t.word}</Link></td><td className={s.num}>{t.views}</td><td className={s.num}>{t.members}</td></tr>)}
                {st.top_words.length === 0 && <tr><td colSpan={4}>기록이 없습니다.</td></tr>}
              </tbody></table>
            </section>
            <section className={s.card}>
              <h2 className={s.cardTitle}>활동 많은 회원</h2>
              <table className={s.table}><thead><tr><th className={s.num}>#</th><th>닉네임</th><th className={s.num}>활동</th><th className={s.num}>학습일</th></tr></thead><tbody>
                {st.top_members.map((m, i) => <tr key={m.id}><td className={s.num}>{i + 1}</td><td><Link href={`/admin/members/detail?id=${m.id}`} className={s.link}>{m.nickname ?? m.email}</Link></td><td className={s.num}>{m.events}</td><td className={s.num}>{m.active_days}</td></tr>)}
                {st.top_members.length === 0 && <tr><td colSpan={4}>기록이 없습니다.</td></tr>}
              </tbody></table>
            </section>
          </div>
          <section className={s.card} style={{ marginTop: 16 }}>
            <h2 className={s.cardTitle}>많이 본 예문</h2>
            <table className={s.table}><thead><tr><th className={s.num}>#</th><th>예문</th><th>단어</th><th className={s.num}>조회</th></tr></thead><tbody>
              {st.top_examples.map((x, i) => <tr key={x.id}><td className={s.num}>{i + 1}</td><td>{x.example_en}</td><td>{x.word}</td><td className={s.num}>{x.views}</td></tr>)}
              {st.top_examples.length === 0 && <tr><td colSpan={4}>기록이 없습니다.</td></tr>}
            </tbody></table>
          </section>
        </>
      )}
    </div>
  )
}
