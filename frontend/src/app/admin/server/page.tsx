'use client'

import { useEffect, useState } from 'react'
import { adminApi, firstError, type ServerConfigData } from '@/lib/adminApi'
import { useAdminUser } from '@/components/admin/AdminAuthGuard'
import s from '@/styles/admin.module.css'

// 서버 연동 설정(회의 11-24 §1) — 서버 .env 대신 여기서 키·메일 계정을 등록. 서버에서 암호화해 저장하고, 비밀값은 끝 4자리만 보여 준다.
type Field = { name: string; label: string; placeholder?: string; type?: string; help?: string }
const GROUPS: { title: string; desc: string; fields: Field[]; test?: 'ai' | 'mail' }[] = [
  {
    title: 'AI 생성 (OpenAI)',
    desc: '단어 예문·뜻 초안을 만들 때 쓰는 키입니다. 모델·재시도 횟수는 「서비스 설정」에서 바꿉니다.',
    test: 'ai',
    fields: [
      { name: 'openai_api_key', label: 'OpenAI API 키', placeholder: 'sk-...', type: 'password', help: 'platform.openai.com → API keys에서 만든 키' },
      { name: 'openai_base_url', label: 'API 주소', placeholder: 'https://api.openai.com/v1', help: '보통은 비워 두면 됩니다(기본 주소 사용)' },
    ],
  },
  {
    title: '메일 발송 (SMTP)',
    desc: '비밀번호 재설정 메일을 보낼 때 씁니다. 메일 서버를 비워 두면 메일이 실제로 나가지 않습니다.',
    test: 'mail',
    fields: [
      { name: 'mail_host', label: '메일 서버(SMTP)', placeholder: '예) smtp.gmail.com' },
      { name: 'mail_port', label: '포트', placeholder: '587', type: 'number', help: '587(STARTTLS) 또는 465(SSL)' },
      { name: 'mail_username', label: '계정(아이디)', placeholder: '예) noreply@회사도메인' },
      { name: 'mail_password', label: '비밀번호', type: 'password', help: '지메일은 계정 비밀번호가 아니라 “앱 비밀번호”를 넣어야 합니다' },
      { name: 'mail_from_address', label: '보내는 주소', placeholder: '예) noreply@회사도메인', type: 'email' },
      { name: 'mail_from_name', label: '보내는 이름', placeholder: '영단어 스터디 카드' },
    ],
  },
  {
    title: '앱 연결',
    desc: '회원 앱과 관련된 값입니다.',
    fields: [
      { name: 'reset_password_url', label: '비밀번호 재설정 화면 주소', placeholder: 'https://...', help: '메일의 재설정 링크가 여는 주소(?token=…&email=… 이 자동으로 붙음)' },
      { name: 'terms_version', label: '약관 버전', placeholder: '2026-11-11', help: '약관을 바꾸면 날짜를 올립니다. 새로 가입하는 회원에게 이 버전이 기록됩니다' },
    ],
  },
]

