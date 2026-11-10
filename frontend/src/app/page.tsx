'use client'

import { useEffect } from 'react'
import { useRouter } from 'next/navigation'

// 사용자 화면(FE)은 아직 미정 — 지금은 관리자로 보낸다.
export default function Home() {
  const router = useRouter()
  useEffect(() => router.replace('/admin'), [router])
  return null
}
