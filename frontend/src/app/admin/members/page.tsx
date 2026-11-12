'use client'

import { useCallback, useEffect, useState } from 'react'
import Link from 'next/link'
import { adminApi, CEFR, dt, MEMBER_STATUSES, type AdminPaginationMeta, type MemberRow } from '@/lib/adminApi'
import Pagination from '@/components/admin/Pagination'
import StatusBadge from '@/components/admin/StatusBadge'
import s from '@/styles/admin.module.css'

const EMPTY = { q: '', status: '', level: '', joined_from: '', joined_to: '', login_from: '', login_to: '', inactive7: false }

// 설계서 14.1 — 컬럼: 회원번호 · 이름/닉네임 · 이메일 · 가입일 · 최근접속 · 레벨 · 오늘 목표 · 누적 학습 · 정답률 · 상태
// 검색: 이름 · 이메일 · 회원번호 / 필터: 상태 · 가입일 · 최근접속 · 학습레벨 · 7일 미접속
export default function MembersPage() {
  const [filters, setFilters] = useState(EMPTY)
  const [query, setQuery] = useState({ ...EMPTY, page: 1 })
  const [rows, setRows] = useState<MemberRow[]>([])
  const [meta, setMeta] = useState<AdminPaginationMeta | null>(null)
  const [error, setError] = useState('')

  const load = useCallback(async () => {
    const { data, error: e } = await adminApi.members.list(query)
    if (!data) return setError(e ?? '')
    setRows(data.data)
    setMeta(data.meta)
  }, [query])

  useEffect(() => { load() }, [load])
  const set = (k: keyof typeof EMPTY) => (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) => setFilters({ ...filters, [k]: e.target.value })

  return (
    <div>
      <div className={s.head}><h1 className={s.title}>회원관리</h1></div>
      <form className={s.card} onSubmit={(e) => { e.preventDefault(); setQuery({ ...filters, page: 1 }) }}>
        <div className={s.filters} style={{ marginBottom: 8 }}>
          <input className={s.inputAuto} style={{ minWidth: '18rem' }} value={filters.q} onChange={set('q')} placeholder="검색: 이름 / 이메일 / 회원번호" aria-label="검색" />
          <select className={s.inputAuto} value={filters.status} onChange={set('status')} aria-label="상태">
            <option value="">모든 상태</option>{Object.entries(MEMBER_STATUSES).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
          </select>
          <select className={s.inputAuto} value={filters.level} onChange={set('level')} aria-label="학습레벨">
            <option value="">모든 레벨</option>{CEFR.map((l) => <option key={l} value={l}>{l}</option>)}
          </select>
          <label className={s.check} style={{ margin: 0 }}><input type="checkbox" checked={filters.inactive7} onChange={(e) => setFilters({ ...filters, inactive7: e.target.checked })} /> 7일 미접속</label>
        </div>
        <div className={s.filters} style={{ marginBottom: 0 }}>
          <span className={s.muted}>가입일</span>
          <input type="date" className={s.inputAuto} value={filters.joined_from} onChange={set('joined_from')} aria-label="가입일 시작" />~
          <input type="date" className={s.inputAuto} value={filters.joined_to} onChange={set('joined_to')} aria-label="가입일 끝" />
          <span className={s.muted} style={{ marginLeft: 12 }}>최근접속</span>
          <input type="date" className={s.inputAuto} value={filters.login_from} onChange={set('login_from')} aria-label="최근접속 시작" />~
          <input type="date" className={s.inputAuto} value={filters.login_to} onChange={set('login_to')} aria-label="최근접속 끝" />
          <button className={s.btn}>찾기</button>
          <button type="button" className={s.btnGhost} onClick={() => { setFilters(EMPTY); setQuery({ ...EMPTY, page: 1 }) }}>초기화</button>
        </div>
      </form>
      {error && <p className={s.error}>{error}</p>}
      <div className={s.tableWrap}>
        <table className={s.table}>
          <thead><tr><th className={s.num}>회원번호</th><th>닉네임</th><th>이메일</th><th>가입일</th><th>최근접속</th><th>레벨</th><th className={s.num}>오늘 목표</th><th className={s.num}>누적 학습</th><th className={s.num}>정답률</th><th>상태</th></tr></thead>
          <tbody>
            {rows.map((m) => (
              <tr key={m.id}>
                <td className={s.num}>{m.id}</td>
                <td><Link href={`/admin/members/detail?id=${m.id}`} className={s.link}>{m.nickname ?? '-'}</Link></td>
                <td>{m.email}</td>
                <td>{dt(m.created_at, 10)}</td>
                <td>{dt(m.last_login_at, 10)}</td>
                <td>{m.level ?? '-'}</td>
                <td className={s.num}>{m.daily_goal ?? '-'}</td>
                <td className={s.num}>{m.total_words.toLocaleString()}</td>
                <td className={s.num}>{m.accuracy === null ? '-' : `${m.accuracy}%`}</td>
                <td><StatusBadge status={m.status} label={MEMBER_STATUSES[m.status] ?? m.status} /></td>
              </tr>
            ))}
            {meta && rows.length === 0 && <tr><td colSpan={10}>조건에 맞는 회원이 없습니다.</td></tr>}
          </tbody>
        </table>
      </div>
      {meta && <Pagination meta={meta} onPage={(page) => setQuery({ ...query, page })} />}
    </div>
  )
}
