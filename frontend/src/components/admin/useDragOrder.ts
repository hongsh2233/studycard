'use client'

import { useState } from 'react'

/**
 * 표 행 드래그 앤 드롭 순서 바꾸기(설계서 20.1) — HTML5 drag 이벤트.
 * 키보드 사용자를 위해 화면에 ↑↓ 버튼도 같이 둔다(move).
 */
export function useDragOrder<T extends { id: number }>(items: T[], setItems: (v: T[]) => void) {
  const [dragId, setDragId] = useState<number | null>(null)
  const [overId, setOverId] = useState<number | null>(null)

  const moveTo = (fromId: number, toId: number) => {
    if (fromId === toId) return
    const next = [...items]
    const from = next.findIndex((x) => x.id === fromId)
    const to = next.findIndex((x) => x.id === toId)
    const [m] = next.splice(from, 1)
    next.splice(to, 0, m)
    setItems(next)
  }

  const move = (id: number, delta: -1 | 1) => {
    const i = items.findIndex((x) => x.id === id)
    const j = i + delta
    if (j < 0 || j >= items.length) return
    moveTo(id, items[j].id)
  }

  const rowProps = (id: number) => ({
    draggable: true,
    onDragStart: (e: React.DragEvent) => { setDragId(id); e.dataTransfer.effectAllowed = 'move' },
    onDragOver: (e: React.DragEvent) => { e.preventDefault(); setOverId(id) },
    onDragLeave: () => setOverId((v) => (v === id ? null : v)),
    onDrop: (e: React.DragEvent) => { e.preventDefault(); if (dragId !== null) moveTo(dragId, id); setDragId(null); setOverId(null) },
    onDragEnd: () => { setDragId(null); setOverId(null) },
  })

  return { rowProps, overId, move }
}
