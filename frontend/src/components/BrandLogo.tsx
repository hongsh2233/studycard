// 회사 로고(메가버시티) — 이미지를 코드에 함께 묶어(import) 배포한다.
// public/ 폴더 복사 여부와 상관없이 /_next/static/ 아래로 항상 함께 나간다.
import logo from '@/assets/megaversity-logo.png'

export default function BrandLogo({ height = 32, className }: { height?: number; className?: string }) {
  // eslint-disable-next-line @next/next/no-img-element
  return <img src={logo.src} alt="메가버시티 MEGAVERSITY" height={height} style={{ height, width: 'auto', maxWidth: '100%', objectFit: 'contain', flexShrink: 0, display: 'block' }} className={className} />
}
