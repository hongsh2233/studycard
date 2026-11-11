'use client'

import { useEffect, useState } from 'react'
import Link from 'next/link'
import { adminApi, LANGUAGES, SET_STATUSES, type Course } from '@/lib/adminApi'
import { useAdminUser } from '@/components/admin/AdminAuthGuard'
import { canWrite } from '@/lib/permissions'
import s from '@/styles/admin.module.css'

// 설계서 13장 — 과정 → 세트 → 단어
export default function CoursesPage() {
  const writable = canWrite(useAdminUser(), 'content')
  const [rows, setRows] = useState<Course[] | null>(null)
  const [error, setError] = useState('')

  useEffect(() => { adminApi.courses.list().then(({ data, error: e }) => (data ? setRows(data.data) : setError(e ?? ''))) }, [])

  return (
    <div>
      <div className={s.head}><h1 className={s.title}>학습과정</h1>{writable && <Link href="/admin/courses/edit" className={s.btn}>과정 추가</Link>}</div>
      <p className={s.desc}>과정 → 학습세트 → 단어로 묶습니다. 회원 레벨에 맞는 과정이 자동 배정됩니다(앱 연결 후).</p>
      {error && <p className={s.error}>{error}</p>}
      <div className={s.tableWrap}>
        <table className={s.table}>
          <thead><tr><th>과정명</th><th>언어</th><th>대상 레벨</th><th>세트 수</th><th>순서</th><th>상태</th></tr></thead>
          <tbody>
            {rows?.map((c) => (
              <tr key={c.id}>
                <td><Link href={`/admin/courses/edit?id=${c.id}`} className={s.link}>{c.name}</Link></td>
                <td>{LANGUAGES[c.language] ?? c.language}</td>
                <td>{c.target_level}</td>
                <td className={s.num}>{c.study_sets_count ?? 0}</td>
                <td className={s.num}>{c.sort_order}</td>
                <td><span className={c.status === 'published' ? s.pillOk : c.status === 'hidden' ? s.pillOff : s.pill}>{SET_STATUSES[c.status]}</span></td>
              </tr>
            ))}
            {rows?.length === 0 && <tr><td colSpan={6}>과정이 없습니다.</td></tr>}
          </tbody>
        </table>
      </div>
    </div>
  )
}
