'use client'

import { Suspense, useCallback, useEffect, useState } from 'react'
import Link from 'next/link'
import { useRouter, useSearchParams } from 'next/navigation'
import { adminApi, DECK_KINDS, firstError, LANGUAGES, type DeckTerm } from '@/lib/adminApi'
import s from '@/styles/admin.module.css'

function DeckEditor() {
  const router = useRouter()
  const id = Number(useSearchParams().get('id')) || null
  const [form, setForm] = useState({ language: 'en', name: '', kind: 'grade', description: '', sort_order: 0, is_active: true })
  const [terms, setTerms] = useState<DeckTerm[]>([])
  const [candidates, setCandidates] = useState<DeckTerm[]>([])
  const [q, setQ] = useState('')
  const [searched, setSearched] = useState('')
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [loaded, setLoaded] = useState(!id)

  const load = useCallback(async (search = '') => {
    if (!id) return
    const { data, error: e } = await adminApi.decks.get(id, search)
    setLoaded(true)
    if (!data) return setError(e ?? '')
    const d = data.deck
    setForm({ language: d.language, name: d.name, kind: d.kind, description: d.description ?? '', sort_order: d.sort_order, is_active: d.is_active })
    setTerms(data.terms)
    setCandidates(data.candidates)
    setSearched(search)
  }, [id])

  useEffect(() => { load() }, [load])

  async function save(e: React.FormEvent) {
    e.preventDefault()
    setError('')
    setMessage('')
    const { data, error: apiError, errors } = await adminApi.decks.save(id, form)
    if (!data) return setError(firstError(apiError, errors))
    setMessage(data.message)
    if (!id) router.replace(`/admin/decks/edit?id=${data.deck.id}`)
  }

  async function attach(termId: number) {
    if (!id) return
    const { error: e } = await adminApi.decks.attach(id, termId)
    if (e) return setError(e)
    load(searched)
  }

  async function detach(termId: number) {
    if (!id) return
    const { error: e } = await adminApi.decks.detach(id, termId)
    if (e) return setError(e)
    load(searched)
  }

  async function remove() {
    if (!id || !window.confirm('단어장을 지울까요? 단어는 남습니다.')) return
    const { error: e } = await adminApi.decks.remove(id)
    if (e) return setError(e)
    router.replace('/admin/decks')
  }

  if (!loaded) return <p className={s.muted}>불러오는 중...</p>
  const locked = !!id && terms.length > 0

  return (
    <div>
      <div className={s.head}><h1 className={s.title}>{id ? '단어장 수정' : '단어장 추가'}</h1><Link href="/admin/decks" className={s.btnGhost}>목록</Link></div>
      {message && <p className={s.ok}>{message}</p>}
      {error && <p className={s.error} role="alert">{error}</p>}
      <form className={s.card} onSubmit={save}>
        <div className={s.row}>
          <div className={s.field}><label className={s.label} htmlFor="language">언어</label>
            <select id="language" className={s.input} value={form.language} disabled={locked} onChange={(e) => setForm({ ...form, language: e.target.value })}>
              {Object.entries(LANGUAGES).map(([c, n]) => <option key={c} value={c}>{n}</option>)}
            </select>
            {locked && <p className={s.muted}>단어가 들어 있어 언어는 바꿀 수 없습니다.</p>}</div>
          <div className={s.field}><label className={s.label} htmlFor="name">이름</label><input id="name" className={s.input} value={form.name} required maxLength={120} placeholder="초3 필수 영단어" onChange={(e) => setForm({ ...form, name: e.target.value })} /></div>
          <div className={s.field}><label className={s.label} htmlFor="kind">종류</label>
            <select id="kind" className={s.input} value={form.kind} onChange={(e) => setForm({ ...form, kind: e.target.value })}>
              {Object.entries(DECK_KINDS).map(([c, n]) => <option key={c} value={c}>{n}</option>)}
            </select></div>
          <div className={s.field}><label className={s.label} htmlFor="order">순서</label><input id="order" type="number" min={0} className={s.input} value={form.sort_order} onChange={(e) => setForm({ ...form, sort_order: Number(e.target.value) })} /></div>
        </div>
        <div className={s.field}><label className={s.label} htmlFor="desc">설명</label><textarea id="desc" className={s.input} rows={2} value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} /></div>
        <label className={s.check}><input type="checkbox" checked={form.is_active} onChange={(e) => setForm({ ...form, is_active: e.target.checked })} /> 앱에 보이기</label>
        <div className={s.actions} style={{ marginTop: '0.75rem' }}>
          <button className={s.btn}>저장</button>
          {id && <button type="button" className={s.btnDanger} onClick={remove}>단어장 지우기</button>}
        </div>
      </form>

      {id && (
        <section className={s.card}>
          <h2 className={s.cardTitle}>단어 ({terms.length}개)</h2>
          <form className={s.filters} onSubmit={(e) => { e.preventDefault(); load(q.trim()) }}>
            <input className={s.inputAuto} value={q} onChange={(e) => setQ(e.target.value)} placeholder="넣을 단어 검색" aria-label="넣을 단어 검색" />
            <button className={s.btnGhost}>찾기</button>
          </form>
          {searched && (candidates.length ? candidates.map((t) => (
            <div key={t.id} className={s.actions} style={{ marginBottom: '0.4rem' }}>
              <b>{t.text}</b><span className={s.muted}>{t.meanings.join(', ')}</span>
              <button type="button" className={`${s.btnGhost} ${s.btnSm}`} onClick={() => attach(t.id)}>넣기</button>
            </div>
          )) : <p className={s.muted}>찾는 단어가 없거나 이미 들어 있습니다.</p>)}
          <div className={s.tableWrap} style={{ marginTop: '1rem' }}>
            <table className={s.table}>
              <thead><tr><th>#</th><th>단어</th><th>뜻</th><th /></tr></thead>
              <tbody>
                {terms.map((t, i) => (
                  <tr key={t.id}>
                    <td className={s.num}>{i + 1}</td>
                    <td><Link href={`/admin/terms/edit?id=${t.id}`} className={s.link}>{t.text}</Link></td>
                    <td>{t.meanings.join(', ')}</td>
                    <td><button type="button" className={`${s.btnDanger} ${s.btnSm}`} onClick={() => detach(t.id)}>빼기</button></td>
                  </tr>
                ))}
                {terms.length === 0 && <tr><td colSpan={4}>아직 단어가 없습니다. 위에서 찾아 넣거나 CSV 가져오기에서 이 단어장을 고르세요.</td></tr>}
              </tbody>
            </table>
          </div>
        </section>
      )}
    </div>
  )
}

export default function DeckEditPage() {
  return <Suspense fallback={null}><DeckEditor /></Suspense>
}