export default function ServerConfigPage() {
  const user = useAdminUser()
  const [data, setData] = useState<ServerConfigData | null>(null)
  const [form, setForm] = useState<Record<string, string>>({})
  const [clear, setClear] = useState<string[]>([])
  const [msg, setMsg] = useState('')
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [test, setTest] = useState<Record<string, { ok: boolean; text: string } | undefined>>({})

  function load(d: ServerConfigData) {
    setData(d)
    setClear([])
    // 비밀값은 입력칸을 비워 둔다(빈칸으로 저장하면 그대로 유지)
    setForm(Object.fromEntries(Object.entries(d.items).map(([k, v]) => [k, v.secret ? '' : v.value ?? ''])))
  }

  useEffect(() => {
    adminApi.serverConfig.get().then(({ data: d, error: e }) => (d ? load(d) : setError(e ?? '불러오지 못했습니다.')))
  }, [])

  if (user && user.role !== 'superadmin') return <p className={s.error}>최고관리자만 사용할 수 있습니다.</p>

  async function save(e: React.FormEvent) {
    e.preventDefault()
    setBusy(true); setError(''); setMsg('')
    const { data: d, error: er, errors } = await adminApi.serverConfig.save({ ...form, clear })
    setBusy(false)
    if (d) { load(d); setMsg(d.message) } else setError(firstError(er, errors) || '저장하지 못했습니다.')
  }

  async function runTest(kind: 'ai' | 'mail') {
    setTest((t) => ({ ...t, [kind]: { ok: true, text: '확인 중...' } }))
    const { data: d, error: er } = kind === 'ai' ? await adminApi.serverConfig.testAi() : await adminApi.serverConfig.testMail()
    setTest((t) => ({ ...t, [kind]: d ? { ok: true, text: d.message } : { ok: false, text: er ?? '실패했습니다.' } }))
  }

  const toggleClear = (name: string) => setClear((c) => (c.includes(name) ? c.filter((n) => n !== name) : [...c, name]))

  return (
    <form onSubmit={save}>
      <div className={s.head}>
        <h1 className={s.title}>서버 연동 설정</h1>
        <button className={s.btn} disabled={busy || !data}>저장</button>
      </div>
      <p className={s.muted} style={{ marginBottom: 16 }}>
        여기 넣은 값은 서버에 <b>암호화해서</b> 저장되고, 비밀번호·키는 다시 보여 주지 않습니다(끝 4자리만 표시).
        바꿀 때만 새 값을 입력하세요. 빈칸으로 두면 지금 값이 그대로 유지됩니다.
      </p>
      {msg && <p className={s.ok} role="status">{msg}</p>}
      {error && <p className={s.error} role="alert">{error}</p>}
      {!data && !error && <p className={s.muted}>불러오는 중...</p>}

      {data && GROUPS.map((g) => (
        <section key={g.title} className={s.card}>
          <h2 className={s.cardTitle}>{g.title}</h2>
          <p className={s.muted} style={{ marginBottom: 12 }}>{g.desc}</p>
          {g.fields.map((f) => {
            const item = data.items[f.name]
            const id = `cfg-${f.name}`
            const cleared = clear.includes(f.name)
            return (
              <div key={f.name} className={s.field}>
                <label className={s.label} htmlFor={id}>{f.label}</label>
                <input
                  id={id}
                  className={s.input}
                  type={f.type ?? 'text'}
                  autoComplete={f.type === 'password' ? 'new-password' : 'off'}
                  placeholder={item?.secret && item.value ? `${item.value} (등록됨 — 바꿀 때만 입력)` : f.placeholder}
                  value={form[f.name] ?? ''}
                  disabled={cleared}
                  onChange={(e) => setForm((v) => ({ ...v, [f.name]: e.target.value }))}
                />
                <p className={s.muted} style={{ margin: '4px 0 0', fontSize: '0.8125rem' }}>
                  {f.help}
                  {item?.env && <>{f.help ? ' · ' : ''}지금은 서버 .env 값을 쓰는 중입니다(여기에 넣으면 이 값이 우선)</>}
                </p>
                {item?.secret && item.value && (
                  <label style={{ display: 'inline-flex', gap: 6, alignItems: 'center', marginTop: 4, fontSize: '0.8125rem' }}>
                    <input type="checkbox" checked={cleared} onChange={() => toggleClear(f.name)} /> 저장할 때 이 값 지우기
                  </label>
                )}
              </div>
            )
          })}
          {g.test && (
            <div style={{ marginTop: 8 }}>
              <button type="button" className={s.btnGhost} onClick={() => runTest(g.test!)}>
                {g.test === 'ai' ? 'AI 키 확인' : '테스트 메일 보내기(내 메일로)'}
              </button>
              <span className={s.muted} style={{ marginLeft: 8, fontSize: '0.8125rem' }}>저장한 값으로 확인합니다</span>
              {test[g.test] && <p className={test[g.test]!.ok ? s.ok : s.error} role="status" style={{ marginTop: 8, marginBottom: 0 }}>{test[g.test]!.text}</p>}
            </div>
          )}
          {g.test === 'mail' && !data.mail_active && <p className={s.note} style={{ marginTop: 8, marginBottom: 0 }}>메일 서버가 등록되지 않아 지금은 메일이 실제로 나가지 않습니다.</p>}
        </section>
      ))}

      {data && (
        <section className={s.card}>
          <h2 className={s.cardTitle}>서버 .env에 남는 값</h2>
          <p className={s.muted} style={{ margin: 0, lineHeight: 1.7 }}>
            서버가 켜지는 데 필요한 값(APP_KEY·도메인·DB·Redis)은 화면으로 옮길 수 없어 서버 .env에 둡니다.
            <b> APP_KEY가 바뀌면 여기 저장한 값을 읽을 수 없습니다.</b> 서버를 옮길 때는 APP_KEY를 그대로 가져가고, 바뀌었다면 이 화면에서 다시 입력하세요.
            GPT·제미나이 연결 주소는 「GPT·제미나이 연결」 메뉴에서 관리합니다.
          </p>
        </section>
      )}
    </form>
  )
}
