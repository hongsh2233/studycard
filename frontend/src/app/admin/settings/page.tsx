'use client'

import { useEffect, useState } from 'react'
import { adminApi, contextApi, DEFINITION_MODES, firstError, PRONUNCIATION_MODES, type ContextInfo, type Settings } from '@/lib/adminApi'
import { useAdminUser } from '@/components/admin/AdminAuthGuard'
import { useConfirm } from '@/components/admin/ConfirmDialog'
import s from '@/styles/admin.module.css'

const DUP: Record<string, string> = { skip: '건너뛰기', update: '내용 갱신', error: '오류로 처리' }
const minutesText = (m: number) => (m >= 1440 ? `${+(m / 1440).toFixed(1)}일` : m >= 60 ? `${+(m / 60).toFixed(1)}시간` : `${m}분`)

// 설계서 22장 — 운영자가 코드 수정 없이 학습 정책을 바꾼다. 변경은 SUPER_ADMIN만, 모두 감사로그(17장).
export default function SettingsPage() {
  const me = useAdminUser()
  const editable = me?.role === 'superadmin'
  const [form, setForm] = useState<Settings | null>(null)
  const [saved, setSaved] = useState<Settings | null>(null)
  const [defaults, setDefaults] = useState<Settings | null>(null)
  const [courses, setCourses] = useState<{ id: number; title: string; level: string | null; status: string }[]>([])
  const [aiKey, setAiKey] = useState(true)
  const [banned, setBanned] = useState('')
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [dialog, confirm] = useConfirm()

  useEffect(() => {
    adminApi.settings.get().then(({ data, error: e }) => {
      if (!data) return setError(e ?? '')
      setForm(data.settings)
      setSaved(data.settings)
      setDefaults(data.defaults)
      setCourses(data.courses)
      setAiKey(data.ai_key_configured)
      setBanned(data.settings.ai_banned_words.join(', '))
    })
  }, [])

  if (!form) return error ? <p className={s.error}>{error}</p> : <p className={s.muted}>불러오는 중...</p>
  const set = <K extends keyof Settings>(k: K, v: Settings[K]) => setForm({ ...form, [k]: v })
  const num = (k: keyof Settings) => (e: React.ChangeEvent<HTMLInputElement>) => set(k, Number(e.target.value) as never)
  const changed = saved ? (Object.keys(form) as (keyof Settings)[]).filter((k) => k !== 'ai_banned_words' && JSON.stringify(form[k]) !== JSON.stringify(saved[k])) : []

  async function save(e: React.FormEvent) {
    e.preventDefault()
    if (!form) return
    const payload = { ...form, ai_banned_words: banned.split(',').map((w) => w.trim()).filter(Boolean) }
    if (!(await confirm({ title: '서비스 설정 저장', message: '모든 회원의 학습 정책에 바로 적용되고 감사로그에 남습니다.', confirmLabel: '저장' }))) return
    setError('')
    const { data, error: apiError, errors } = await adminApi.settings.save(payload)
    if (!data) return setError(firstError(apiError, errors))
    setMessage(data.message)
    setForm(data.settings)
    setSaved(data.settings)
  }

  const toggle = (k: keyof Settings, text: string) => (
    <label className={s.check}><input type="checkbox" disabled={!editable} checked={!!form[k]} onChange={(e) => set(k, e.target.checked as never)} /> {text}</label>
  )

  return (
    <form onSubmit={save}>
      {dialog}
      <div className={s.head}>
        <h1 className={s.title}>서비스 설정</h1>
        {editable && <button className={s.btn} disabled={changed.length === 0 && banned === saved?.ai_banned_words.join(', ')}>저장</button>}
      </div>
      {!editable && <p className={s.note}>서비스 설정은 최고관리자만 바꿀 수 있습니다. 지금은 보기만 됩니다.</p>}
      {message && <p className={s.ok} role="status">{message}</p>}
      {error && <p className={s.error} role="alert">{error}</p>}
      <fieldset disabled={!editable} style={{ border: 'none', padding: 0, margin: 0 }}>
        <div className={s.grid2} style={{ alignItems: 'start' }}>
          <section className={s.card}>
            <h2 className={s.cardTitle}>학습 정책</h2>
            <div className={s.row}>
              <div className={s.field}><label className={s.label} htmlFor="goal">하루 기본 목표</label>
                <select id="goal" className={s.input} value={form.default_daily_goal} onChange={(e) => set('default_daily_goal', Number(e.target.value))}>{[10, 20, 30].map((n) => <option key={n} value={n}>{n}단어</option>)}</select></div>
              <div className={s.field}><label className={s.label} htmlFor="maxnew">하루 최대 신규 단어</label><input id="maxnew" type="number" min={0} max={200} className={s.input} value={form.max_new_words_per_day} onChange={num('max_new_words_per_day')} /></div>
            </div>
            <div className={s.field}><label className={s.label} htmlFor="course">기본 과정 (레벨에 맞는 과정이 없을 때)</label>
              <select id="course" className={s.input} value={form.default_course_id ?? ''} onChange={(e) => set('default_course_id', e.target.value ? Number(e.target.value) : null)}>
                <option value="">첫 공개 과정</option>{courses.map((c) => <option key={c.id} value={c.id}>{c.title}{c.level ? ` (${c.level})` : ''}{c.status !== 'published' ? ' · 비공개' : ''}</option>)}
              </select></div>
            {toggle('review_first', '복습 우선 — 오늘 복습 예정 → 오답 → 신규 순서. 복습이 목표보다 많으면 신규 0개')}
          </section>

          <section className={s.card}>
            <h2 className={s.cardTitle}>뜻 표시 · 발음 정책</h2>
            <div className={s.row}>
              <div className={s.field}><label className={s.label} htmlFor="def">뜻 표시 기본값</label>
                <select id="def" className={s.input} value={form.default_definition_mode} onChange={(e) => set('default_definition_mode', e.target.value)}>{Object.entries(DEFINITION_MODES).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></div>
              <div className={s.field}><label className={s.label} htmlFor="pron">발음 기본값</label>
                <select id="pron" className={s.input} value={form.default_pronunciation_mode} onChange={(e) => set('default_pronunciation_mode', e.target.value)}>{Object.entries(PRONUNCIATION_MODES).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></div>
            </div>
            {toggle('allow_user_definition_mode', '사용자가 뜻 표시(영한/영영/영한+영영)를 바꿀 수 있음')}
            {toggle('allow_user_pronunciation_mode', '사용자가 발음(미국/영국/둘 다)을 바꿀 수 있음')}
            <p className={s.muted}>끄면 모든 회원에게 관리자 기본값이 강제되고, 앱 설정 화면에 “변경 불가” 안내가 나옵니다.</p>
            <div className={s.field} style={{ marginTop: 16 }}>
              <label className={s.label} htmlFor="audio">발음 음성 방식</label>
              <select id="audio" className={s.input} value={form.audio_source} onChange={(e) => set('audio_source', e.target.value)}>
                <option value="device">휴대폰 음성 — 무료 (기본)</option>
                <option value="file_first">녹음 파일 우선 — 올린 파일이 있으면 파일, 없으면 휴대폰 음성</option>
                <option value="file_only">녹음 파일만 — 파일이 없는 단어는 발음 버튼 비활성</option>
              </select>
              <span className={s.muted}>휴대폰 음성은 비용이 들지 않고 인터넷 없이도 나오지만 휴대폰마다 목소리가 조금 다릅니다. 녹음 파일은 단어 편집에서 미국·영국 발음을 올립니다. “발음 파일 누락” 경고는 파일을 쓰는 방식일 때만 나옵니다.</span>
            </div>
          </section>

          <section className={s.card}>
            <h2 className={s.cardTitle}>복습 간격 (ReviewScheduler)</h2>
            <div className={s.row}>
              {([['interval_again_minutes', '다시'], ['interval_hard_minutes', '어려움'], ['interval_good_minutes', '알겠음'], ['interval_easy_minutes', '쉬움']] as const).map(([k, n]) => (
                <div key={k} className={s.field}><label className={s.label} htmlFor={k}>{n} (분)</label><input id={k} type="number" min={1} className={s.input} value={form[k]} onChange={num(k)} />
                  <span className={s.muted}>{minutesText(form[k])}{defaults && form[k] !== defaults[k] && ` · 기본 ${minutesText(defaults[k])}`}</span></div>
              ))}
            </div>
            <div className={s.field}><label className={s.label} htmlFor="mast">외움(MASTERED) 기준 — 다음 복습 간격이 이 날수 이상</label><input id="mast" type="number" min={1} className={s.inputAuto} value={form.mastered_after_days} onChange={num('mastered_after_days')} /> 일</div>
            <p className={s.muted}>첫 평가는 위 간격 그대로, 이후에는 직전 간격 × (어려움 1.2 · 알겠음 2.5 · 쉬움 3.5)로 늘어납니다.</p>
          </section>

          <section className={s.card}>
            <h2 className={s.cardTitle}>콘텐츠 · AI 생성 정책</h2>
            {toggle('content_admin_can_publish', '콘텐츠 관리자도 게시·승인할 수 있음 (끄면 최고관리자만)')}
            <div className={s.field}><label className={s.label} htmlFor="dup">CSV 중복 단어 기본 처리</label>
              <select id="dup" className={s.input} value={form.csv_duplicate_policy} onChange={(e) => set('csv_duplicate_policy', e.target.value)}>{Object.entries(DUP).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></div>
            {!aiKey && <p className={s.error}>AI 키(OpenAI)가 등록되지 않았습니다. AI 생성이 모두 실패합니다. 「서버 연동 설정」에서 등록하세요.</p>}
            <div className={s.row}>
              <div className={s.field}><label className={s.label} htmlFor="model">모델</label><input id="model" className={s.input} value={form.ai_model} onChange={(e) => set('ai_model', e.target.value)} /></div>
              <div className={s.field}><label className={s.label} htmlFor="timeout">timeout (초)</label><input id="timeout" type="number" min={5} className={s.input} value={form.ai_timeout_seconds} onChange={num('ai_timeout_seconds')} /></div>
              <div className={s.field}><label className={s.label} htmlFor="retry">재시도 횟수</label><input id="retry" type="number" min={0} max={5} className={s.input} value={form.ai_retry_count} onChange={num('ai_retry_count')} /></div>
            </div>
            <div className={s.field}><label className={s.label} htmlFor="banned">금칙어 (쉼표로) — 포함되면 생성 실패로 처리</label><input id="banned" className={s.input} value={banned} onChange={(e) => setBanned(e.target.value)} /></div>
            <p className={s.muted}>AI 결과는 설정과 상관없이 항상 검수대기로 들어갑니다(자동 게시 금지).</p>
          </section>
        </div>
        <ContextSection form={form} set={set} editable={editable} />
      </fieldset>
    </form>
  )
}

/** 상황별 노출 — 시간대·날씨·계절·주말/공휴일·명절에 맞는 단어를 잠금화면·오늘학습 홈에서 더 자주 */
function ContextSection({ form, set, editable }: { form: Settings; set: <K extends keyof Settings>(k: K, v: Settings[K]) => void; editable: boolean }) {
  const [info, setInfo] = useState<ContextInfo | null>(null)
  const [region, setRegion] = useState(form.default_region)
  const [date, setDate] = useState('')
  const [loading, setLoading] = useState(false)

  useEffect(() => {
    setLoading(true)
    contextApi.get(region, date || undefined).then(({ data }) => { setInfo(data); setLoading(false) })
  }, [region, date])

  const empty = info ? Object.entries(info.counts).filter(([, n]) => n === 0).map(([k]) => Object.values(info.groups).find((g) => k in g.items)?.items[k] ?? k) : []

  return (
    <section className={s.card}>
      <h2 className={s.cardTitle}>상황별 노출</h2>
      <p className={s.muted} style={{ marginTop: -8 }}>단어 편집에서 상황(시간대·날씨·계절·휴일·명절)을 고른 단어가, 그 상황이 되면 잠금화면 카드와 오늘학습 홈 “지금 어울리는 단어”에 더 자주 나옵니다. 명절은 3일 전부터, 시간대는 휴대폰 시각 기준. 날씨는 회원이 고른 지역(없으면 기본 지역)의 현재 날씨(Open-Meteo, 30분마다)이며 휴대폰 위치 권한은 쓰지 않습니다.</p>
      <div className={s.grid2} style={{ alignItems: 'start' }}>
        <div>
          <label className={s.check}><input type="checkbox" disabled={!editable} checked={form.context_exposure_enabled} onChange={(e) => set('context_exposure_enabled', e.target.checked)} /> 상황별 노출 켜기</label>
          <div className={s.field}>
            <label className={s.label} htmlFor="ratio">잠금화면에서 상황 단어를 보여 줄 비율 (%)</label>
            <input id="ratio" type="number" min={0} max={100} className={s.inputAuto} value={form.context_exposure_ratio} onChange={(e) => set('context_exposure_ratio', Number(e.target.value))} />
            <span className={s.muted}> 화면을 켤 때 이 확률로 지금 상황에 맞는 단어, 나머지는 복습·새 단어</span>
          </div>
          <label className={s.check}><input type="checkbox" disabled={!editable} checked={form.context_weather_enabled} onChange={(e) => set('context_weather_enabled', e.target.checked)} /> 날씨 반영</label>
          <div className={s.field}>
            <label className={s.label} htmlFor="region">기본 지역 (회원이 지역을 안 고른 경우)</label>
            <select id="region" className={s.input} value={form.default_region} onChange={(e) => set('default_region', e.target.value)}>
              {info && Object.entries(info.regions).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
            </select>
          </div>
        </div>
        <div style={{ background: 'var(--bg)', borderRadius: 12, padding: 16 }}>
          <div className={s.actions} style={{ marginBottom: 12 }}>
            <b>미리보기</b>
            <select className={s.inputAuto} value={region} onChange={(e) => setRegion(e.target.value)} aria-label="미리보기 지역">
              {info && Object.entries(info.regions).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
            </select>
            <input type="date" className={s.inputAuto} value={date} onChange={(e) => setDate(e.target.value)} aria-label="미리보기 날짜(비우면 지금)" />
            {date && <button type="button" className={`${s.btnGhost} ${s.btnSm}`} onClick={() => setDate('')}>지금</button>}
          </div>
          {!info || loading ? <p className={s.muted}>불러오는 중...</p> : (
            <>
              <p style={{ margin: '0 0 8px' }}>
                {date ? `${date} 낮 12시` : '지금'} 상황: {info.now.labels.map((l) => <span key={l} className={s.badgeInfo} style={{ marginRight: 4 }}>{l}</span>)}
              </p>
              <p className={s.muted} style={{ margin: '0 0 8px' }}>
                {info.now.weather ? `${info.now.weather.region_name} 날씨 ${info.now.weather.temperature}℃` : date ? '날짜 미리보기는 날씨를 빼고 봅니다(그날 날씨는 알 수 없음).' : '날씨 정보 없음(꺼짐 또는 조회 실패 — 날씨 상황만 빠지고 나머지는 그대로)'}
              </p>
              <p style={{ margin: '0 0 8px' }}><b>지금 더 자주 나올 단어</b> {info.matching.length === 0 ? <span className={s.muted}>— 맞는 단어 없음</span> : info.matching.map((m) => <span key={m.id} className={s.tag} title={m.matched.join(', ')}>{m.word}</span>)}</p>
              {info.lunar_holidays.length > 0 && (
                <p className={s.muted} style={{ margin: '0 0 8px' }}>음력 명절(자동 계산): {info.lunar_holidays.map((h) => `${h.name} ${h.date.slice(5).replace('-', '/')}${h.date.slice(0, 4) !== (date || new Date().toISOString()).slice(0, 4) ? `(${h.date.slice(0, 4)})` : ''}`).join(' · ')}</p>
              )}
              {empty.length > 0 && <p className={s.muted} style={{ margin: 0, color: 'var(--warning)' }}>단어가 하나도 없는 상황: {empty.join(', ')}</p>}
            </>
          )}
        </div>
      </div>
    </section>
  )
}
