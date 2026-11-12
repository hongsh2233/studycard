'use client'

import { useEffect, useState } from 'react'
import Link from 'next/link'
import { AlertTriangle, XCircle } from 'lucide-react'
import { adminApi, dt, WORD_STATUSES, type Dashboard } from '@/lib/adminApi'
import { actionLabel } from '@/lib/auditLabels'
import s from '@/styles/admin.module.css'

// 설계서 13장 — 운영자가 "오늘 어디에 문제가 있는지" 한 번에. KPI · 경고 · 최근 활동
export default function DashboardPage() {
  const [d, setD] = useState<Dashboard | null>(null)
  const [error, setError] = useState('')

  useEffect(() => {
    adminApi.dashboard().then(({ data, error: e }) => (data ? setD(data) : setError(e ?? '')))
  }, [])

  const kpi = (label: string, value: string, href?: string, tone?: 'warn' | 'error') => {
    const body = (
      <>
        <div className={s.kpiLabel}>{label}</div>
        <div className={tone === 'error' ? s.statError : tone === 'warn' ? s.statWarn : s.stat}>{value}</div>
      </>
    )
    return href ? <Link href={href} className={s.kpi}>{body}</Link> : <div className={s.kpi}>{body}</div>
  }

  return (
    <div>
      <div className={s.head}><h1 className={s.title}>대시보드</h1></div>
      {error && <p className={s.error}>{error}</p>}
      {!d && !error && <p className={s.muted}>불러오는 중...</p>}
      {d && (
        <>
          <div className={s.grid}>
            {kpi('전체 회원', d.kpi.members.toLocaleString(), '/admin/members')}
            {kpi('오늘 신규', d.kpi.new_today.toLocaleString())}
            {kpi('DAU', d.kpi.dau.toLocaleString())}
            {kpi('학습완료율', d.kpi.completion_rate === null ? '-' : `${d.kpi.completion_rate}%`)}
            {kpi('검수대기', d.kpi.review_queue.toLocaleString(), '/admin/review', d.kpi.review_queue ? 'warn' : undefined)}
            {kpi('오류 콘텐츠', d.kpi.error_content.toLocaleString(), '/admin/words?status=failed', d.kpi.error_content ? 'error' : undefined)}
          </div>
          <div className={s.grid2}>
            <section className={s.card}>
              <h2 className={s.cardTitle}>운영 경고</h2>
              {d.warnings.length === 0 ? <p className={s.muted}>지금은 경고가 없습니다.</p> : (
                <ul style={{ margin: 0, padding: 0, listStyle: 'none', display: 'grid', gap: 10 }}>
                  {d.warnings.map((w) => (
                    <li key={w.text}>
                      <Link href={w.href} className={s.link} style={{ color: w.level === 'error' ? 'var(--error)' : 'var(--warning)', display: 'inline-flex', gap: 6, alignItems: 'center' }}>
                        {w.level === 'error' ? <XCircle size={16} aria-hidden /> : <AlertTriangle size={16} aria-hidden />}
                        <span>{w.level === 'error' ? '오류' : '주의'} · {w.text}</span>
                      </Link>
                    </li>
                  ))}
                </ul>
              )}
              <h3 className={s.cardTitle} style={{ marginTop: 24, fontSize: '0.9375rem' }}>단어 현황</h3>
              <div className={s.actions}>
                {Object.entries(WORD_STATUSES).map(([k, v]) => (
                  <Link key={k} href={`/admin/words?status=${k}`} className={`${s.btnGhost} ${s.btnSm}`}>{v} {(d.word_counts[k] ?? 0).toLocaleString()}</Link>
                ))}
              </div>
            </section>
            <section className={s.card}>
              <h2 className={s.cardTitle}>최근 활동</h2>
              {d.recent_activity.length === 0 ? <p className={s.muted}>기록이 없습니다.</p> : (
                <ul style={{ margin: 0, padding: 0, listStyle: 'none', display: 'grid', gap: 8 }}>
                  {d.recent_activity.map((a) => (
                    <li key={a.id} style={{ fontSize: '0.9375rem' }}>
                      <b>{a.actor}</b> · {actionLabel(a.action, a.after)} <span className={s.muted}>{dt(a.created_at)}</span>
                    </li>
                  ))}
                </ul>
              )}
              <p style={{ marginTop: 16 }}><Link href="/admin/audit" className={s.link}>감사로그 전체 →</Link></p>
            </section>
          </div>
        </>
      )}
    </div>
  )
}
