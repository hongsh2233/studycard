'use client'

import { useState } from 'react'
import { adminApi, firstError } from '@/lib/adminApi'
import s from '@/styles/admin.module.css'

export default function AccountPage() {
  const [form, setForm] = useState({ current_password: '', password: '', password_confirmation: '' })
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')

  async function save(e: React.FormEvent) {
    e.preventDefault()
    setError('')
    setMessage('')
    const { data, error: apiError, errors } = await adminApi.auth.changePassword(form)
    if (!data) return setError(firstError(apiError, errors))
    setMessage(data.message)
    setForm({ current_password: '', password: '', password_confirmation: '' })
  }

  const field = (k: keyof typeof form, label: string, auto: string) => (
    <div className={s.field}><label className={s.label} htmlFor={k}>{label}</label>
      <input id={k} type="password" className={s.input} value={form[k]} required autoComplete={auto} onChange={(e) => setForm({ ...form, [k]: e.target.value })} /></div>
  )

  return (
    <div>
      <div className={s.head}><h1 className={s.title}>비밀번호 변경</h1></div>
      {message && <p className={s.ok}>{message}</p>}
      {error && <p className={s.error} role="alert">{error}</p>}
      <form className={s.card} style={{ maxWidth: '28rem' }} onSubmit={save}>
        {field('current_password', '지금 비밀번호', 'current-password')}
        {field('password', '새 비밀번호(8자 이상)', 'new-password')}
        {field('password_confirmation', '새 비밀번호 확인', 'new-password')}
        <button className={s.btn}>변경</button>
      </form>
    </div>
  )
}
