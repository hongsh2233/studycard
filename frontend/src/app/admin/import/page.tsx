'use client'

import { useCallback, useEffect, useState } from 'react'
import Link from 'next/link'
import { Download } from 'lucide-react'
import { adminApi, dt, firstError, type ImportRow, type StudySet, type WordImport } from '@/lib/adminApi'
import { useRefreshBadges } from '@/components/admin/AdminAuthGuard'
import StatusBadge from '@/components/admin/StatusBadge'
import { useConfirm } from '@/components/admin/ConfirmDialog'
import s from '@/styles/admin.module.css'

const COLS: [string, string][] = [['word', '단어'], ['partOfSpeech', '품사'], ['meaningKo', '한국어 뜻'], ['definitionEn', '영영 정의'], ['exampleEn', '영문 예문'], ['exampleKo', '예문 해석'], ['level', 'CEFR'], ['category', '카테고리']]
const POLICY: Record<string, string> = { skip: '건너뛰기', update: '내용 갱신', error: '오류로 처리' }
const IMPORT_STATUS: Record<string, string> = { previewed: '미리보기', committed: '등록 완료', cancelled: '취소', failed: '파일 오류' }

// 설계서 18.2 — 템플릿 다운로드 → 업로드 → validation → 미리보기 → 오류 행 표시·수정 → 정상 행만 등록 또는 전체 취소
export default function ImportPage() {
  const refreshBadges = useRefreshBadges()
  const [sets, setSets] = useState<StudySet[]>([])
  const [file, setFile] = useState<File | null>(null)
  const [policy, setPolicy] = useState('skip')
  const [setId, setSetId] = useState('')
  const [current, setCurrent] = useState<WordImport | null>(null)
  const [edits, setEdits] = useState<Record<number, Record<string, string>>>({})
  const [onlyErrors, setOnlyErrors] = useState(true)
  const [history, setHistory] = useState<WordImport[]>([])
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  const [busy, setBusy] = useState('')
  const [dialog, confirm] = useConfirm()

  const loadHistory = useCallback(() => adminApi.imports.list().then(({ data }) => setHistory(data?.data ?? [])), [])
  useEffect(() => {
    adminApi.studySets.list().then(({ data }) => setSets(data?.data ?? []))
    adminApi.settings.get().then(({ data }) => data && setPolicy(data.settings.csv_duplicate_policy))
    loadHistory()
  }, [loadHistory])

  async function upload(e: React.FormEvent) {
    e.preventDefault()
    if (!file) return
    setBusy('upload')
    setError('')
    setMessage('')
    const fd = new FormData()
    fd.append('file', file)
    fd.append('duplicate_policy', policy)
    if (setId) fd.append('study_set_id', setId)
    const { data, error: apiError, errors } = await adminApi.imports.upload(fd)
    setBusy('')
    if (!data) return setError(firstError(apiError, errors))
    setCurrent(data.import)
    setEdits({})
    loadHistory()
  }

  async function open(id: number) {
    const { data } = await adminApi.imports.get(id)
    if (data) { setCurrent(data.import); setEdits({}); setMessage(''); setError('') }
  }

  async function recheck() {
    if (!current) return
    setBusy('recheck')
    const rows = Object.entries(edits).map(([line, d]) => ({ line: Number(line), data: d }))
    const { data, error: e } = await adminApi.imports.updateRows(current.id, rows)
    setBusy('')
    if (!data) return setError(e ?? '')
    setCurrent(data.import)
    setEdits({})
  }

  async function commit() {
    if (!current) return
    const ok = await confirm({ title: '정상 행만 등록', message: <>정상 {current.valid_rows.toLocaleString()}행을 등록합니다. 오류 {current.invalid_rows.toLocaleString()}행은 등록되지 않습니다. 등록된 단어는 <b>검수대기</b>로 들어갑니다.</>, confirmLabel: '등록' })
    if (!ok) return
    setBusy('commit')
    const { data, error: e } = await adminApi.imports.commit(current.id)
    setBusy('')
    if (!data) return setError(e ?? '')
    setMessage(data.message)
    setCurrent(data.import)
    refreshBadges()
    loadHistory()
  }

  async function cancel() {
    if (!current || !(await confirm({ title: '전체 취소', message: '이 파일의 어떤 행도 등록하지 않습니다.', confirmLabel: '전체 취소', danger: true }))) return
    const { data, error: e } = await adminApi.imports.cancel(current.id)
    if (!data) return setError(e ?? '')
    setMessage(data.message)
    setCurrent(null)
    loadHistory()
  }

  const rows: ImportRow[] = current?.rows ?? []
  const shown = onlyErrors ? rows.filter((r) => r.errors.length) : rows
  const editable = current?.status === 'previewed'

  return (
    <div>
      {dialog}
      <div className={s.head}>
        <h1 className={s.title}>CSV 일괄 등록</h1>
        <a href={adminApi.imports.templateUrl} className={s.btnGhost}><Download size={16} aria-hidden />템플릿 다운로드</a>
      </div>
      <p className={s.desc}>
        열: <code>word, partOfSpeech, meaningKo, definitionEn, exampleEn, exampleKo, level, category</code> — 모두 필수. 엑셀은 “CSV UTF-8(쉼표로 분리)”로 저장하세요.
        카테고리는 <Link href="/admin/categories" className={s.link}>카테고리</Link>에 있는 이름이어야 합니다. 등록된 단어는 검수대기로 들어갑니다.
      </p>
      {message && <p className={s.ok} role="status">{message}</p>}
      {error && <p className={s.error} role="alert">{error}</p>}

      {!current || current.status !== 'previewed' ? (
        <form className={s.card} onSubmit={upload} style={{ maxWidth: '48rem' }}>
          <div className={s.row}>
            <div className={s.field}><label className={s.label} htmlFor="file">CSV 파일</label><input id="file" type="file" accept=".csv,text/csv" required onChange={(e) => setFile(e.target.files?.[0] ?? null)} /></div>
            <div className={s.field}><label className={s.label} htmlFor="policy">이미 있는 단어</label>
              <select id="policy" className={s.input} value={policy} onChange={(e) => setPolicy(e.target.value)}>{Object.entries(POLICY).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></div>
            <div className={s.field}><label className={s.label} htmlFor="set">학습세트에도 넣기</label>
              <select id="set" className={s.input} value={setId} onChange={(e) => setSetId(e.target.value)}>
                <option value="">넣지 않음</option>{sets.map((x) => <option key={x.id} value={x.id}>{x.course ? `${x.course.title} › ` : ''}{x.title}</option>)}
              </select></div>
          </div>
          <button className={s.btn} disabled={busy === 'upload' || !file}>{busy === 'upload' ? '검사 중...' : '업로드 · 검사'}</button>
          {current?.status === 'failed' && <p className={s.error} style={{ marginTop: 16 }}>{current.filename}: {current.error}</p>}
        </form>
      ) : (
        <section className={s.card}>
          <div className={s.head} style={{ marginBottom: 12 }}>
            <h2 className={s.cardTitle} style={{ margin: 0 }}>{current.filename} — {current.total_rows.toLocaleString()}행 중 <span style={{ color: 'var(--success)' }}>정상 {current.valid_rows.toLocaleString()}</span> / <span style={{ color: 'var(--error)' }}>오류 {current.invalid_rows.toLocaleString()}</span></h2>
            <div className={s.actions}>
              <label className={s.check} style={{ margin: 0 }}><input type="checkbox" checked={onlyErrors} onChange={(e) => setOnlyErrors(e.target.checked)} /> 오류 행만 보기</label>
              {Object.keys(edits).length > 0 && <button type="button" className={s.btnGhost} onClick={recheck} disabled={!!busy}>{busy === 'recheck' ? '검사 중...' : `고친 ${Object.keys(edits).length}행 다시 검사`}</button>}
              <button type="button" className={s.btn} onClick={commit} disabled={!!busy || current.valid_rows === 0}>정상 행만 등록</button>
              <button type="button" className={s.btnDanger} onClick={cancel} disabled={!!busy}>전체 취소</button>
            </div>
          </div>
          <p className={s.muted}>이미 있는 단어: {POLICY[current.duplicate_policy]} · 오류 칸을 직접 고친 뒤 “다시 검사”를 누르세요.</p>
          <div className={s.tableWrap}>
            <table className={s.table}>
              <thead><tr><th>행</th>{COLS.map(([, n]) => <th key={n}>{n}</th>)}<th>결과</th></tr></thead>
              <tbody>
                {shown.slice(0, 500).map((r) => (
                  <tr key={r.line} className={r.errors.length ? s.rowBad : undefined}>
                    <td className={s.num}>{r.line}</td>
                    {COLS.map(([k, n]) => (
                      <td key={k} style={{ minWidth: k.startsWith('example') || k === 'definitionEn' ? '12rem' : '6rem' }}>
                        {r.errors.length && editable ? (
                          <input className={s.input} aria-label={`${r.line}행 ${n}`} value={edits[r.line]?.[k] ?? r.data[k]}
                            onChange={(e) => setEdits({ ...edits, [r.line]: { ...(edits[r.line] ?? r.data), [k]: e.target.value } })} />
                        ) : r.data[k]}
                      </td>
                    ))}
                    <td style={{ minWidth: '14rem' }}>
                      {r.errors.length ? <span style={{ color: 'var(--error)' }}>{r.errors.join(' · ')}</span> : r.duplicate ? <span className={s.muted}>이미 있음 → {POLICY[current.duplicate_policy]}</span> : <span style={{ color: 'var(--success)' }}>정상</span>}
                    </td>
                  </tr>
                ))}
                {shown.length === 0 && <tr><td colSpan={10}>{onlyErrors ? '오류 행이 없습니다.' : '행이 없습니다.'}</td></tr>}
              </tbody>
            </table>
          </div>
          {shown.length > 500 && <p className={s.muted}>처음 500행만 보여줍니다.</p>}
        </section>
      )}

      <section className={s.card}>
        <h2 className={s.cardTitle}>최근 등록 기록</h2>
        <div className={s.tableWrap} style={{ maxHeight: 360 }}>
          <table className={s.table}>
            <thead><tr><th>파일</th><th>상태</th><th className={s.num}>전체</th><th className={s.num}>정상</th><th className={s.num}>오류</th><th className={s.num}>등록/갱신</th><th>올린 시각</th><th /></tr></thead>
            <tbody>
              {history.map((h) => (
                <tr key={h.id}>
                  <td>{h.filename}{h.error && <div className={s.muted} style={{ color: 'var(--error)' }}>{h.error}</div>}</td>
                  <td><StatusBadge status={h.status} label={IMPORT_STATUS[h.status]} /></td>
                  <td className={s.num}>{h.total_rows}</td><td className={s.num}>{h.valid_rows}</td><td className={s.num}>{h.invalid_rows}</td>
                  <td className={s.num}>{h.status === 'committed' ? `${h.created_count}/${h.updated_count}` : '-'}</td>
                  <td>{dt(h.created_at)}</td>
                  <td>{h.status !== 'failed' && <button type="button" className={`${s.btnGhost} ${s.btnSm}`} onClick={() => open(h.id)}>{h.status === 'previewed' ? '이어서' : '보기'}</button>}</td>
                </tr>
              ))}
              {history.length === 0 && <tr><td colSpan={8}>기록이 없습니다.</td></tr>}
            </tbody>
          </table>
        </div>
      </section>
    </div>
  )
}
