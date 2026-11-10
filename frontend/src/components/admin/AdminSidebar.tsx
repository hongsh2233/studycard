'use client'

import Link from 'next/link'
import { usePathname, useRouter } from 'next/navigation'
import { BookOpen, CheckSquare, KeyRound, Layers, LayoutDashboard, LogOut, Shield, Upload, Users } from 'lucide-react'
import clsx from 'clsx'
import { adminApi, ROLE_LABELS, type AdminUser } from '@/lib/adminApi'
import styles from './AdminSidebar.module.css'

// 교회 관리자 사이드바와 같은 구조 — 최고관리자는 전체, 사이트관리자는 allowed_menus만 보인다.
export default function AdminSidebar({ user }: { user: AdminUser }) {
  const pathname = usePathname().replace(/\/$/, '') || '/'
  const router = useRouter()
  const can = (menu: string) => user.role === 'superadmin' || (user.allowed_menus ?? []).includes(menu)
  const item = (href: string, label: string, Icon: typeof BookOpen, exact = false) => {
    const active = exact ? pathname === href : pathname === href || pathname.startsWith(`${href}/`)
    return (
      <Link href={href} className={clsx(styles.link, active && styles.active)} aria-current={active ? 'page' : undefined}>
        <Icon size={16} aria-hidden />
        {label}
      </Link>
    )
  }

  async function logout() {
    await adminApi.auth.logout()
    router.replace('/admin/login')
  }

  return (
    <aside className={styles.sidebar}>
      <Link href="/admin" className={styles.logo}>studycard<small>단어 학습 관리자</small></Link>
      <nav className={styles.nav}>
        {item('/admin', '대시보드', LayoutDashboard, true)}
        <div className={styles.section}>콘텐츠</div>
        {can('terms') && item('/admin/terms', '단어 관리', BookOpen)}
        {can('terms') && item('/admin/import', 'CSV 가져오기', Upload)}
        {can('examples') && item('/admin/examples', '예문 검수', CheckSquare)}
        {can('decks') && item('/admin/decks', '단어장 관리', Layers)}
        <div className={styles.section}>사용자</div>
        {can('members') && item('/admin/members', '회원 관리', Users)}
        {user.role === 'superadmin' && item('/admin/admins', '관리자 계정', Shield)}
      </nav>
      <div className={styles.footer}>
        <span className={styles.who}>{user.name} · {ROLE_LABELS[user.role]}</span>
        {item('/admin/account', '비밀번호 변경', KeyRound)}
        <button type="button" onClick={logout} className={styles.logout}><LogOut size={16} aria-hidden />로그아웃</button>
      </div>
    </aside>
  )
}

