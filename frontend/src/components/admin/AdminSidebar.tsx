'use client'

import Link from 'next/link'
import { usePathname } from 'next/navigation'
import { BarChart3, Bell, BookOpen, Bot, History, KeyRound, LayoutDashboard, Settings, Shield, Users } from 'lucide-react'
import clsx from 'clsx'
import type { AdminUser, Area } from '@/lib/adminApi'
import { canRead, canWrite } from '@/lib/permissions'
import BrandLogo from '@/components/BrandLogo'
import styles from './AdminSidebar.module.css'

// 설계서 4.2 관리자 메뉴 — 대시보드 / 회원관리 / 콘텐츠관리(단어·카테고리·학습세트·학습과정·검수대기) / 알림·공지 / 통계 / 서비스 설정 / 관리자·권한 / 감사로그
export default function AdminSidebar({ user, reviewCount }: { user: AdminUser; reviewCount: number }) {
  const pathname = usePathname().replace(/\/$/, '') || '/'
  const can = (area: Area) => canRead(user, area)
  const isActive = (href: string, exact = false) => (exact ? pathname === href : pathname === href || pathname.startsWith(`${href}/`))
  const top = (href: string, label: string, Icon: typeof BookOpen, exact = false) => (
    <Link href={href} className={clsx(styles.link, isActive(href, exact) && styles.active)} aria-current={isActive(href, exact) ? 'page' : undefined}>
      <Icon size={18} aria-hidden />{label}
    </Link>
  )
  const sub = (href: string, label: string, extra?: React.ReactNode) => (
    <Link href={href} className={clsx(styles.sub, isActive(href) && styles.active)} aria-current={isActive(href) ? 'page' : undefined}>{label}{extra}</Link>
  )

  return (
    <aside className={styles.sidebar}>
      <Link href="/admin" className={styles.logo} aria-label="대시보드로">
        <BrandLogo height={28} />
      </Link>
      <nav className={styles.nav} aria-label="관리자 메뉴">
        {top('/admin', '대시보드', LayoutDashboard, true)}
        {can('members') && top('/admin/members', '회원관리', Users)}
        {can('content') && (
          <>
            <div className={styles.section}><BookOpen size={14} aria-hidden /> 콘텐츠관리</div>
            {sub('/admin/words', '단어')}
            {sub('/admin/review', '검수대기', reviewCount > 0 && <span className={styles.count}>{reviewCount}</span>)}
            {canWrite(user, 'content') && sub('/admin/import', 'CSV 등록')}
            {canWrite(user, 'content') && sub('/admin/ai', 'AI 대량생성')}
            {sub('/admin/categories', '카테고리')}
            {sub('/admin/study-sets', '학습세트')}
            {sub('/admin/courses', '학습과정')}
          </>
        )}
        {can('notices') && (
          <>
            <div className={styles.section}><Bell size={14} aria-hidden /> 알림/공지</div>
            {sub('/admin/notices', '공지')}
            {sub('/admin/push', '푸시')}
          </>
        )}
        <div className={styles.section}>운영</div>
        {can('stats') && top('/admin/stats', '통계', BarChart3)}
        {can('settings') && top('/admin/settings', '서비스 설정', Settings)}
        {user.role === 'superadmin' && top('/admin/admins', '관리자/권한', Shield)}
        {can('audit') && top('/admin/audit', '감사로그', History)}
        {user.role === 'superadmin' && top('/admin/gpt', 'GPT·제미나이 연결', Bot)}
        {user.role === 'superadmin' && top('/admin/server', '서버 연동 설정', KeyRound)}
      </nav>
    </aside>
  )
}
