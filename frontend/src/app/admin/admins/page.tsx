'use client'

import { useEffect, useState } from 'react'
import Link from 'next/link'
import { adminApi, dt, MEMBER_STATUSES, ROLE_LABELS, type AdminUser } from '@/lib/adminApi'
import StatusBadge from '@/components/admin/StatusBadge'
import s from '@/styles/admin.module.css'

// 설계서 15장 — 관리자 권한(RBAC) 표
const RBAC: [string, string, string, string, string][] = [
  ['대시보드', 'O', 'O', 'O', 'O'],
  ['회원 수정', 'O', 'X', 'O', 'X'],
  ['콘텐츠 작성/수정', 'O', 'O', 'X', 'X'],
  ['콘텐츠 게시·승인', 'O', 'O (서비스 설정에 따라)', 'X', 'X'],
  ['공지·푸시', 'O', '조회', 'O', '조회'],
  ['서비스 설정', 'O', '조회', '조회', '조회'],
  ['관리자 권한', 'O', 'X', 'X', 'X'],
  ['감사로그', 'O', '조회', '조회', '조회'],
]

export default function AdminsPage() {
  const [admins, setAdmins] = useState<AdminUser[] | null>(null)
  const [error, setError] = useState('')

  useEffect(() => {
    adminApi.admins.list().then(({ data, error: e }) => (data ? setAdmins(data.data) : setError(e ?? '')))
  }, [])

  return (
    <div>
      <div className={s.head}><h1 className={s.title}>관리자/권한</h1><Link href="/admin/admins/edit" className={s.btn}>관리자 추가</Link></div>
      {error && <p className={s.error}>{error}</p>}
      <div className={s.tableWrap} style={{ marginBottom: 24 }}>
        <table className={s.table}>
          <thead><tr><th>이름</th><th>이메일</th><th>역할</th><th>상태</th><th>최근 로그인</th></tr></thead>
          <tbody>
            {admins?.map((a) => (
              <tr key={a.id}>
                <td><Link href={`/admin/admins/edit?id=${a.id}`} className={s.link}>{a.name}</Link></td>
                <td>{a.email}</td>
                <td>{ROLE_LABELS[a.role]}</td>
                <td><StatusBadge status={a.status} label={MEMBER_STATUSES[a.status] ?? a.status} /></td>
                <td>{dt(a.last_login_at)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <section className={s.card}>
        <h2 className={s.cardTitle}>역할별 권한</h2>
        <table className={s.table}>
          <thead><tr><th>기능</th><th>최고관리자</th><th>콘텐츠 관리자</th><th>회원 관리자</th><th>조회 전용</th></tr></thead>
          <tbody>{RBAC.map(([f, ...v]) => <tr key={f}><td><b>{f}</b></td>{v.map((x, i) => <td key={i} style={{ color: x === 'X' ? 'var(--text-2)' : undefined }}>{x}</td>)}</tr>)}</tbody>
        </table>
      </section>
    </div>
  )
}
