'use client'

import { useEffect, useState } from 'react'
import Link from 'next/link'
import { adminApi, OPEN_STATUSES, type Course, type StudySet } from '@/lib/adminApi'
import { useAdminUser } from '@/components/admin/AdminAuthGuard'
import { canWrite } from '@/lib/permissions'
import StatusBadge from '@/components/admin/StatusBadge'
import s from '@/styles/admin.module.css'

// 설계서 20.1 — 학습세트: 제목 · 설명 · 난이도 · 카테고리 · 단어 목록 · 순서 · 게시 상태
export default function StudySetsPage() {
  const writable = canWrite(useAdminUser(), 'content')
  const [courseId, setCourseId] = useState('')
  const [courses, setCourses] = useState<Course[]>([])
  const [rows, setRows] = useState<StudySet[] | null>(null)
  const [error, setError] = useState('')

  useEffect(() => { adminApi.courses.list().then(({ data }) => setCourses(data?.data ?? [])) }, [])
  useEffect(() => {
    adminApi.studySets.list(courseId ? Number(courseId) : undefined).then(({ data, error: e }) => (data ? setRows(data.data) : setError(e ?? '')))
  }, [courseId])

  return (
    <div>
      <div className={s.head}><h1 className={s.title}>학습세트</h1>{writable && <Link href="/admin/study-sets/edit" className={s.btn}>세트 추가</Link>}</div>
      <p className={s.desc}>과정 → 세트 → 단어. 사용자에게는 공개 세트 안의 게시 단어만 나갑니다. 과정 안 세트 순서는 과정 화면에서 드래그로 바꿉니다.</p>
      <div className={s.filters}>
        <select className={s.inputAuto} value={courseId} onChange={(e) => setCourseId(e.target.value)} aria-label="과정">
          <option value="">모든 과정</option>{courses.map((c) => <option key={c.id} value={c.id}>{c.title}</option>)}
        </select>
      </div>
      {error && <p className={s.error}>{error}</p>}
      <div className={s.tableWrap}>
        <table className={s.table}>
          <thead><tr><th>세트</th><th>과정</th><th className={s.num}>순서</th><th>난이도</th><th>카테고리</th><th className={s.num}>단어 수</th><th>상태</th></tr></thead>
          <tbody>
            {rows?.map((x) => (
              <tr key={x.id}>
                <td><Link href={`/admin/study-sets/edit?id=${x.id}`} className={s.link}>{x.title}</Link></td>
                <td>{x.course?.title ?? <span className={s.muted}>단독</span>}</td>
                <td className={s.num}>{x.sequence}</td>
                <td>{x.level ?? '-'}</td>
                <td>{x.category?.name ?? '-'}</td>
                <td className={s.num}>{x.words_count ?? 0}</td>
                <td><StatusBadge status={x.status} label={OPEN_STATUSES[x.status]} /></td>
              </tr>
            ))}
            {rows?.length === 0 && <tr><td colSpan={7}>세트가 없습니다.</td></tr>}
          </tbody>
        </table>
      </div>
    </div>
  )
}
