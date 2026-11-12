'use client'

import { Suspense, useCallback, useEffect, useState } from 'react'
import Link from 'next/link'
import { useSearchParams } from 'next/navigation'
import { adminApi, CEFR, WORD_SOURCES, WORD_STATUSES, type AdminPaginationMeta, type Category, type WordRow } from '@/lib/adminApi'
import { useAdminUser, useRefreshBadges } from '@/components/admin/AdminAuthGuard'
import { canPublish, canWrite } from '@/lib/permissions'
import Pagination from '@/components/admin/Pagination'
import StatusBadge from '@/components/admin/StatusBadge'
import { useConfirm } from '@/components/admin/ConfirmDialog'
import s from '@/styles/admin.module.css'

// 설계서 16장 — 콘텐츠관리 · 단어: 검색(단어/뜻/태그) · CSV 업로드 · AI 대량생성 · 새 단어 등록, data table · row 선택 · bulk action
function WordsList() {
  const me = useAdminUser()
  const refreshBadges = useRefreshBadges()
  const writable = canWrite(me, 'content')
  const publishable = canPublish(me)
  const params = useSearchParams()
  const initial = { status: params.get('status') ?? '', level: '', category_id: params.get('category_id') ?? '', source: '', q: '', missing_audio: params.get('missing_audio') === '1' }
  const [filters, setFilters] = useState(initial)
  const [query, setQuery] = useState({ ...initial, page: 1 })
  const [rows, setRows] = useState<WordRow[]>([])
  const [meta, setMeta] = useState<AdminPaginationMeta | null>(null)
  const [counts, setCounts] = useState<Record<string, number>>({})
  const [categories, setCategories] = useState<Category[]>([])
  const [picked, setPicked] = useState<number[]>([])
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [dialog, confirm] = useConfirm()

  const load = useCallback(async () => {
    const { data, error: e } = await adminApi.words.list(query)
    if (!data) return setError(e ?? '')
    setRows(data.data)
    setMeta(data.meta)
    setCounts(data.status_counts)
    setPicked([])
  }, [query])

  useEffect(() => { load() }, [load])
  useEffect(() => { adminApi.categories.list().then(({ data }) => setCategories(data?.data ?? [])) }, [])

  async function bulk(status: string) {
    if (status === 'published' || status === 'hidden') {
      const ok = await confirm({
        title: status === 'published' ? '선택한 단어 게시' : '선택한 단어 숨김',
        message: `${picked.length}개 단어를 ${WORD_STATUSES[status]}(으)로 바꿉니다.${status === 'published' ? ' 게시하면 사용자 앱에 바로 노출됩니다.' : ' 숨기면 사용자 앱에서 사라집니다.'}`,
        confirmLabel: WORD_STATUSES[status], danger: status === 'hidden',
      })
      if (!ok) return
    }
    setError('')
    const { data, error: e } = await adminApi.words.bulkStatus(picked, status)
    if (!data) return setError(e ?? '')
    setMessage(data.message)
    load()
    refreshBadges()
  }

  const total = Object.values(counts).reduce((a, b) => a + b, 0)
  const set = (k: keyof typeof filters) => (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) => setFilters({ ...filters, [k]: e.target.value })

  return (
    <div>
      {dialog}
      <div className={s.head}>
        <h1 className={s.title}>콘텐츠관리 · 단어</h1>
        {writable && (
          <div className={s.actions}>
            <Link href="/admin/import" className={s.btnGhost}>CSV 업로드</Link>
            <Link href="/admin/ai" className={s.btnGhost}>AI 대량생성</Link>
            <Link href="/admin/words/edit" className={s.btn}>새 단어 등록</Link>
          </div>
        )}
      </div>
      <div className={s.tabs} role="tablist" aria-label="상태">
        {[['', `전체 ${total}`], ...Object.entries(WORD_STATUSES).map(([k, v]) => [k, `${v} ${counts[k] ?? 0}`])].map(([k, label]) => (
          <button key={k} type="button" role="tab" aria-selected={query.status === k} className={query.status === k ? s.tabActive : s.tab}
            onClick={() => { setFilters({ ...filters, status: k }); setQuery({ ...query, status: k, page: 1 }) }}>{label}</button>
        ))}
      </div>
      <form className={s.filters} onSubmit={(e) => { e.preventDefault(); setQuery({ ...filters, page: 1 }) }}>
        <input className={s.inputAuto} style={{ minWidth: '16rem' }} value={filters.q} onChange={set('q')} placeholder="검색: 단어 / 뜻 / 태그" aria-label="검색" />
        <select className={s.inputAuto} value={filters.level} onChange={set('level')} aria-label="레벨">
          <option value="">모든 레벨</option>{CEFR.map((l) => <option key={l} value={l}>{l}</option>)}
        </select>
        <select className={s.inputAuto} value={filters.category_id} onChange={set('category_id')} aria-label="카테고리">
          <option value="">모든 카테고리</option>{categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
        </select>
        <select className={s.inputAuto} value={filters.source} onChange={set('source')} aria-label="등록 경로">
          <option value="">모든 등록 경로</option>{Object.entries(WORD_SOURCES).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
        </select>
        <label className={s.check} style={{ margin: 0 }}><input type="checkbox" checked={filters.missing_audio} onChange={(e) => setFilters({ ...filters, missing_audio: e.target.checked })} /> 발음 파일 누락</label>
        <button className={s.btnGhost}>찾기</button>
      </form>
      {message && <p className={s.ok} role="status">{message}</p>}
      {error && <p className={s.error} role="alert">{error}</p>}
      {writable && picked.length > 0 && (
        <div className={s.actions} style={{ marginBottom: 12 }}>
          <span className={s.muted}>{picked.length}개 선택</span>
          <button type="button" className={`${s.btnGhost} ${s.btnSm}`} onClick={() => bulk('review')}>검수요청</button>
          {publishable && <button type="button" className={`${s.btn} ${s.btnSm}`} onClick={() => bulk('published')}>게시</button>}
          <button type="button" className={`${s.btnGhost} ${s.btnSm}`} onClick={() => bulk('draft')}>임시저장으로</button>
          <button type="button" className={`${s.btnDanger} ${s.btnSm}`} onClick={() => bulk('hidden')}>숨김</button>
        </div>
      )}
      <div className={s.tableWrap}>
        <table className={s.table}>
          <thead><tr>
            {writable && <th><input type="checkbox" aria-label="전체 선택" checked={rows.length > 0 && picked.length === rows.length} onChange={(e) => setPicked(e.target.checked ? rows.map((r) => r.id) : [])} /></th>}
            <th>단어</th><th>뜻</th><th>레벨</th><th>카테고리</th><th>발음 미/영</th><th>상태</th><th>수정</th>
          </tr></thead>
          <tbody>
            {rows.map((w) => (
              <tr key={w.id}>
                {writable && <td><input type="checkbox" aria-label={`${w.word} 선택`} checked={picked.includes(w.id)} onChange={(e) => setPicked(e.target.checked ? [...picked, w.id] : picked.filter((x) => x !== w.id))} /></td>}
                <td><b>{w.word}</b>{w.part_of_speech && <span className={s.muted}> {w.part_of_speech}</span>}
                  {w.missing.length > 0 && <div className={s.muted} style={{ color: 'var(--warning)' }}>빈 필수 칸: {w.missing.join(', ')}</div>}</td>
                <td>{w.meaning_ko ?? <span className={s.muted}>-</span>}</td>
                <td>{w.level ?? '-'}</td>
                <td>{w.category ?? '-'}</td>
                <td><span title="미국 발음">{w.has_us ? '✓' : '✕'}</span> / <span title="영국 발음">{w.has_uk ? '✓' : '✕'}</span><span className="sr-only" style={{ position: 'absolute', left: -9999 }}>{`미국 ${w.has_us ? '있음' : '없음'}, 영국 ${w.has_uk ? '있음' : '없음'}`}</span></td>
                <td><StatusBadge status={w.status} label={WORD_STATUSES[w.status] ?? w.status} /></td>
                <td><Link href={w.status === 'review' ? `/admin/review/detail?id=${w.id}` : `/admin/words/edit?id=${w.id}`} className={s.link}>{w.status === 'review' ? '검수' : '편집'}</Link></td>
              </tr>
            ))}
            {meta && rows.length === 0 && <tr><td colSpan={8}>조건에 맞는 단어가 없습니다. {writable && <Link href="/admin/words/edit" className={s.link}>새 단어 등록</Link>}</td></tr>}
          </tbody>
        </table>
      </div>
      {meta && <Pagination meta={meta} onPage={(page) => setQuery({ ...query, page })} />}
    </div>
  )
}

export default function WordsPage() {
  return <Suspense fallback={null}><WordsList /></Suspense>
}
