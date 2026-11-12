'use client'

import { Suspense, useCallback, useEffect, useState } from 'react'
import Link from 'next/link'
import { useSearchParams } from 'next/navigation'
import { adminApi, DEFINITION_MODES, dt, FONT_SIZES, MEMBER_STATUSES, PRONUNCIATION_MODES, PROVIDERS, type MemberDetail } from '@/lib/adminApi'
import { useAdminUser } from '@/components/admin/AdminAuthGuard'
import { canWrite } from '@/lib/permissions'
import StatusBadge from '@/components/admin/StatusBadge'
import { useConfirm } from '@/components/admin/ConfirmDialog'
import s from '@/styles/admin.module.css'

const PURPOSES: Record<string, string> = { travel: '여행 영어', daily: '생활 영어', hobby: '취미', exam: '시험 준비', brain: '두뇌 운동', etc: '기타' }

// 설계서 14.2 — 기본정보 · 학습정보 · 설정 · 최근 30일 활동 / 관리 액션: 정지 · 해제 · 학습 초기화 · 비밀번호 재설정 안내 · 탈퇴 처리
// 위험 액션은 재확인 모달 + 감사로그.
function Detail() {
  const id = Number(useSearchParams().get('id'))
  const writable = canWrite(useAdminUser(), 'members')
  const [d, setD] = useState<MemberDetail | null>(null)
  const [courseId, setCourseId] = useState('')
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [dialog, confirm] = useConfirm()

  const load = useCallback(async () => {
    const { data, error: e } = await adminApi.members.get(id)
    if (!data) return setError(e ?? '')
    setD(data)
    setCourseId(data.member.course_assigned_by === 'admin' && data.member.course_id ? String(data.member.course_id) : '')
  }, [id])

  useEffect(() => { load() }, [load])

  async function run(fn: () => Promise<{ data: { message: string } | null; error: string | null }>) {
    setError('')
    const { data, error: e } = await fn()
    if (!data) return setError(e ?? '')
    setMessage(data.message)
    load()
  }

  if (!d) return error ? <p className={s.error}>{error}</p> : <p className={s.muted}>불러오는 중...</p>
  const m = d.member
  const l = d.learning
  const p = d.preference
  const name = m.nickname ?? m.email
  const max = Math.max(1, ...d.recent.map((r) => r.events))

  const actions = {
    suspend: async () => {
      const r = await confirm({ title: '회원 정지', message: <>{name} 님을 정지합니다. 로그인과 학습이 바로 막힙니다.</>, confirmLabel: '정지', danger: true, reasonLabel: '정지 사유', reasonRequired: true })
      if (r) run(() => adminApi.members.setStatus(id, 'suspended', r.reason))
    },
    activate: async () => {
      if (await confirm({ title: '정지 해제', message: <>{name} 님을 정상 상태로 되돌립니다.</>, confirmLabel: '해제' })) run(() => adminApi.members.setStatus(id, 'active'))
    },
    withdraw: async () => {
      if (await confirm({ title: '탈퇴 처리', message: <>{name} 님을 탈퇴 처리합니다. 로그인이 막히고, 데이터는 탈퇴 데이터 보존 정책에 따라 보관됩니다.</>, confirmLabel: '탈퇴 처리', danger: true, typeToConfirm: '탈퇴' })) run(() => adminApi.members.setStatus(id, 'withdrawn'))
    },
    reset: async () => {
      if (await confirm({ title: '학습 데이터 초기화', message: <>{name} 님의 복습 상태 · 학습 기록 · 세션을 모두 지웁니다. 되돌릴 수 없습니다.</>, confirmLabel: '초기화', danger: true, typeToConfirm: '초기화' })) run(() => adminApi.members.resetStudy(id))
    },
    password: async () => {
      if (await confirm({ title: '비밀번호 재설정 안내', message: <>{m.email} 로 비밀번호 재설정 링크를 보냅니다.</>, confirmLabel: '보내기' })) run(() => adminApi.members.passwordReset(id))
    },
    course: async () => {
      const title = d.courses.find((c) => String(c.id) === courseId)?.title
      if (await confirm({ title: '과정 배정', message: courseId ? <>{name} 님에게 “{title}” 과정을 지정합니다.</> : <>레벨 기반 자동 배정으로 되돌립니다.</>, confirmLabel: '배정' })) {
        run(() => adminApi.members.assignCourse(id, courseId ? Number(courseId) : null))
      }
    },
  }

  return (
    <div>
      {dialog}
      <div className={s.head}>
        <h1 className={s.title}>{name} <span className={s.muted}>#{m.id}</span></h1>
        <div className={s.actions}><StatusBadge status={m.status} label={MEMBER_STATUSES[m.status]} /><Link href="/admin/members" className={s.btnGhost}>목록</Link></div>
      </div>
      {message && <p className={s.ok} role="status">{message}</p>}
      {error && <p className={s.error} role="alert">{error}</p>}
      <div className={s.grid}>
        <section className={s.card}>
          <h2 className={s.cardTitle}>기본정보</h2>
          <dl className={s.dl}>
            <dt>ID</dt><dd>{m.id}</dd>
            <dt>이메일</dt><dd>{m.email}</dd>
            <dt>가입방식</dt><dd>{PROVIDERS[m.provider] ?? m.provider}</dd>
            <dt>가입일</dt><dd>{dt(m.created_at)}</dd>
            <dt>최근 로그인</dt><dd>{dt(m.last_login_at)}</dd>
            <dt>상태</dt><dd>{MEMBER_STATUSES[m.status]}{m.suspended_reason && <span className={s.muted}> — {m.suspended_reason}</span>}</dd>
            <dt>약관</dt><dd>{m.terms_version ?? '-'} · {dt(m.terms_agreed_at, 10)}</dd>
          </dl>
        </section>
        <section className={s.card}>
          <h2 className={s.cardTitle}>학습정보</h2>
          <dl className={s.dl}>
            <dt>수준</dt><dd>{m.level ?? '온보딩 전'}{p.purpose && <span className={s.muted}> · {PURPOSES[p.purpose] ?? p.purpose}</span>}</dd>
            <dt>하루 목표</dt><dd>{l.daily_goal}단어</dd>
            <dt>총 학습단어</dt><dd>{l.total_words.toLocaleString()} <span className={s.muted}>(외움 {l.mastered})</span></dd>
            <dt>총 복습단어</dt><dd>{l.total_reviews.toLocaleString()}</dd>
            <dt>정답률</dt><dd>{l.accuracy === null ? '-' : `${l.accuracy}%`}</dd>
            <dt>연속학습</dt><dd>{l.streak.current}일</dd>
            <dt>최장 연속학습</dt><dd>{l.streak.longest}일</dd>
            <dt>학습과정</dt><dd>{m.course?.title ?? '-'} <span className={s.muted}>{m.course_assigned_by === 'admin' ? '(관리자 지정)' : m.course_assigned_by === 'auto' ? '(자동 배정)' : ''}</span></dd>
          </dl>
        </section>
        <section className={s.card}>
          <h2 className={s.cardTitle}>설정</h2>
          <dl className={s.dl}>
            <dt>뜻 표시</dt><dd>{DEFINITION_MODES[p.definition_mode]}{!p.can_change_definition_mode && <span className={s.muted}> (관리자 고정)</span>}</dd>
            <dt>발음</dt><dd>{PRONUNCIATION_MODES[p.pronunciation_mode]}{!p.can_change_pronunciation_mode && <span className={s.muted}> (관리자 고정)</span>}</dd>
            <dt>알림</dt><dd>{p.notification_time ?? '끔'}</dd>
            <dt>글자크기</dt><dd>{FONT_SIZES[p.font_size]}</dd>
            <dt>모션 줄이기</dt><dd>{p.reduce_motion ? '켬' : '끔'}</dd>
            <dt>자동 음성</dt><dd>{p.auto_play_audio ? '켬' : '끔'}</dd>
            <dt>잠금화면 카드</dt><dd>{p.lock_screen_enabled ? '켬' : '끔'}</dd>
          </dl>
        </section>
      </div>

      <section className={s.card}>
        <h2 className={s.cardTitle}>최근 30일 활동</h2>
        {d.recent.length === 0 ? <p className={s.muted}>최근 30일 활동이 없습니다.</p> : (
          <div style={{ display: 'grid', gap: 6 }}>
            {d.recent.map((r) => (
              <div key={r.day} style={{ display: 'grid', gridTemplateColumns: '7rem 1fr 7rem', alignItems: 'center', gap: 12, fontSize: '0.875rem' }}>
                <span className={s.muted}>{r.day}</span>
                <span className={s.bar} style={{ width: `${(r.events / max) * 100}%` }} />
                <span className={s.num}>{r.events}회{r.wrong ? ` · 오답 ${r.wrong}` : ''}</span>
              </div>
            ))}
          </div>
        )}
      </section>

      {writable && (
        <section className={s.card}>
          <h2 className={s.cardTitle}>관리 액션</h2>
          <div className={s.actions} style={{ marginBottom: 16 }}>
            {m.status === 'active' && <button type="button" className={s.btnDanger} onClick={actions.suspend}>정지</button>}
            {(m.status === 'suspended' || m.status === 'withdrawn') && <button type="button" className={s.btnGhost} onClick={actions.activate}>정지 해제</button>}
            <button type="button" className={s.btnGhost} onClick={actions.reset}>학습 데이터 초기화</button>
            {m.provider === 'email' && <button type="button" className={s.btnGhost} onClick={actions.password}>비밀번호 재설정 안내</button>}
            {m.status !== 'withdrawn' && <button type="button" className={s.btnDanger} onClick={actions.withdraw}>탈퇴 처리</button>}
          </div>
          <div className={s.actions}>
            <label className={s.label} htmlFor="course" style={{ margin: 0 }}>과정 배정</label>
            <select id="course" className={s.inputAuto} value={courseId} onChange={(e) => setCourseId(e.target.value)}>
              <option value="">레벨 기반 자동 배정</option>{d.courses.map((c) => <option key={c.id} value={c.id}>{c.title}{c.level ? ` (${c.level})` : ''}</option>)}
            </select>
            <button type="button" className={`${s.btn} ${s.btnSm}`} onClick={actions.course}>배정</button>
          </div>
        </section>
      )}
    </div>
  )
}

export default function MemberDetailPage() {
  return <Suspense fallback={null}><Detail /></Suspense>
}
