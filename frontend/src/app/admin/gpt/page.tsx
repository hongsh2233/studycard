'use client'

import { useEffect, useState } from 'react'
import { adminApi } from '@/lib/adminApi'
import { useAdminUser } from '@/components/admin/AdminAuthGuard'
import { useConfirm } from '@/components/admin/ConfirmDialog'
import s from '@/styles/admin.module.css'

// GPT·제미나이 연결(MCP) — 최고관리자가 연결 주소를 만들고, 그 주소를 ChatGPT·제미나이에 붙여 넣으면 끝.
const TOOLS: [string, string][] = [
  ['search_words', '단어 검색(등록 전 중복 확인)'],
  ['get_word', '단어 한 개 전체 내용 보기'],
  ['list_categories', '카테고리 목록'],
  ['create_word_draft', '단어 초안 등록 — 항상 검수대기로 들어가고, 검수 화면에서 승인해야 앱에 나갑니다'],
  ['list_review_queue', '검수대기 목록'],
  ['get_stats', '학습 통계(회원은 닉네임만)'],
]

type Check = { state: 'idle' | 'running' | 'ok' | 'fail'; text: string }

export default function GptConnectPage() {
  const user = useAdminUser()
  const [dialog, confirm] = useConfirm()
  const [key, setKey] = useState<string | null | undefined>(undefined)
  const [msg, setMsg] = useState('')
  const [error, setError] = useState('')
  const [copied, setCopied] = useState('')
  const [check, setCheck] = useState<Check>({ state: 'idle', text: '' })

  useEffect(() => {
    adminApi.mcpKey.get().then(({ data, error: e }) => (data ? setKey(data.key) : setError(e ?? '불러오지 못했습니다.')))
  }, [])

  if (user && user.role !== 'superadmin') return <p className={s.error}>최고관리자만 사용할 수 있습니다.</p>

  const url = key ? `${typeof window !== 'undefined' ? window.location.origin : ''}/api/mcp/${key}` : ''
  const geminiJson = `{\n  "mcpServers": {\n    "studycard": {\n      "httpUrl": "${url}"\n    }\n  }\n}`

  async function copy(text: string, what: string) {
    try {
      await navigator.clipboard.writeText(text)
      setCopied(what)
      setTimeout(() => setCopied(''), 2000)
    } catch {
      setError('복사하지 못했습니다. 글자를 직접 선택해서 복사해 주세요.')
    }
  }

  async function create() {
    if (key && !(await confirm({ title: '새 연결 주소 만들기', message: '지금 주소는 바로 못 쓰게 됩니다. ChatGPT·제미나이에 새 주소를 다시 넣어야 합니다.', confirmLabel: '새로 만들기', danger: true }))) return
    setError(''); setMsg(''); setCheck({ state: 'idle', text: '' })
    const { data, error: e } = await adminApi.mcpKey.create()
    if (data) { setKey(data.key); setMsg(data.message) } else setError(e ?? '만들지 못했습니다.')
  }

  async function remove() {
    if (!(await confirm({ title: '연결 끊기', message: 'ChatGPT·제미나이에서 더 이상 단어를 조회·등록할 수 없게 됩니다.', confirmLabel: '연결 끊기', danger: true }))) return
    setError(''); setMsg(''); setCheck({ state: 'idle', text: '' })
    const { data, error: e } = await adminApi.mcpKey.remove()
    if (data) { setKey(null); setMsg(data.message) } else setError(e ?? '끊지 못했습니다.')
  }

  // GPT가 하는 것과 똑같이 주소를 불러 보고(초기화 → 도구 목록) 결과를 보여 준다
  async function test() {
    setCheck({ state: 'running', text: '확인 중...' })
    try {
      const call = async (id: number, method: string) => {
        const r = await fetch(`/api/mcp/${key}`, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json, text/event-stream' }, body: JSON.stringify({ jsonrpc: '2.0', id, method, params: method === 'initialize' ? { protocolVersion: '2025-06-18', capabilities: {}, clientInfo: { name: 'admin-check', version: '1' } } : {} }) })
        if (!r.ok) throw new Error(`서버 응답 ${r.status}`)
        return r.json()
      }
      const init = await call(1, 'initialize')
      const list = await call(2, 'tools/list')
      const n = list?.result?.tools?.length ?? 0
      if (!init?.result || n === 0) throw new Error('응답 형식이 올바르지 않습니다')
      setCheck({ state: 'ok', text: `정상입니다. 도구 ${n}개가 보입니다. 이 주소를 그대로 붙여 넣으면 됩니다.` })
    } catch (e) {
      setCheck({ state: 'fail', text: `연결 실패: ${(e as Error).message}` })
    }
  }

  const copyBtn = (text: string, what: string) => (
    <button type="button" className={s.btnGhost} onClick={() => copy(text, what)}>{copied === what ? '복사됨' : '복사'}</button>
  )
  const code = { fontFamily: 'ui-monospace, Consolas, monospace', fontSize: '0.875rem', background: 'var(--gray-soft)', border: '1px solid var(--border)', borderRadius: 8, padding: '10px 12px', wordBreak: 'break-all' as const, flex: 1, margin: 0, whiteSpace: 'pre-wrap' as const }
  const step = { margin: '0 0 8px', lineHeight: 1.7 }

  return (
    <div>
      {dialog}
      <div className={s.head}><h1 className={s.title}>GPT·제미나이 연결</h1></div>
      <p className={s.muted} style={{ marginBottom: 16 }}>
        아래 연결 주소 하나를 ChatGPT나 제미나이에 붙여 넣으면, 대화로 단어를 찾아보고 새 단어 초안을 등록할 수 있습니다.
        AI가 등록한 단어는 <b>항상 검수대기</b>로 들어가고, 검수 화면에서 승인해야 앱에 나갑니다. 게시·삭제·회원 정보는 AI가 건드릴 수 없습니다.
      </p>
      {error && <p className={s.error} role="alert">{error}</p>}
      {msg && <p className={s.ok}>{msg}</p>}

      <section className={s.card}>
        <h2 style={{ fontSize: '1.0625rem', margin: '0 0 12px' }}>1단계 · 연결 주소</h2>
        {key === undefined && <p className={s.muted}>불러오는 중...</p>}
        {key === null && (
          <>
            <p style={step}>아직 연결 주소가 없습니다. 버튼을 누르면 바로 만들어집니다.</p>
            <button type="button" className={s.btn} onClick={create}>연결 주소 만들기</button>
          </>
        )}
        {key && (
          <>
            <div style={{ display: 'flex', gap: 8, alignItems: 'center', marginBottom: 12 }}>
              <p style={code}>{url}</p>
              {copyBtn(url, 'url')}
            </div>
            <p className={s.muted} style={{ marginBottom: 12 }}>이 주소는 비밀번호와 같습니다. 다른 사람에게 보내거나 게시판에 올리지 마세요. 새어 나갔다면 &lsquo;새 주소 만들기&rsquo;를 누르세요.</p>
            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center' }}>
              <button type="button" className={s.btn} onClick={test} disabled={check.state === 'running'}>연결 확인</button>
              <button type="button" className={s.btnGhost} onClick={create}>새 주소 만들기</button>
              <button type="button" className={s.btnDanger} onClick={remove}>연결 끊기</button>
            </div>
            {check.state !== 'idle' && (
              <p className={check.state === 'fail' ? s.error : check.state === 'ok' ? s.ok : s.muted} style={{ marginTop: 12, marginBottom: 0 }} role="status">{check.text}</p>
            )}
          </>
        )}
      </section>

      <section className={s.card}>
        <h2 style={{ fontSize: '1.0625rem', margin: '0 0 12px' }}>2단계 · ChatGPT에 연결</h2>
        <p className={s.muted} style={{ marginBottom: 8 }}>ChatGPT의 &lsquo;개발자 모드&rsquo;로 연결합니다. 메뉴 이름은 ChatGPT 업데이트에 따라 조금 다를 수 있습니다.</p>
        <p className={s.muted} style={{ marginBottom: 12 }}>
          <b>요금제 주의</b>: OpenAI 공식 안내상 단어 등록(쓰기)까지 지원하는 요금제는 <b>Business·Enterprise·Edu</b>입니다.
          Plus·Pro는 연결은 되지만 등록이 막힐 수 있습니다. 막히면 아래 3단계(제미나이)나 단어 관리의 <b>AI 생성</b>·<b>CSV 가져오기</b>를 쓰세요.
          Business 워크스페이스에서는 메뉴가 <b>플러그인 → ＋ → 사용자 지정 MCP 서버 추가</b>로 보일 수 있습니다.
        </p>
        <ol style={{ paddingLeft: 20, margin: 0 }}>
          <li style={step}>chatgpt.com 왼쪽 아래 내 이름 → <b>설정</b></li>
          <li style={step}><b>앱 및 커넥터</b>(Apps &amp; Connectors) → 맨 아래 <b>고급 설정</b> → <b>개발자 모드</b> 켜기</li>
          <li style={step}>다시 <b>앱 및 커넥터</b> 화면에서 <b>만들기</b>(Create) 누르기</li>
          <li style={step}>이름: <b>영단어 스터디 카드</b> · MCP 서버 URL: 1단계 주소 붙여 넣기 · 인증: <b>인증 없음</b>(No authentication)</li>
          <li style={step}>&lsquo;이 애플리케이션을 신뢰합니다&rsquo; 체크 → <b>만들기</b></li>
          <li style={step}>새 채팅에서 입력창 왼쪽 <b>+</b> → <b>개발자 모드</b> → <b>영단어 스터디 카드</b> 선택 후 대화</li>
        </ol>
        <p className={s.muted} style={{ marginTop: 8, marginBottom: 0 }}>예) &ldquo;음식 카테고리에 A2 수준 단어 10개 초안 등록해 줘. 이미 있는 단어는 빼고.&rdquo;</p>
      </section>

      <section className={s.card}>
        <h2 style={{ fontSize: '1.0625rem', margin: '0 0 12px' }}>3단계 · 제미나이에 연결</h2>
        <p className={s.muted} style={{ marginBottom: 12 }}>
          제미나이는 PC용 <b>Gemini CLI</b>에서 연결합니다. 제미나이 웹·앱 화면에 &lsquo;MCP 서버 추가&rsquo; 메뉴가 있는 요금제라면 같은 주소를 넣으면 됩니다.
        </p>
        <ol style={{ paddingLeft: 20, margin: '0 0 12px' }}>
          <li style={step}>Gemini CLI 설치(한 번만): 명령창에서 <code>npm install -g @google/gemini-cli</code></li>
          <li style={step}>설정 파일 열기: 윈도우는 <code>C:\Users\내이름\.gemini\settings.json</code>, 맥은 <code>~/.gemini/settings.json</code> (없으면 새로 만들기)</li>
          <li style={step}>아래 내용을 붙여 넣고 저장(파일에 다른 내용이 있으면 <code>mcpServers</code> 부분만 추가)</li>
        </ol>
        {key ? (
          <div style={{ display: 'flex', gap: 8, alignItems: 'flex-start', marginBottom: 12 }}>
            <pre style={code}>{geminiJson}</pre>
            {copyBtn(geminiJson, 'gemini')}
          </div>
        ) : <p className={s.muted} style={{ marginBottom: 12 }}>1단계에서 연결 주소를 먼저 만들면 붙여 넣을 내용이 여기에 나옵니다.</p>}
        <ol start={4} style={{ paddingLeft: 20, margin: 0 }}>
          <li style={step}>명령창에서 <code>gemini</code> 실행 → <code>/mcp</code> 입력해 &lsquo;studycard&rsquo;가 연결됨으로 나오면 완료</li>
        </ol>
      </section>

      <section className={s.card}>
        <h2 style={{ fontSize: '1.0625rem', margin: '0 0 12px' }}>AI가 할 수 있는 일</h2>
        <div className={s.tableWrap}>
          <table className={s.table}>
            <thead><tr><th>도구</th><th>하는 일</th></tr></thead>
            <tbody>{TOOLS.map(([n, d]) => <tr key={n}><td><code>{n}</code></td><td>{d}</td></tr>)}</tbody>
          </table>
        </div>
        <p className={s.muted} style={{ marginTop: 12, marginBottom: 0 }}>AI가 한 일은 감사로그에 &lsquo;GPT(MCP)&rsquo;로 남습니다.</p>
      </section>
    </div>
  )
}
