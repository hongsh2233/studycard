'use client'

import { useEffect, useRef, useState } from 'react'
import s from '@/styles/admin.module.css'
import d from './ConfirmDialog.module.css'

export interface ConfirmOptions {
  title: string
  message: React.ReactNode
  confirmLabel: string
  danger?: boolean
  /** 사유 입력이 필요한 경우(정지·반려) */
  reasonLabel?: string
  reasonRequired?: boolean
  /** 되돌릴 수 없는 작업 — 입력해야 하는 확인 문구 */
  typeToConfirm?: string
}

/**
 * 위험 액션 재확인 모달(설계서 14.2·15·29장) — 브라우저 confirm/prompt 대신 화면 안에서.
 * 사용: const [dialog, confirm] = useConfirm(); if (!(await confirm({...}))) return
 */
export function useConfirm(): [React.ReactNode, (o: ConfirmOptions) => Promise<{ reason: string } | null>] {
  const [opts, setOpts] = useState<ConfirmOptions | null>(null)
  const resolver = useRef<(v: { reason: string } | null) => void>()

  const confirm = (o: ConfirmOptions) => new Promise<{ reason: string } | null>((resolve) => {
    resolver.current = resolve
    setOpts(o)
  })
  const close = (v: { reason: string } | null) => {
    resolver.current?.(v)
    setOpts(null)
  }

  return [opts ? <Dialog key={opts.title} opts={opts} onClose={close} /> : null, confirm]
}

function Dialog({ opts, onClose }: { opts: ConfirmOptions; onClose: (v: { reason: string } | null) => void }) {
  const [reason, setReason] = useState('')
  const [typed, setTyped] = useState('')
  const ref = useRef<HTMLDialogElement>(null)

  useEffect(() => {
    ref.current?.showModal()
  }, [])

  const blocked = (opts.reasonRequired && !reason.trim()) || (!!opts.typeToConfirm && typed.trim() !== opts.typeToConfirm)

  return (
    <dialog ref={ref} className={d.dialog} aria-labelledby="confirm-title" onCancel={(e) => { e.preventDefault(); onClose(null) }}>
      <form method="dialog" onSubmit={(e) => { e.preventDefault(); if (!blocked) onClose({ reason: reason.trim() }) }}>
        <h2 id="confirm-title" className={d.title}>{opts.title}</h2>
        <div className={d.message}>{opts.message}</div>
        {opts.reasonLabel && (
          <div className={s.field}>
            <label className={s.label} htmlFor="confirm-reason">{opts.reasonLabel}{opts.reasonRequired && <span className={s.req}>*</span>}</label>
            <textarea id="confirm-reason" className={s.input} rows={3} value={reason} onChange={(e) => setReason(e.target.value)} maxLength={500} autoFocus />
          </div>
        )}
        {opts.typeToConfirm && (
          <div className={s.field}>
            <label className={s.label} htmlFor="confirm-typed">확인을 위해 <b>{opts.typeToConfirm}</b> 을(를) 입력하세요</label>
            <input id="confirm-typed" className={s.input} value={typed} onChange={(e) => setTyped(e.target.value)} autoFocus={!opts.reasonLabel} />
          </div>
        )}
        <div className={d.buttons}>
          <button type="button" className={s.btnGhost} onClick={() => onClose(null)}>취소</button>
          <button type="submit" className={opts.danger ? s.btnDanger : s.btn} disabled={blocked}>{opts.confirmLabel}</button>
        </div>
      </form>
    </dialog>
  )
}
