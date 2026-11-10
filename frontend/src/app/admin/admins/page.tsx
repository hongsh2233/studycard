'use client'

import { useEffect, useState } from 'react'
import Link from 'next/link'
import { adminApi, ADMIN_MENU_OPTIONS, ROLE_LABELS, type AdminUser } from '@/lib/adminApi'
import s from '@/styles/admin.module.css'

const MENU_LABELS = Object.fromEntries(ADMIN_MENU_OPTIONS.map((o) => [o.value, o.label]))

export default function AdminsPage() {
  const [admins, setAdmins] = useState<AdminUser[] | null>(null)
  const [error, setError] = useState('')

  useEffect(() => {
    adminApi.admins.list().then(({ data, error: e }) => (data ? setAdmins(data.data) : setError(e ?? '')))
  }, [])

  return (
    <div>
      <div className={s.head}><h1 className={s.title}>관리자 계정</h1><Link href="/admin/admins/edit" className={s.btn}>관리자 추가</Link></div>
      {error && <p className={s.error}>{error}</p>}
      <div className={s.tableWrap}>
        <table className={s.table}>
          <thead><tr><th>이름</th><th>이메일</th><th>등급</th><th>메뉴 권한</th><th>최근 로그인</th></tr></thead>
          <tbody>
            {admins?.map((a) => (
              <tr key={a.id}>
                <td><Link href={`/admin/admins/edit?id=${a.id}`} className={s.link}>{a.name}</Link></td>
                <td>{a.email}</td>
                <td>{ROLE_LABELS[a.role]}</td>
                <td>{a.role === 'superadmin' ? '전체' : (a.allowed_menus ?? []).map((m) => MENU_LABELS[m] ?? m).join(', ')}</td>
                <td>{a.last_login_at?.slice(0, 16).replace('T', ' ')}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  )
}
