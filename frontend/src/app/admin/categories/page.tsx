'use client'

import { useCallback, useEffect, useState } from 'react'
import Link from 'next/link'
import { adminApi, firstError, type Category } from '@/lib/adminApi'
import { useAdminUser } from '@/components/admin/AdminAuthGuard'
import { canWrite } from '@/lib/permissions'
import { useConfirm } from '@/components/admin/ConfirmDialog'
import s from '@/styles/admin.module.css'

type Draft = { name: string; parent_id: string; sort_order: number }
const blank: Draft = { name: '', parent_id: '', sort_order: 0 }

// 설계서 4.2 콘텐츠관리 · 카테고리 — Category { name, parentId?, sortOrder }. 단어·CSV·세트가 이 목록을 쓴다.
export default function CategoriesPage() {
  const writable = canWrite(useAdminUser(), 'content')
  const [rows, setRows] = useState<Category[]>([])
  const [editing, setEditing] = useState<number | 'new' | null>(null)
  const [draft, setDraft] = useState<Draft>(blank)
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [dialog, confirm] = useConfirm()

  const load = useCallback(() => adminApi.categories.list().then(({ data, error: e }) => (data ? setRows(data.data) : setError(e ?? ''))), [])
  useEffect(() => { load() }, [load])

  async function save(e: React.FormEvent) {
    e.preventDefault()
    setError('')
    const id = editing === 'new' ? null : editing
    const { data, error: apiError, errors } = await adminApi.categories.save(id, { name: draft.name.trim(), parent_id: draft.parent_id ? Number(draft.parent_id) : null, sort_order: draft.sort_order })
    if (!data) return setError(firstError(apiError, errors))
    setMessage(data.message)
    setEditing(null)
    load()
  }

  async function remove(c: Category) {
    if (!(await confirm({ title: '카테고리 삭제', message: `“${c.name}”을(를) 지웁니다.`, confirmLabel: '삭제', danger: true }))) return
    const { data, error: e } = await adminApi.categories.remove(c.id)
    if (!data) return setError(e ?? '')
    setMessage(data.message)
    load()
  }

  const form = (
    <form onSubmit={save} className={s.actions} style={{ flexWrap: 'nowrap' }}>
      <input className={s.input} aria-label="카테고리명" placeholder="예: 생활" value={draft.name} onChange={(e) => setDraft({ ...draft, name: e.target.value })} required maxLength={40} autoFocus />
      <select className={s.inputAuto} aria-label="상위 카테고리" value={draft.parent_id} onChange={(e) => setDraft({ ...draft, parent_id: e.target.value })}>
        <option value="">상위 없음</option>{rows.filter((r) => r.id !== editing).map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}
      </select>
      <input className={s.inputAuto} style={{ width: '6rem' }} type="number" min={0} aria-label="순서" value={draft.sort_order} onChange={(e) => setDraft({ ...draft, sort_order: Number(e.target.value) })} />
      <button className={`${s.btn} ${s.btnSm}`}>저장</button>
      <button type="button" className={`${s.btnGhost} ${s.btnSm}`} onClick={() => setEditing(null)}>취소</button>
    </form>
  )

  return (
    <div>
      {dialog}
      <div className={s.head}>
        <h1 className={s.title}>카테고리</h1>
        {writable && editing !== 'new' && <button type="button" className={s.btn} onClick={() => { setDraft(blank); setEditing('new') }}>카테고리 추가</button>}
      </div>
      <p className={s.desc}>단어 등록·CSV 등록·학습세트에서 고르는 목록입니다. CSV의 category 열은 여기 이름과 같아야 합니다.</p>
      {message && <p className={s.ok} role="status">{message}</p>}
      {error && <p className={s.error} role="alert">{error}</p>}
      {editing === 'new' && <section className={s.card}>{form}</section>}
      <div className={s.tableWrap}>
        <table className={s.table}>
          <thead><tr><th>이름</th><th>상위</th><th className={s.num}>순서</th><th className={s.num}>단어 수</th><th /></tr></thead>
          <tbody>
            {rows.map((c) => editing === c.id ? (
              <tr key={c.id}><td colSpan={5}>{form}</td></tr>
            ) : (
              <tr key={c.id}>
                <td><b>{c.name}</b></td>
                <td>{c.parent?.name ?? '-'}</td>
                <td className={s.num}>{c.sort_order}</td>
                <td className={s.num}><Link href={`/admin/words?category_id=${c.id}`} className={s.link}>{c.words_count ?? 0}</Link></td>
                <td>{writable && <div className={s.actions}>
                  <button type="button" className={`${s.btnGhost} ${s.btnSm}`} onClick={() => { setDraft({ name: c.name, parent_id: c.parent_id ? String(c.parent_id) : '', sort_order: c.sort_order }); setEditing(c.id) }}>수정</button>
                  <button type="button" className={`${s.btnDanger} ${s.btnSm}`} onClick={() => remove(c)}>삭제</button>
                </div>}</td>
              </tr>
            ))}
            {rows.length === 0 && <tr><td colSpan={5}>카테고리가 없습니다. 먼저 만들어야 단어를 검수요청·게시할 수 있습니다.</td></tr>}
          </tbody>
        </table>
      </div>
    </div>
  )
}
