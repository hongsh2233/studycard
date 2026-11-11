'use client'

import { Suspense, useEffect, useState } from 'react'
import Link from 'next/link'
import { useRouter, useSearchParams } from 'next/navigation'
import { adminApi, CEFR, firstError, LANGUAGES, TERM_STATUSES, type TermDetail } from '@/lib/adminApi'
import { useAdminUser } from '@/components/admin/AdminAuthGuard'
import { canWrite } from '@/lib/permissions'
import s from '@/styles/admin.module.css'

type ExampleDraft = { id: number | null; text: string; translation: string; status?: 'draft' | 'reviewed' }

const blankExample = (): ExampleDraft => ({ id: null, text: '', translation: '' })

// 정적 빌드도 되도록 /admin/terms/edit?id=12 (id 없으면 새 단어)
function TermEditor() {
  const router = useRouter()
  const id = Number(useSearchParams().get('id')) || null
  const [loaded, setLoaded] = useState(!id)
  const writable = canWrite(useAdminUser(), 'content')
  const [form, setForm] = useState({ language: 'en', text: '', reading: '', part_of_speech: '', level: '', category: '', definition: '', status: 'draft', mnemonic: '', image_license: '', audio_accent: 'us' })
  const [meanings, setMeanings] = useState<string[]>(['', '', ''])
  const [examples, setExamples] = useState<ExampleDraft[]>([blankExample()])
  const [term, setTerm] = useState<TermDetail | null>(null)
  const [image, setImage] = useState<File | null>(null)
  const [audio, setAudio] = useState<File | null>(null)
  const [deleteImages, setDeleteImages] = useState<number[]>([])
  const [deleteAudios, setDeleteAudios] = useState<number[]>([])
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [saving, setSaving] = useState(false)

  function apply(t: TermDetail) {
    setTerm(t)
    setForm({ language: t.language, text: t.text, reading: t.reading ?? '', part_of_speech: t.part_of_speech ?? '', level: t.level ?? '', category: t.category ?? '', definition: t.definition ?? '', status: t.status, mnemonic: t.mnemonic ?? '', image_license: '', audio_accent: 'us' })
    setMeanings([...t.meanings, ''])
    setExamples([...t.examples.map((e) => ({ id: e.id, text: e.text, translation: e.translation ?? '', status: e.review_status })), blankExample()])
    setImage(null)
    setAudio(null)
    setDeleteImages([])
    setDeleteAudios([])
  }

  useEffect(() => {
    if (!id) return
    adminApi.terms.get(id).then(({ data, error: e }) => {
      if (data) apply(data.term)
      else setError(e ?? '')
      setLoaded(true)
    })
  }, [id])

  async function save(e: React.FormEvent) {
    e.preventDefault()
    setSaving(true)
    setError('')
    setMessage('')
    const fd = new FormData()
    Object.entries(form).forEach(([k, v]) => fd.append(k, v))
    meanings.forEach((m) => fd.append('meanings[]', m))
    examples.forEach((ex, i) => {
      if (ex.id) fd.append(`examples[${i}][id]`, String(ex.id))
      fd.append(`examples[${i}][text]`, ex.text)
      fd.append(`examples[${i}][translation]`, ex.translation)
    })
    if (image) fd.append('image', image)
    if (audio) fd.append('audio', audio)
    deleteImages.forEach((v) => fd.append('delete_images[]', String(v)))
    deleteAudios.forEach((v) => fd.append('delete_audios[]', String(v)))
    const { data, error: apiError, errors } = await adminApi.terms.save(id, fd)
    setSaving(false)
    if (!data) return setError(firstError(apiError, errors))
    setMessage(data.message)
    if (!id) router.replace(`/admin/terms/edit?id=${data.term.id}`)
    else apply(data.term)
  }

  async function remove() {
    if (!id || !window.confirm('이 단어를 지울까요? 뜻·예문·그림·음성도 함께 지워집니다.')) return
    const { error: e } = await adminApi.terms.remove(id)
    if (e) return setError(e)
    router.replace('/admin/terms')
  }

  if (!loaded) return <p className={s.muted}>불러오는 중...</p>
  const set = (k: keyof typeof form) => (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement>) => setForm({ ...form, [k]: e.target.value })

  return (
    <form onSubmit={save}>
      <div className={s.head}>
        <h1 className={s.title}>{id ? '단어 수정' : '단어 추가'}</h1>
        <Link href="/admin/terms" className={s.btnGhost}>목록</Link>
      </div>
      {message && <p className={s.ok}>{message}</p>}
      {error && <p className={s.error} role="alert">{error}</p>}

      <section className={s.card}>
        <h2 className={s.cardTitle}>기본 정보</h2>
        <div className={s.row}>
          <div className={s.field}><label className={s.label} htmlFor="language">언어</label>
            <select id="language" className={s.input} value={form.language} onChange={set('language')}>{Object.entries(LANGUAGES).map(([c, n]) => <option key={c} value={c}>{n}</option>)}</select></div>
          <div className={s.field}><label className={s.label} htmlFor="text">단어</label><input id="text" className={s.input} value={form.text} onChange={set('text')} required maxLength={120} /></div>
          <div className={s.field}><label className={s.label} htmlFor="reading">발음</label><input id="reading" className={s.input} value={form.reading} onChange={set('reading')} placeholder="/ˈæp.əl/ · りんご · píngguǒ" /></div>
          <div className={s.field}><label className={s.label} htmlFor="pos">품사</label><input id="pos" className={s.input} value={form.part_of_speech} onChange={set('part_of_speech')} placeholder="noun" /></div>
          <div className={s.field}><label className={s.label} htmlFor="level">레벨(CEFR)</label>
            <input id="level" className={s.input} value={form.level} onChange={set('level')} list="cefr" placeholder="A1~C2 · JLPT N5 · HSK 1" />
            <datalist id="cefr">{CEFR.map((c) => <option key={c} value={c} />)}</datalist></div>
          <div className={s.field}><label className={s.label} htmlFor="category">카테고리</label><input id="category" className={s.input} value={form.category} onChange={set('category')} placeholder="생활 · 여행 · 기초" maxLength={40} /></div>
          <div className={s.field}><label className={s.label} htmlFor="status">상태</label>
            <select id="status" className={s.input} value={form.status} onChange={set('status')}>{Object.entries(TERM_STATUSES).map(([c, n]) => <option key={c} value={c}>{n}</option>)}</select></div>
        </div>
        <div className={s.field}><label className={s.label} htmlFor="definition">영영 정의</label>
          <textarea id="definition" className={s.input} rows={2} value={form.definition} onChange={set('definition')} placeholder="to leave something completely" /></div>
        {term && <p className={s.muted}>등록 경로: {({ self: '직접 입력', csv: 'CSV', ai: 'AI 생성', mcp: 'GPT(MCP)' } as Record<string, string>)[term.source] ?? term.source}</p>}
      </section>

      <section className={s.card}>
        <h2 className={s.cardTitle}>뜻 (한국어)</h2>
        {meanings.map((m, i) => (
          <div key={i} className={s.field}><input className={s.input} value={m} aria-label={`뜻 ${i + 1}`} placeholder={`뜻 ${i + 1}`} maxLength={255}
            onChange={(e) => setMeanings(meanings.map((x, j) => (j === i ? e.target.value : x)))} /></div>
        ))}
        <button type="button" className={`${s.btnGhost} ${s.btnSm}`} onClick={() => setMeanings([...meanings, ''])}>뜻 칸 추가</button>
      </section>

      <section className={s.card}>
        <h2 className={s.cardTitle}>예문</h2>
        <p className={s.muted} style={{ marginTop: '-0.25rem' }}>&quot;예문 검수&quot;에서 검수 완료된 것만 앱에 나갑니다. 문장을 고치면 다시 검수 전으로 돌아갑니다.</p>
        {examples.map((ex, i) => (
          <div key={i}>
            <div className={s.pair}>
              <textarea className={s.input} rows={2} value={ex.text} placeholder="예문" aria-label={`예문 ${i + 1}`}
                onChange={(e) => setExamples(examples.map((x, j) => (j === i ? { ...x, text: e.target.value } : x)))} />
              <textarea className={s.input} rows={2} value={ex.translation} placeholder="해석" aria-label={`해석 ${i + 1}`}
                onChange={(e) => setExamples(examples.map((x, j) => (j === i ? { ...x, translation: e.target.value } : x)))} />
            </div>
            {ex.status && <p style={{ margin: '-0.25rem 0 0.75rem' }}>{ex.status === 'reviewed' ? <span className={s.pillOk}>검수 완료</span> : <span className={s.pillWarn}>검수 전</span>}</p>}
          </div>
        ))}
        <button type="button" className={`${s.btnGhost} ${s.btnSm}`} onClick={() => setExamples([...examples, blankExample()])}>예문 칸 추가</button>
      </section>

      <section className={s.card}>
        <h2 className={s.cardTitle}>소리 연상 기억법</h2>
        <input className={s.input} value={form.mnemonic} onChange={set('mnemonic')} placeholder="한국어 한 줄 (어려운 단어만)" aria-label="소리 연상" maxLength={255} />
      </section>

      <section className={s.card}>
        <h2 className={s.cardTitle}>그림 · 발음 음성</h2>
        {!!term?.images.length && (
          <div className={s.actions} style={{ marginBottom: '1rem', alignItems: 'flex-start' }}>
            {term.images.map((img) => (
              <div key={img.id}>
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img src={img.url} alt={`${term.text} 그림`} className={s.thumb} />
                <label className={s.check}><input type="checkbox" checked={deleteImages.includes(img.id)}
                  onChange={(e) => setDeleteImages(e.target.checked ? [...deleteImages, img.id] : deleteImages.filter((v) => v !== img.id))} /> 지우기</label>
                {img.license && <span className={s.muted}>{img.license}</span>}
              </div>
            ))}
          </div>
        )}
        <div className={s.row}>
          <div className={s.field}><label className={s.label} htmlFor="image">그림 올리기</label><input id="image" type="file" accept="image/*" onChange={(e) => setImage(e.target.files?.[0] ?? null)} /></div>
          <div className={s.field}><label className={s.label} htmlFor="license">그림 출처·라이선스</label><input id="license" className={s.input} value={form.image_license} onChange={set('image_license')} placeholder="자체 제작 / 생성 도구(상업 허용)" /></div>
        </div>
        {term?.audios.map((a) => (
          <div key={a.id} className={s.actions} style={{ marginBottom: '0.5rem' }}>
            <span className={s.pill}>{a.accent === 'uk' ? '영국' : a.accent === 'us' ? '미국' : '-'}</span>
            <audio controls src={a.url} />
            <label className={s.check}><input type="checkbox" checked={deleteAudios.includes(a.id)}
              onChange={(e) => setDeleteAudios(e.target.checked ? [...deleteAudios, a.id] : deleteAudios.filter((v) => v !== a.id))} /> 지우기</label>
          </div>
        ))}
        <div className={s.field}>
          <label className={s.label} htmlFor="audio">발음 음성 올리기</label>
          <div className={s.actions}>
            <select className={s.inputAuto} value={form.audio_accent} onChange={set('audio_accent')} aria-label="발음 구분"><option value="us">미국 발음</option><option value="uk">영국 발음</option></select>
            <input id="audio" type="file" accept="audio/*" onChange={(e) => setAudio(e.target.files?.[0] ?? null)} />
          </div>
          <p className={s.muted}>미리 만든 음성 파일(mp3·m4a 등)을 올립니다. 앱에서 매번 음성을 만들지 않습니다.</p>
        </div>
      </section>

      {writable && (
        <div className={s.actions}>
          <button className={s.btn} disabled={saving}>{saving ? '저장 중...' : '저장'}</button>
          {id && <button type="button" className={s.btnDanger} onClick={remove}>단어 지우기</button>}
        </div>
      )}
    </form>
  )
}

export default function TermEditPage() {
  return <Suspense fallback={null}><TermEditor /></Suspense>
}
