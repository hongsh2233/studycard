'use client'

import Link from 'next/link'
import { usePathname, useRouter } from 'next/navigation'
import { BarChart3, BookOpen, CheckSquare, FolderTree, History, KeyRound, Layers, LayoutDashboard, LogOut, Shield, Upload, Users } from 'lucide-react'
import clsx from 'clsx'
import { adminApi, ROLE_LABELS, type AdminUser, type Area } from '@/lib/adminApi'
import { canRead, canWrite } from '@/lib/permissions'
import styles from './AdminSidebar.module.css'

// 교회 관리자 사이드바와 같은 구조 — 메뉴는 설계서 4장 관리자 정보 구조, 노출은 역할 권한(설계서 12장)대로.
export default function AdminSidebar({ user }: { user: AdminUser }) {
  const pathname = usePathname().replace(/\/$/, '') || '/'
  const router = useRouter()
  const can = (area: Area) => canRead(user, area)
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
        {can('content') && item('/admin/terms', '단어', BookOpen)}
        {can('content') && item('/admin/examples', '검수대기 예문', CheckSquare)}
        {can('content') && item('/admin/courses', '학습과정', FolderTree)}
        {can('content') && item('/admin/study-sets', '학습세트', Layers)}
        {canWrite(user, 'content') && item('/admin/import', 'CSV 가져오기', Upload)}
        <div className={styles.section}>운영</div>
        {can('members') && item('/admin/members', '회원관리', Users)}
        {can('stats') && item('/admin/stats', '통계', BarChart3)}
        {can('audit') && item('/admin/audit', '감사로그', History)}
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

