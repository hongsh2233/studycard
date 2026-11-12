import { CheckCircle2, CircleDashed, Clock, EyeOff, XCircle } from 'lucide-react'
import s from '@/styles/admin.module.css'

// 설계서 26.3 — 색상만이 아니라 아이콘 + 텍스트 병행(3.8 접근성)
const MAP: Record<string, [string, typeof Clock]> = {
  draft: ['badgeDraft', CircleDashed],
  review: ['badgeReview', Clock],
  published: ['badgePublished', CheckCircle2],
  hidden: ['badgeHidden', EyeOff],
  failed: ['badgeFailed', XCircle],
  // 회원·작업 상태도 같은 규칙
  active: ['badgePublished', CheckCircle2],
  pending: ['badgeReview', Clock],
  suspended: ['badgeFailed', XCircle],
  withdrawn: ['badgeHidden', EyeOff],
  queued: ['badgeDraft', CircleDashed],
  generating: ['badgeInfo', Clock],
  review_required: ['badgeReview', Clock],
  completed: ['badgePublished', CheckCircle2],
  scheduled: ['badgeReview', Clock],
  sent: ['badgePublished', CheckCircle2],
  cancelled: ['badgeHidden', EyeOff],
  ended: ['badgeHidden', EyeOff],
  previewed: ['badgeReview', Clock],
  committed: ['badgePublished', CheckCircle2],
}

export default function StatusBadge({ status, label }: { status: string; label: string }) {
  const [cls, Icon] = MAP[status] ?? ['badge', CircleDashed]
  return <span className={s[cls]}><Icon size={13} aria-hidden />{label}</span>
}
