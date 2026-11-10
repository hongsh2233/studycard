/** @type {import('next').NextConfig} */
// 교회(ncpcog) frontend와 같은 구성. 호스팅이 아직 미정이라 두 방식을 모두 지원한다.
//  - 기본(`npm run build`): Node 서버(next start) + /api → 라라벨 프록시 — 교회와 같음.
//  - 일반 PHP 호스팅(`npm run build:static`): 정적 파일(out/)로 빌드 → 라라벨 public/에 그대로 복사.
//    관리자 화면은 브라우저에서 /api를 부르는 구조라 서버가 필요 없다. 그래서 주소에 번호가 들어가는
//    화면은 /admin/terms/edit?id=12 처럼 쿼리로 둔다(정적 빌드는 [id] 같은 동적 경로를 만들 수 없음).
const isStatic = process.env.STATIC_EXPORT === '1'

const nextConfig = {
  reactStrictMode: true,
  poweredByHeader: false,
  trailingSlash: isStatic,
  ...(isStatic
    ? { output: 'export', images: { unoptimized: true } }
    : {
        async rewrites() {
          const apiUrl = process.env.NEXT_PUBLIC_API_URL ?? 'http://localhost:8000'
          return [{ source: '/api/:path*', destination: `${apiUrl}/api/:path*` }]
        },
      }),
}

export default nextConfig
