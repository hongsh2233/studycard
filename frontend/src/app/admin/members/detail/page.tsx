'use client'

import { Suspense, useCallback, useEffect, useState } from 'react'
import Link from 'next/link'
import { useSearchParams } from 'next/navigation'
import { adminApi, MEMBER_STATUSES, type MemberDetail } from '@/lib/adminApi'
import { useAdminUser } from '@/components/admin/AdminAuthGuard'
import { canWrite } from '@/lib/permissions'
import s from '@/styles/admin.module.css'

function Detail() {
  const id = Number(useSearchParams().get('id'))
  const writable = canWrite(useAdminUser(), 'members')
  const [d, setD] = useState<MemberDetail | null>(null)
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')

  const load = useCallback(async () => {
    const { data, error: e } = await adminApi.members.get(id)
    if (!data) return setError(e ?? '')
    setD(data)
  }, [id])

  useEffect(() => { load() }, [load])

  async function setStatus(status: string) {
    let reason: string | undefined
    if (status === 'suspended') {
      const r = window.prompt('정지 사유를 적어 주세요.')
      if (r === null) return
      reason = r
    } else if (!window.confirm(status === 'withdrawn' ? '탈퇴 처리할까요? 로그인이 막힙니다.' : '정지를 해제할까요?')) return
    const { data, error: e } = await adminApi.members.setStatus(id, status, reason)
    if (!data) return setError(e ?? '')
    setMessage(data.message)
    load()
  }

  if (!d) return error ? <p className={s.error}>{error}</p> : <p className={s.muted}>불러오는 중...</p>
  const m = d.member
  const l = d.learning
  const max = Math.max(1, ...d.recent.map((r) => r.events))

  return (
    <div>
      <div className={s.head}><h1 className={s.title}>{m.nickname ?? '회원'} <span className={s.muted}>#{m.id}</span></h1><Link href="/admin/members" className={s.btnGhost}>목록</Link></div>
      {message && <p className={s.ok}>{message}</p>}
      {error && <p className={s.error}>{error}</p>}
      <div className={s.grid}>
        <section className={s.card}>
          <h2 className={s.cardTitle}>기본정보</h2>
          <p>이메일 {m.email}</p>
          <p>상태 <b>{MEMBER_STATUSES[m.status]}</b>{m.suspended_reason && <span className={s.muted}> — {m.suspended_reason}</span>}</p>
          <p className={s.muted}>가입 {m.created_at?.slice(0, 10)} · 최근접속 {m.last_login_at?.slice(0, 10) ?? '-'}</p>
          <p className={s.muted}>약관 {m.terms_version ?? '-'} 동의 · {m.terms_agreed_at?.slice(0, 10) ?? '-'}</p>
          {writable && (
            <div className={s.actions}>
              {m.status === 'active' && <button type="button" className={`${s.btnDanger} ${s.btnSm}`} onClick={() => setStatus('suspended')}>정지</button>}
              {m.status !== 'active' && <button type="button" className={`${s.btnGhost} ${s.btnSm}`} onClick={() => setStatus('active')}>정상으로</button>}
              {m.status !== 'withdrawn' && <button type="button" className={`${s.btnGhost} ${s.btnSm}`} onClick={() => setStatus('withdrawn')}>탈퇴 처리</button>}
            </div>
          )}
        </section>
        <section className={s.card}>
          <h2 className={s.cardTitle}>학습정보</h2>
          <p>본 단어 <b className={s.num}>{l.terms_viewed.toLocaleString()}</b> · 학습 중 <b className={s.num}>{l.words_tracked.toLocaleString()}</b> · 외운 단어 <b className={s.num}>{l.mastered.toLocaleString()}</b></p>
          <p>퀴즈 정답률 <b>{l.quiz_total ? Math.round((l.quiz_correct / l.quiz_total) * 100) : 0}%</b> <span className={s.muted}>({l.quiz_correct}/{l.quiz_total})</span></p>
          <p className={s.muted}>전체 학습 활동 {l.total_events.toLocaleString()}회</p>
        </section>
      </div>
      <section className={s.card}>
        <h2 className={s.cardTitle}>최근 30일 활동</h2>
        {d.recent.length === 0 ? <p className={s.muted}>최근 30일 활동이 없습니다.</p> : (
          <div style={{ display: 'grid', gap: '0.3rem' }}>
            {d.recent.map((r) => (
              <div key={r.day} style={{ display: 'grid', gridTemplateColumns: '6rem 1fr 3rem', alignItems: 'center', gap: '0.5rem', fontSize: '0.8125rem' }}>
                <span className={s.muted}>{r.day}</span>
                <span style={{ background: '#176b68', height: '0.6rem', borderRadius: 4, width: `${(r.events / max) * 100}%` }} />
                <span className={s.num}>{r.events}</span>
              </div>
            ))}
          </div>
        )}
      </section>
    </div>
  )
}

export default function MemberDetailPage() {
  return <Suspense fallback={null}><Detail /></Suspense>
}
