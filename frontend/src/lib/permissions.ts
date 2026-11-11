import type { AdminUser, Area } from './adminApi'

// 설계서 12장 RBAC — 백엔드 User::permissionMap()이 내려준 값으로 메뉴·버튼을 보이고 숨긴다(실제 차단은 서버에서)
export function canRead(user: AdminUser | null, area: Area): boolean {
  return !!user && !!user.permissions?.[area]
}

export function canWrite(user: AdminUser | null, area: Area): boolean {
  return !!user && user.permissions?.[area] === 'write'
}
