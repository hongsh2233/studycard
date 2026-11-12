'use client'

import { useCallback, useEffect, useState } from 'react'
import Link from 'next/link'
import { Sparkles } from 'lucide-react'
import { adminApi, AI_ITEM_STATUSES, dt, firstError, type AiJob, type AiJobItem, type StudySet } from '@/lib/adminApi'
import { useRefreshBadges } from '@/components/admin/AdminAuthGuard'
import StatusBadge from '@/components/admin/StatusBadge'
import s from '@/styles/admin.module.css'

// 설계서 18.4 — 단어 목록 → job queue. 상태 QUEUED · GENERATING · REVIEW_REQUIRED · COMPLETED · FAILED. 실패 건만 재시도.
export default function AiBatchPage() {
  const refreshBadges = useRefreshBadges()
  const [words, setWords] = useState('')
  const [setId, setSetId] = useState('')
  const [sets, setSets] = useState<StudySet[]>([])
  const [jobs, setJobs] = useState<AiJob[]>([])
  const [open, setOpen] = useState<{ job: AiJob; items: AiJobItem[] } | null>(null)
  const [keyOk, setKeyOk] = useState(true)
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)

  const loadJobs = useCallback(() => adminApi.ai.jobs().then(({ data }) => setJobs(data?.data ?? [])), [])
  const openJob = useCallback(async (id: number) => {
    const { data } = await adminApi.ai.job(id)
    if (data) setOpen(data)
  }, [])

  useEffect(() => {
    loadJobs()
    adminApi.studySets.list().then(({ data }) => setSets(data?.data ?? []))
    adminApi.settings.get().then(({ data }) => data && setKeyOk(data.ai_key_configured))
  }, [loadJobs])

  // 생성 중인 작업이 있으면 5초마다 새로고침
  useEffect(() => {
    if (!jobs.some((j) => j.queued > 0)) return
    const t = setInterval(() => { loadJobs(); if (open) openJob(open.job.id); refreshBadges() }, 5000)
    return () => clearInterval(t)
  }, [jobs, open, loadJobs, openJob, refreshBadges])

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setBusy(true)
    setError('')
    const { data, error: apiError, errors } = await adminApi.ai.batch(words, setId ? Number(setId) : null)
    setBusy(false)
    if (!data) return setError(firstError(apiError, errors))
    setMessage(data.message)
    setWords('')
    loadJobs()
    openJob(data.job.id)
    refreshBadges()
  }

  async function retry(fn: () => ReturnType<typeof adminApi.ai.retry>) {
    const { data, error: e } = await fn()
    if (!data) return setError(e ?? '')
    setMessage(data.message)
    loadJobs()
    if (open) openJob(open.job.id)
  }

  const count = words.split(/[\n,]+/).map((w) => w.trim()).filter(Boolean).length

  return (
    <div>
      <div className={s.head}><h1 className={s.title}>AI 대량생성</h1></div>
      <p className={s.desc}>단어만 넣으면 품사 · 한국어 뜻 · 쉬운 영영 정의 · 예문 · 해석 · CEFR · 유의어/반의어를 만듭니다. 결과는 <b>자동 게시하지 않고</b> 검수대기로 들어갑니다. 실패한 건은 숨기지 않고 표시하며 실패 건만 다시 시도할 수 있습니다.</p>
      {!keyOk && <p className={s.error}>서버에 AI 키(OPENAI_API_KEY)가 설정되지 않아 모든 생성이 실패합니다. 서버 .env에 키를 넣어 주세요.</p>}
      {message && <p className={s.ok} role="status">{message}</p>}
      {error && <p className={s.error} role="alert">{error}</p>}

      <form className={s.card} onSubmit={submit} style={{ maxWidth: '48rem' }}>
        <div className={s.field}>
          <label className={s.label} htmlFor="words">단어 목록 (줄바꿈 또는 쉼표로, 최대 500개)</label>
          <textarea id="words" className={s.input} rows={8} value={words} onChange={(e) => setWords(e.target.value)} placeholder={'abandon\naccept\nability'} required />
        </div>
        <div className={s.field}><label className={s.label} htmlFor="set">학습세트에도 넣기</label>
          <select id="set" className={s.input} value={setId} onChange={(e) => setSetId(e.target.value)}>
            <option value="">넣지 않음</option>{sets.map((x) => <option key={x.id} value={x.id}>{x.course ? `${x.course.title} › ` : ''}{x.title}</option>)}
          </select></div>
        <button className={s.btn} disabled={busy || count === 0}><Sparkles size={16} aria-hidden />{busy ? '대기열에 넣는 중...' : `${count}개 생성 요청`}</button>
      </form>

      <div className={s.grid2} style={{ alignItems: 'start' }}>
        <section className={s.card}>
          <h2 className={s.cardTitle}>작업 큐</h2>
          <div className={s.tableWrap} style={{ maxHeight: 480 }}>
            <table className={s.table}>
              <thead><tr><th>#</th><th>요청</th><th className={s.num}>대기·생성</th><th className={s.num}>검수 필요</th><th className={s.num}>완료</th><th className={s.num}>실패</th><th /></tr></thead>
              <tbody>
                {jobs.map((j) => (
                  <tr key={j.id} style={open?.job.id === j.id ? { background: 'var(--primary-soft)' } : undefined}>
                    <td className={s.num}>{j.id}</td>
                    <td>{dt(j.created_at)}<div className={s.muted}>{j.user?.name} · {j.total}개</div></td>
                    <td className={s.num}>{j.queued}</td><td className={s.num}>{j.review_required}</td><td className={s.num}>{j.completed}</td>
                    <td className={s.num} style={j.failed ? { color: 'var(--error)', fontWeight: 700 } : undefined}>{j.failed}</td>
                    <td><button type="button" className={`${s.btnGhost} ${s.btnSm}`} onClick={() => openJob(j.id)}>보기</button></td>
                  </tr>
                ))}
                {jobs.length === 0 && <tr><td colSpan={7}>작업이 없습니다.</td></tr>}
              </tbody>
            </table>
          </div>
        </section>
        <section className={s.card}>
          <div className={s.head} style={{ marginBottom: 12 }}>
            <h2 className={s.cardTitle} style={{ margin: 0 }}>{open ? `작업 #${open.job.id} 항목` : '항목'}</h2>
            {open && open.items.some((i) => i.status === 'failed') && <button type="button" className={`${s.btn} ${s.btnSm}`} onClick={() => retry(() => adminApi.ai.retry(open.job.id))}>실패 건만 재시도</button>}
          </div>
          {!open ? <p className={s.muted}>왼쪽에서 작업을 고르세요.</p> : (
            <div className={s.tableWrap} style={{ maxHeight: 480 }}>
              <table className={s.table}>
                <thead><tr><th>단어</th><th>상태</th><th>시도</th><th>오류 / 다음 행동</th></tr></thead>
                <tbody>
                  {open.items.map((i) => (
                    <tr key={i.id}>
                      <td><b>{i.input}</b></td>
                      <td><StatusBadge status={i.status} label={AI_ITEM_STATUSES[i.status]} /></td>
                      <td className={s.num}>{i.attempts}</td>
                      <td>
                        {i.status === 'failed' && <><span style={{ color: 'var(--error)' }}>{i.error}</span> <button type="button" className={`${s.btnGhost} ${s.btnSm}`} onClick={() => retry(() => adminApi.ai.retryItem(i.id))}>재시도</button></>}
                        {i.status === 'review_required' && i.word_id && <Link href={`/admin/review/detail?id=${i.word_id}`} className={s.link}>검수하기 →</Link>}
                        {i.status === 'completed' && i.word_id && <Link href={`/admin/words/edit?id=${i.word_id}`} className={s.link}>게시됨</Link>}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </section>
      </div>
    </div>
  )
}
