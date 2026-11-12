'use client'

import { useEffect, useState } from 'react'
import Link from 'next/link'
import { adminApi, OPEN_STATUSES, type Course } from '@/lib/adminApi'
import { useAdminUser } from '@/components/admin/AdminAuthGuard'
import { canWrite } from '@/lib/permissions'
import StatusBadge from '@/components/admin/StatusBadge'
import s from '@/styles/admin.module.css'

// 설계서 16·20.2장 — 학습과정: 과정 → 세트 → 단어. 온보딩 레벨에 맞는 공개 과정이 자동 배정된다.
export default function CoursesPage() {
  const writable = canWrite(useAdminUser(), 'content')
  const [rows, setRows] = useState<Course[] | null>(null)
  const [error, setError] = useState('')

  useEffect(() => { adminApi.courses.list().then(({ data, error: e }) => (data ? setRows(data.data) : setError(e ?? ''))) }, [])

  return (
    <div>
      <div className={s.head}><h1 className={s.title}>학습과정</h1>{writable && <Link href="/admin/courses/edit" className={s.btn}>과정 추가</Link>}</div>
      <p className={s.desc}>회원이 온보딩에서 고른 수준(→ CEFR)과 대상 레벨이 같은 <b>공개</b> 과정이 자동 배정됩니다. 없으면 서비스 설정의 기본 과정, 그것도 없으면 첫 공개 과정. 회원 상세에서 특정 과정을 지정할 수도 있습니다.</p>
      {error && <p className={s.error}>{error}</p>}
      <div className={s.tableWrap}>
        <table className={s.table}>
          <thead><tr><th>커버</th><th>과정명</th><th>대상 레벨</th><th className={s.num}>세트 수</th><th className={s.num}>순서</th><th>상태</th></tr></thead>
          <tbody>
            {rows?.map((c) => (
              <tr key={c.id}>
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <td style={{ width: 72 }}>{c.cover_url ? <img src={c.cover_url} alt="" style={{ width: 56, height: 40, objectFit: 'cover', borderRadius: 6 }} /> : <span className={s.muted}>-</span>}</td>
                <td><Link href={`/admin/courses/edit?id=${c.id}`} className={s.link}>{c.title}</Link></td>
                <td>{c.level ?? '-'}</td>
                <td className={s.num}>{c.study_sets_count ?? 0}</td>
                <td className={s.num}>{c.sort_order}</td>
                <td><StatusBadge status={c.status} label={OPEN_STATUSES[c.status]} /></td>
              </tr>
            ))}
            {rows?.length === 0 && <tr><td colSpan={6}>과정이 없습니다.</td></tr>}
          </tbody>
        </table>
      </div>
    </div>
  )
}
