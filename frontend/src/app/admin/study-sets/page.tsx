'use client'

import { useEffect, useState } from 'react'
import Link from 'next/link'
import { adminApi, LANGUAGES, SET_STATUSES, type StudySet } from '@/lib/adminApi'
import { useAdminUser } from '@/components/admin/AdminAuthGuard'
import { canWrite } from '@/lib/permissions'
import s from '@/styles/admin.module.css'

export default function StudySetsPage() {
  const writable = canWrite(useAdminUser(), 'content')
  const [rows, setRows] = useState<StudySet[] | null>(null)
  const [error, setError] = useState('')

  useEffect(() => { adminApi.studySets.list().then(({ data, error: e }) => (data ? setRows(data.data) : setError(e ?? ''))) }, [])

  return (
    <div>
      <div className={s.head}><h1 className={s.title}>학습세트</h1>{writable && <Link href="/admin/study-sets/edit" className={s.btn}>세트 추가</Link>}</div>
      {error && <p className={s.error}>{error}</p>}
      <div className={s.tableWrap}>
        <table className={s.table}>
          <thead><tr><th>세트</th><th>과정</th><th>언어</th><th>단어 수</th><th>순서</th><th>상태</th></tr></thead>
          <tbody>
            {rows?.map((x) => (
              <tr key={x.id}>
                <td><Link href={`/admin/study-sets/edit?id=${x.id}`} className={s.link}>{x.name}</Link></td>
                <td>{x.course?.name ?? <span className={s.muted}>단독</span>}</td>
                <td>{LANGUAGES[x.language] ?? x.language}</td>
                <td className={s.num}>{x.terms_count ?? 0}</td>
                <td className={s.num}>{x.sort_order}</td>
                <td><span className={x.status === 'published' ? s.pillOk : x.status === 'hidden' ? s.pillOff : s.pill}>{SET_STATUSES[x.status]}</span></td>
              </tr>
            ))}
            {rows?.length === 0 && <tr><td colSpan={6}>학습세트가 없습니다.</td></tr>}
          </tbody>
        </table>
      </div>
    </div>
  )
}
