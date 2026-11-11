'use client'

import { useCallback, useEffect, useState } from 'react'
import Link from 'next/link'
import { adminApi, MEMBER_STATUSES, type AdminPaginationMeta, type MemberRow } from '@/lib/adminApi'
import Pagination from '@/components/admin/Pagination'
import s from '@/styles/admin.module.css'

// 설계서 11장 — 회원 상태와 학습 이력
export default function MembersPage() {
  const [filters, setFilters] = useState({ q: '', status: '', inactive7: 0 })
  const [query, setQuery] = useState({ q: '', status: '', inactive7: 0, page: 1 })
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

  return (
    <div>
      <div className={s.head}><h1 className={s.title}>회원관리</h1></div>
      <p className={s.desc}>가입은 약관 동의 · 이메일 · 비밀번호 · 닉네임만 받습니다.</p>
      <form className={s.filters} onSubmit={(e) => { e.preventDefault(); setQuery({ ...filters, page: 1 }) }}>
        <input className={s.inputAuto} value={filters.q} onChange={(e) => setFilters({ ...filters, q: e.target.value })} placeholder="닉네임 / 이메일 / 회원번호" aria-label="검색" />
        <select className={s.inputAuto} value={filters.status} onChange={(e) => setFilters({ ...filters, status: e.target.value })} aria-label="상태">
          <option value="">모든 상태</option>
          {Object.entries(MEMBER_STATUSES).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
        </select>
        <label className={s.check} style={{ margin: 0 }}><input type="checkbox" checked={!!filters.inactive7} onChange={(e) => setFilters({ ...filters, inactive7: e.target.checked ? 1 : 0 })} /> 7일 미접속</label>
        <button className={s.btnGhost}>찾기</button>
      </form>
      {error && <p className={s.error}>{error}</p>}
      <div className={s.tableWrap}>
        <table className={s.table}>
          <thead><tr><th>번호</th><th>닉네임</th><th>이메일</th><th>가입일</th><th>최근접속</th><th>학습 활동</th><th>상태</th></tr></thead>
          <tbody>
            {rows.map((m) => (
              <tr key={m.id}>
                <td className={s.num}>{m.id}</td>
                <td><Link href={`/admin/members/detail?id=${m.id}`} className={s.link}>{m.nickname ?? '-'}</Link></td>
                <td>{m.email}</td>
                <td>{m.created_at?.slice(0, 10)}</td>
                <td>{m.last_login_at?.slice(0, 10) ?? '-'}</td>
                <td className={s.num}>{m.activity.toLocaleString()}</td>
                <td><span className={m.status === 'active' ? s.pillOk : m.status === 'suspended' ? s.pillWarn : s.pillOff}>{MEMBER_STATUSES[m.status]}</span></td>
              </tr>
            ))}
            {meta && rows.length === 0 && <tr><td colSpan={7}>회원이 없습니다.</td></tr>}
          </tbody>
        </table>
      </div>
      {meta && <Pagination meta={meta} onPage={(page) => setQuery({ ...query, page })} />}
    </div>
  )
}
