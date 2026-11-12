'use client'

import { useState } from 'react'

// 회사 로고(메가버시티) — 파일: public/brand/megaversity-logo.png. 파일이 없으면 글자로 대신 보여준다.
export const LOGO_SRC = '/brand/megaversity-logo.png'

export default function BrandLogo({ height = 32, className }: { height?: number; className?: string }) {
  const [failed, setFailed] = useState(false)
  if (failed) {
    return <span className={className} style={{ fontWeight: 800, fontSize: height * 0.55, letterSpacing: '0.02em', lineHeight: 1 }}>메가버시티 <small style={{ fontWeight: 700, fontSize: '0.6em' }}>MEGAVERSITY</small></span>
  }
  // eslint-disable-next-line @next/next/no-img-element
  return <img src={LOGO_SRC} alt="메가버시티 MEGAVERSITY" height={height} style={{ height, width: 'auto', maxWidth: '100%', objectFit: 'contain', flexShrink: 0, display: 'block' }} className={className} onError={() => setFailed(true)} />
}
