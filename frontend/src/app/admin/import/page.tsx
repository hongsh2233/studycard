'use client'

import { useEffect, useState } from 'react'
import { adminApi, firstError, LANGUAGES, type Deck, type ImportResult } from '@/lib/adminApi'
import s from '@/styles/admin.module.css'

const SAMPLE = `language,text,reading,part_of_speech,level,meanings,example,example_translation
en,apple,/ˈæp.əl/,noun,초3,사과,I eat an apple every morning.,나는 매일 아침 사과를 먹는다.
en,run,/rʌn/,verb,초3,달리다;운영하다,,`

export default function ImportPage() {
  const [decks, setDecks] = useState<Deck[]>([])
  const [file, setFile] = useState<File | null>(null)
  const [deckId, setDeckId] = useState('')
  const [result, setResult] = useState<ImportResult | null>(null)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)

  useEffect(() => { adminApi.decks.list().then(({ data }) => setDecks(data?.data ?? [])) }, [])

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    if (!file) return
    setBusy(true)
    setError('')
    setResult(null)
    const fd = new FormData()
    fd.append('file', file)
    if (deckId) fd.append('deck_id', deckId)
    const { data, error: apiError, errors } = await adminApi.terms.import(fd)
    setBusy(false)
    if (!data) return setError(firstError(apiError, errors))
    setResult(data.result)
  }

  return (
    <div>
      <div className={s.head}><h1 className={s.title}>CSV 가져오기</h1></div>
      <p className={s.desc}>엑셀에서 &quot;CSV UTF-8&quot;로 저장한 파일을 올립니다. 같은 언어·단어·품사가 이미 있으면 뜻과 등급을 새 내용으로 바꿉니다.</p>
      {error && <p className={s.error} role="alert">{error}</p>}
      {result && (
        <div className={result.created || result.updated ? s.ok : s.error}>
          새로 추가 {result.created}개 · 갱신 {result.updated}개 · 건너뜀 {result.skipped}개
          {result.errors.slice(0, 20).map((m) => <div key={m}>{m}</div>)}
        </div>
      )}
      <form className={s.card} style={{ maxWidth: '40rem' }} onSubmit={submit}>
        <div className={s.field}><label className={s.label} htmlFor="file">CSV 파일</label><input id="file" type="file" accept=".csv,text/csv" required onChange={(e) => setFile(e.target.files?.[0] ?? null)} /></div>
        <div className={s.field}><label className={s.label} htmlFor="deck">단어장에도 넣기 (선택)</label>
          <select id="deck" className={s.input} value={deckId} onChange={(e) => setDeckId(e.target.value)}>
            <option value="">넣지 않음</option>
            {decks.map((d) => <option key={d.id} value={d.id}>[{LANGUAGES[d.language] ?? d.language}] {d.name}</option>)}
          </select></div>
        <button className={s.btn} disabled={busy || !file}>{busy ? '가져오는 중...' : '가져오기'}</button>
      </form>
      <section className={s.card} style={{ maxWidth: '40rem' }}>
        <h2 className={s.cardTitle}>파일 형식</h2>
        <p className={s.muted}>첫 줄은 머리글. 필수: language, text, meanings · 뜻이 여러 개면 <code>;</code>로 구분 · language는 en / ja / zh</p>
        <pre className={s.pre}>{SAMPLE}</pre>
      </section>
    </div>
  )
}
