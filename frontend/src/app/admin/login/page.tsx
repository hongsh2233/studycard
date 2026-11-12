'use client'

import { useEffect, useState } from 'react'
import { useRouter } from 'next/navigation'
import { adminApi } from '@/lib/adminApi'
import s from '@/styles/admin.module.css'
import BrandLogo from '@/components/BrandLogo'
import styles from './page.module.css'

export default function AdminLoginPage() {
  const router = useRouter()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(false)

  useEffect(() => {
    if (sessionStorage.getItem('adminLogoutReason') === 'idle') {
      setError('30분 동안 사용하지 않아 로그아웃했습니다. 다시 로그인해 주세요.')
      sessionStorage.removeItem('adminLogoutReason')
    }
  }, [])

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setLoading(true)
    setError('')
    const { data, error: apiError } = await adminApi.auth.login(email, password)
    setLoading(false)
    if (!data) {
      setError(apiError ?? '로그인하지 못했습니다.')
      return
    }
    router.replace('/admin')
  }

  return (
    <div className={styles.screen}>
      <form className={styles.card} onSubmit={submit}>
        <div className={styles.logo}><BrandLogo height={52} /></div>
        <h1 className={styles.title}>영단어 스터디 카드</h1>
        <p className={styles.sub}>관리자 로그인</p>
        {error && <p className={s.error} role="alert">{error}</p>}
        <div className={s.field}>
          <label className={s.label} htmlFor="email">이메일</label>
          <input id="email" type="email" className={s.input} value={email} onChange={(e) => setEmail(e.target.value)} required autoFocus autoComplete="username" />
        </div>
        <div className={s.field}>
          <label className={s.label} htmlFor="password">비밀번호</label>
          <input id="password" type="password" className={s.input} value={password} onChange={(e) => setPassword(e.target.value)} required autoComplete="current-password" />
        </div>
        <button type="submit" className={s.btn} disabled={loading} style={{ width: '100%', minHeight: 56 }}>
          {loading ? '확인 중...' : '로그인'}
        </button>
      </form>
    </div>
  )
}
