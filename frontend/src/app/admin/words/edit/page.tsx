'use client'

import { Suspense, useEffect, useState } from 'react'
import Link from 'next/link'
import { useRouter, useSearchParams } from 'next/navigation'
import { Sparkles } from 'lucide-react'
import { adminApi, contextApi, type ContextGroups, CEFR, DEFINITION_MODES, dt, firstError, POS, WORD_SOURCES, WORD_STATUSES, type Category, type WordDetail } from '@/lib/adminApi'
import { useAdminUser, useRefreshBadges } from '@/components/admin/AdminAuthGuard'
import { canPublish, canWrite } from '@/lib/permissions'
import StatusBadge from '@/components/admin/StatusBadge'
import { useConfirm } from '@/components/admin/ConfirmDialog'
import s from '@/styles/admin.module.css'

const EMPTY = { word: '', part_of_speech: '', meaning_ko: '', definition_en: '', example_en: '', example_ko: '', level: '', category_id: '',
  pronunciation_text: '', synonyms: '', antonyms: '', tags: '', image_license: '' }
type Form = typeof EMPTY

// 설계서 18.1 개별 등록 — 단어 / 품사 / 한국어 뜻 / 영영 정의 / 예문 / 해석 / CEFR / 카테고리 / 발음(미국·영국) / 이미지
// 버튼: 임시저장 · 검수요청 · 게시(권한 보유자만). 17장 필수 칸(*)이 다 차야 검수요청·게시.
function WordEditor() {
  const router = useRouter()
  const refreshBadges = useRefreshBadges()
  const id = Number(useSearchParams().get('id')) || null
  const me = useAdminUser()
  const writable = canWrite(me, 'content')
  const publishable = canPublish(me)
  const [loaded, setLoaded] = useState(!id)
  const [form, setForm] = useState<Form>(EMPTY)
  const [word, setWord] = useState<WordDetail | null>(null)
  const [categories, setCategories] = useState<Category[]>([])
  const [files, setFiles] = useState<{ audio_us?: File; audio_uk?: File; image?: File }>({})
  const [remove, setRemove] = useState({ audio_us: false, audio_uk: false, image: false })
  const [preview, setPreview] = useState('ko_en')
  const [contexts, setContexts] = useState<string[]>([])
  const [contextGroups, setContextGroups] = useState<ContextGroups>({})
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [missing, setMissing] = useState<string[]>([])
  const [busy, setBusy] = useState('')
  const [dialog, confirm] = useConfirm()

  function apply(w: WordDetail) {
    setWord(w)
    setForm({ word: w.word, part_of_speech: w.part_of_speech ?? '', meaning_ko: w.meaning_ko ?? '', definition_en: w.definition_en ?? '', example_en: w.example_en ?? '',
      example_ko: w.example_ko ?? '', level: w.level ?? '', category_id: w.category_id ? String(w.category_id) : '', pronunciation_text: w.pronunciation_text ?? '',
      synonyms: (w.synonyms ?? []).join(', '), antonyms: (w.antonyms ?? []).join(', '), tags: (w.tags ?? []).join(', '), image_license: w.image_license ?? '' })
    setFiles({})
    setRemove({ audio_us: false, audio_uk: false, image: false })
    setContexts(w.contexts ?? [])
  }

  useEffect(() => {
    adminApi.categories.list().then(({ data }) => setCategories(data?.data ?? []))
    contextApi.get().then(({ data }) => data && setContextGroups(data.groups))
    if (!id) return
    adminApi.words.get(id).then(({ data, error: e }) => {
      if (data) apply(data.word)
      else setError(e ?? '')
      setLoaded(true)
    })
  }, [id])

  async function save(action: 'draft' | 'review' | 'publish' | 'keep') {
    if (action === 'publish' && !(await confirm({ title: '게시', message: '게시하면 사용자 앱에 바로 노출됩니다.', confirmLabel: '게시' }))) return
    setBusy(action)
    setError('')
    setMessage('')
    setMissing([])
    const fd = new FormData()
    Object.entries(form).forEach(([k, v]) => fd.append(k, v))
    fd.append('action', action)
    Object.entries(files).forEach(([k, f]) => f && fd.append(k, f))
    Object.entries(remove).forEach(([k, v]) => v && fd.append(`remove_${k}`, '1'))
    contexts.forEach((c) => fd.append('contexts[]', c))
    const { data, error: apiError, errors } = await adminApi.words.save(id, fd)
    setBusy('')
    if (!data) {
      setMissing((errors?.missing as unknown as string[]) ?? [])
      return setError(firstError(apiError, errors))
    }
    setMessage(data.message)
    refreshBadges()
    if (!id) router.replace(`/admin/words/edit?id=${data.word.id}`)
    else apply(data.word)
  }

  async function aiGenerate() {
    if (!form.word.trim()) return setError('단어를 먼저 입력하세요.')
    setBusy('ai')
    setError('')
    const { data, error: e } = await adminApi.words.aiGenerate(form.word.trim(), form.part_of_speech || undefined)
    setBusy('')
    if (!data) return setError(e ?? '')
    refreshBadges()
    router.push(`/admin/review/detail?id=${data.word.id}`)
  }

  async function destroy() {
    if (!id || !(await confirm({ title: '단어 삭제', message: <>“{word?.word}”을(를) 지웁니다. 발음·이미지 파일과 학습세트 연결, 회원 학습 기록도 함께 지워지며 되돌릴 수 없습니다.</>, confirmLabel: '삭제', danger: true, typeToConfirm: word?.word }))) return
    const { error: e } = await adminApi.words.remove(id)
    if (e) return setError(e)
    router.replace('/admin/words')
  }

  if (!loaded) return <p className={s.muted}>불러오는 중...</p>
  const set = (k: keyof Form) => (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement>) => setForm({ ...form, [k]: e.target.value })
  const label = (htmlFor: string, text: string, required = false) => (
    <label className={s.label} htmlFor={htmlFor}>{text}{required && <span className={s.req} aria-label="필수">*</span>}</label>
  )
  const bad = (name: string) => (missing.includes(name) ? s.inputBad : s.input)
  const blank = form.example_en && form.word ? form.example_en.replace(new RegExp(`\\b${form.word.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}\\w*\\b`, 'i'), '______') : ''

  return (
    <div>
      {dialog}
      <div className={s.head}>
        <h1 className={s.title}>{id ? `단어 편집 · ${word?.word}` : '새 단어 등록'}</h1>
        <div className={s.actions}>
          {word && <StatusBadge status={word.status} label={WORD_STATUSES[word.status]} />}
          {word?.status === 'review' && <Link href={`/admin/review/detail?id=${id}`} className={s.btnGhost}>검수 화면</Link>}
          <Link href="/admin/words" className={s.btnGhost}>목록</Link>
        </div>
      </div>
      {word?.review_note && word.status === 'draft' && <p className={s.error}>반려 사유: {word.review_note}</p>}
      {message && <p className={s.ok} role="status">{message}</p>}
      {error && <p className={s.error} role="alert">{error}</p>}

      <div className={s.grid2} style={{ gridTemplateColumns: 'minmax(0, 2fr) minmax(18rem, 1fr)', alignItems: 'start' }}>
        <div>
          <section className={s.card}>
            <h2 className={s.cardTitle}>단어 · 뜻</h2>
            <div className={s.row}>
              <div className={s.field}>{label('word', '단어', true)}<input id="word" className={bad('단어')} value={form.word} onChange={set('word')} required maxLength={120} placeholder="abandon" /></div>
              <div className={s.field}>{label('pos', '품사', true)}
                <input id="pos" className={bad('품사')} value={form.part_of_speech} onChange={set('part_of_speech')} list="pos-list" placeholder="verb" />
                <datalist id="pos-list">{POS.map((p) => <option key={p} value={p} />)}</datalist></div>
              <div className={s.field}>{label('level', 'CEFR', true)}
                <select id="level" className={bad('CEFR')} value={form.level} onChange={set('level')}><option value="">선택</option>{CEFR.map((c) => <option key={c} value={c}>{c}</option>)}</select></div>
              <div className={s.field}>{label('category', '카테고리', true)}
                <select id="category" className={bad('카테고리')} value={form.category_id} onChange={set('category_id')}>
                  <option value="">선택</option>{categories.map((c) => <option key={c.id} value={c.id}>{c.parent ? `${c.parent.name} › ` : ''}{c.name}</option>)}
                </select>
                {categories.length === 0 && <span className={s.muted}><Link href="/admin/categories" className={s.link}>카테고리</Link>를 먼저 만드세요.</span>}</div>
            </div>
            {!id && writable && (
              <p className={s.note} style={{ display: 'flex', gap: 12, alignItems: 'center', justifyContent: 'space-between', flexWrap: 'wrap' }}>
                <span>단어만 넣고 AI로 품사·뜻·영영 정의·예문·해석·CEFR·유의어를 만들 수 있습니다. 결과는 검수대기로 들어가며 자동 게시되지 않습니다.</span>
                <button type="button" className={`${s.btn} ${s.btnSm}`} onClick={aiGenerate} disabled={!!busy}><Sparkles size={15} aria-hidden />{busy === 'ai' ? '생성 중...' : 'AI로 내용 생성'}</button>
              </p>
            )}
            <div className={s.field}>{label('meaning', '한국어 뜻 (영한)', true)}<input id="meaning" className={bad('한국어 뜻')} value={form.meaning_ko} onChange={set('meaning_ko')} maxLength={255} placeholder="버리다 · 포기하다" /></div>
            <div className={s.field}>{label('def', '영영 정의 (쉬운 영어)', true)}<textarea id="def" className={bad('영영 정의')} rows={2} value={form.definition_en} onChange={set('definition_en')} maxLength={1000} placeholder="to leave something completely" /></div>
            <div className={s.pair}>
              <div className={s.field}>{label('ex', '영문 예문', true)}<textarea id="ex" className={bad('영문 예문')} rows={2} value={form.example_en} onChange={set('example_en')} maxLength={1000} placeholder="He had to abandon the car." /></div>
              <div className={s.field}>{label('exko', '예문 해석', true)}<textarea id="exko" className={bad('예문 해석')} rows={2} value={form.example_ko} onChange={set('example_ko')} maxLength={1000} placeholder="그는 차를 버려야 했다." /></div>
            </div>
            {form.example_en && !blank.includes('______') && <p className={s.muted} style={{ color: 'var(--warning)', marginTop: -8 }}>예문에 단어가 들어 있지 않아 카드 앞면 빈칸·빈칸 퀴즈를 만들 수 없습니다.</p>}
          </section>

          <section className={s.card}>
            <h2 className={s.cardTitle}>발음 · 이미지</h2>
            <div className={s.field}>{label('ipa', '발음기호')}<input id="ipa" className={s.input} value={form.pronunciation_text} onChange={set('pronunciation_text')} placeholder="/əˈbæn.dən/" maxLength={120} /></div>
            <div className={s.pair}>
              {(['audio_us', 'audio_uk'] as const).map((k) => {
                const url = k === 'audio_us' ? word?.pronunciation_us_url : word?.pronunciation_uk_url
                const name = k === 'audio_us' ? '미국 발음' : '영국 발음'
                return (
                  <div key={k} className={s.field}>
                    {label(k, `${name} 음성`)}
                    {url && !remove[k] && <audio controls src={url} aria-label={`${name} 듣기`} style={{ width: '100%', marginBottom: 6 }} />}
                    {url && <label className={s.check}><input type="checkbox" checked={remove[k]} onChange={(e) => setRemove({ ...remove, [k]: e.target.checked })} /> 지우기</label>}
                    <input id={k} type="file" accept="audio/*" onChange={(e) => setFiles({ ...files, [k]: e.target.files?.[0] })} />
                    {!url && <p className={s.muted} style={{ color: 'var(--warning)' }}>파일 없음 — 앱에서 이 버튼은 비활성됩니다.</p>}
                  </div>
                )
              })}
            </div>
            <p className={s.muted}>미리 만든 음성 파일(mp3·m4a 등)을 올립니다. 앱에서 매번 음성을 만들지 않습니다.</p>
            <div className={s.pair} style={{ marginTop: 16 }}>
              <div className={s.field}>
                {label('image', '이미지')}
                {word?.image_url && !remove.image && /* eslint-disable-next-line @next/next/no-img-element */ <img src={word.image_url} alt={`${word.word} 이미지`} className={s.thumb} style={{ marginBottom: 6 }} />}
                {word?.image_url && <label className={s.check}><input type="checkbox" checked={remove.image} onChange={(e) => setRemove({ ...remove, image: e.target.checked })} /> 지우기</label>}
                <input id="image" type="file" accept="image/*" onChange={(e) => setFiles({ ...files, image: e.target.files?.[0] })} />
              </div>
              <div className={s.field}>{label('license', '이미지 출처·라이선스')}<input id="license" className={s.input} value={form.image_license} onChange={set('image_license')} placeholder="자체 제작 / 상업 허용 생성 도구" /></div>
            </div>
          </section>

          <section className={s.card}>
            <h2 className={s.cardTitle}>상황별 노출</h2>
            <p className={s.muted} style={{ marginTop: -8 }}>고른 상황(시간대·날씨·계절·휴일·명절)이 되면 잠금화면과 오늘학습 홈에서 이 단어를 더 자주 보여 줍니다. 명절은 3일 전부터. 고르지 않으면 평소대로만 나옵니다.</p>
            {Object.entries(contextGroups).map(([g, group]) => (
              <fieldset key={g} style={{ border: 'none', padding: 0, margin: '0 0 12px' }}>
                <legend className={s.label}>{group.label}</legend>
                <div className={s.actions}>
                  {Object.entries(group.items).map(([k, label]) => (
                    <label key={k} className={s.check} style={{ marginRight: 12 }}>
                      <input type="checkbox" checked={contexts.includes(k)} onChange={(e) => setContexts(e.target.checked ? [...contexts, k] : contexts.filter((x) => x !== k))} /> {label}
                    </label>
                  ))}
                </div>
              </fieldset>
            ))}
          </section>

          <section className={s.card}>
            <h2 className={s.cardTitle}>유의어 · 반의어 · 태그</h2>
            <div className={s.row}>
              <div className={s.field}>{label('syn', '유의어 (쉼표로)')}<input id="syn" className={s.input} value={form.synonyms} onChange={set('synonyms')} placeholder="leave, desert" /></div>
              <div className={s.field}>{label('ant', '반의어 (쉼표로)')}<input id="ant" className={s.input} value={form.antonyms} onChange={set('antonyms')} placeholder="keep" /></div>
              <div className={s.field}>{label('tags', '태그 (쉼표로)')}<input id="tags" className={s.input} value={form.tags} onChange={set('tags')} placeholder="여행, 기초" /></div>
            </div>
          </section>

          {writable && (
            <div className={s.actions} style={{ position: 'sticky', bottom: 0, background: 'var(--bg)', padding: '12px 0' }}>
              <button type="button" className={s.btnGhost} onClick={() => save('draft')} disabled={!!busy}>{busy === 'draft' ? '저장 중...' : '임시저장'}</button>
              <button type="button" className={s.btnGhost} onClick={() => save('review')} disabled={!!busy}>{busy === 'review' ? '저장 중...' : '검수요청'}</button>
              {publishable && <button type="button" className={s.btn} onClick={() => save('publish')} disabled={!!busy}>{busy === 'publish' ? '저장 중...' : '게시'}</button>}
              {id && word?.status === 'published' && <button type="button" className={s.btnGhost} onClick={() => save('keep')} disabled={!!busy}>게시 상태로 저장</button>}
              {id && <button type="button" className={s.btnDanger} style={{ marginLeft: 'auto' }} onClick={destroy}>단어 삭제</button>}
            </div>
          )}
        </div>

        <aside>
          <section className={s.card}>
            <h2 className={s.cardTitle}>카드 미리보기</h2>
            <div className={s.tabs} style={{ marginBottom: 12 }}>
              {Object.entries(DEFINITION_MODES).map(([k, v]) => <button key={k} type="button" className={preview === k ? s.tabActive : s.tab} onClick={() => setPreview(k)}>{v}</button>)}
            </div>
            <div style={{ border: '1px solid var(--border)', borderRadius: 18, padding: 20, background: 'var(--bg)' }}>
              <div className={s.muted}>앞면 {form.part_of_speech && <span className={s.tag}>{form.part_of_speech}</span>}</div>
              <div style={{ fontSize: 34, fontWeight: 700, margin: '4px 0' }}>{form.word || '단어'}</div>
              <div className={s.muted}>{form.pronunciation_text}</div>
              <div style={{ fontSize: 17, margin: '10px 0 16px' }}>{blank || <span className={s.muted}>예문 빈칸</span>}</div>
              <hr style={{ border: 'none', borderTop: '1px dashed var(--border)' }} />
              <div className={s.muted}>뒷면</div>
              {preview !== 'en' && <div style={{ fontSize: 22, fontWeight: 700, marginTop: 4 }}>{form.meaning_ko || '-'}</div>}
              {preview !== 'ko' && <div style={{ fontSize: 17, marginTop: 4 }}>{form.definition_en || '-'}</div>}
              <div style={{ fontSize: 17, marginTop: 10 }}>{form.example_en}</div>
              {preview !== 'en' && <div className={s.muted}>{form.example_ko}</div>}
            </div>
          </section>
          {word && (
            <section className={s.card}>
              <h2 className={s.cardTitle}>정보</h2>
              <dl className={s.dl}>
                <dt>등록 경로</dt><dd>{WORD_SOURCES[word.source] ?? word.source}</dd>
                <dt>검수요청</dt><dd>{dt(word.review_requested_at)}</dd>
                <dt>승인</dt><dd>{word.reviewer ? `${word.reviewer} · ${dt(word.reviewed_at)}` : '-'}</dd>
                <dt>게시</dt><dd>{dt(word.published_at)}</dd>
                <dt>학습세트</dt><dd>{word.study_sets.length ? word.study_sets.map((x) => <Link key={x.id} href={`/admin/study-sets/edit?id=${x.id}`} className={s.link} style={{ marginRight: 8 }}>{x.title}</Link>) : '-'}</dd>
              </dl>
            </section>
          )}
        </aside>
      </div>
    </div>
  )
}

export default function WordEditPage() {
  return <Suspense fallback={null}><WordEditor /></Suspense>
}
