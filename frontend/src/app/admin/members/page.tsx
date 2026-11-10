'use client'

import { useCallback, useEffect, useState } from 'react'
import { adminApi, type AdminPaginationMeta, type AdminUser } from '@/lib/adminApi'
import Pagination from '@/components/admin/Pagination'
import s from '@/styles/admin.module.css'

type Member = Pick<AdminUser, 'id' | 'name' | 'email' | 'created_at' | 'last_login_at'>

export default function MembersPage() {
  const [q, setQ] = useState('')
  const [query, setQuery] = useState({ q: '', page: 1 })
  const [rows, setRows] = useState<Member[]>([])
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
      <div className={s.head}><h1 className={s.title}>회원 관리</h1></div>
      <p className={s.desc}>앱 회원 목록입니다. 가입·학습 기록은 앱(FE)이 정해지면 연결합니다.</p>
      <form className={s.filters} onSubmit={(e) => { e.preventDefault(); setQuery({ q, page: 1 }) }}>
        <input className={s.inputAuto} value={q} onChange={(e) => setQ(e.target.value)} placeholder="이름·이메일 검색" aria-label="검색" />
        <button className={s.btnGhost}>찾기</button>
      </form>
      {error && <p className={s.error}>{error}</p>}
      <div className={s.tableWrap}>
        <table className={s.table}>
          <thead><tr><th>이름</th><th>이메일</th><th>가입일</th><th>최근 로그인</th></tr></thead>
          <tbody>
            {rows.map((m) => (
              <tr key={m.id}><td>{m.name}</td><td>{m.email}</td><td>{m.created_at?.slice(0, 10)}</td><td>{m.last_login_at?.slice(0, 16).replace('T', ' ')}</td></tr>
            ))}
            {meta && rows.length === 0 && <tr><td colSpan={4}>회원이 없습니다.</td></tr>}
          </tbody>
        </table>
      </div>
      {meta && <Pagination meta={meta} onPage={(page) => setQuery({ ...query, page })} />}
    </div>
  )
}
