'use client'

import { createContext, useContext, useEffect, useRef, useState } from 'react'
import { usePathname, useRouter } from 'next/navigation'
import { adminApi, type AdminUser } from '@/lib/adminApi'
import AdminSidebar from './AdminSidebar'
import styles from './AdminAuthGuard.module.css'

// 교회 AdminAuthGuard와 같은 방식: HttpOnly 쿠키라 /auth/me로 로그인 여부 확인 + 무활동 30분 자동 로그아웃.
const IDLE_TIMEOUT_MS = 30 * 60 * 1000
const ACTIVITY_EVENTS = ['mousemove', 'keydown', 'click', 'touchstart', 'scroll'] as const

const AdminUserContext = createContext<AdminUser | null>(null)
export const useAdminUser = () => useContext(AdminUserContext)

export default function AdminAuthGuard({ children }: { children: React.ReactNode }) {
  const router = useRouter()
  const pathname = usePathname().replace(/\/$/, '')
  const isLoginPage = pathname === '/admin/login'
  const [user, setUser] = useState<AdminUser | null>(null)
  const idleTimer = useRef<ReturnType<typeof setTimeout> | null>(null)

  useEffect(() => {
    if (isLoginPage) return
    let cancelled = false
    adminApi.auth.me().then(({ data }) => {
      if (cancelled) return
      if (!data?.user) router.replace('/admin/login')
      else setUser(data.user)
    })
    return () => {
      cancelled = true
    }
  }, [isLoginPage, router])

  useEffect(() => {
    if (isLoginPage || !user) return
    const logout = () => {
      adminApi.auth.logout()
      sessionStorage.setItem('adminLogoutReason', 'idle')
      router.replace('/admin/login')
    }
    const reset = () => {
      if (idleTimer.current) clearTimeout(idleTimer.current)
      idleTimer.current = setTimeout(logout, IDLE_TIMEOUT_MS)
    }
    reset()
    ACTIVITY_EVENTS.forEach((e) => window.addEventListener(e, reset, { passive: true }))
    return () => {
      if (idleTimer.current) clearTimeout(idleTimer.current)
      ACTIVITY_EVENTS.forEach((e) => window.removeEventListener(e, reset))
    }
  }, [isLoginPage, user, router])

  if (isLoginPage) return <>{children}</>
  if (!user) return <p className={styles.loading}>불러오는 중...</p>

  return (
    <AdminUserContext.Provider value={user}>
      <div className={styles.layout}>
        <AdminSidebar user={user} />
        <main className={styles.main}>{children}</main>
      </div>
    </AdminUserContext.Provider>
  )
}
