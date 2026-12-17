import type { ReactNode } from 'react'

interface StatusMessageProps {
  title: string
  children?: ReactNode
  tone?: 'neutral' | 'error'
}

export function StatusMessage({ title, children, tone = 'neutral' }: StatusMessageProps) {
  return (
    <div
      role={tone === 'error' ? 'alert' : 'status'}
      className={`rounded-xl border px-5 py-6 ${
        tone === 'error'
          ? 'border-[#C8102E] bg-[#FFF4F5] text-[#8A0B23]'
          : 'border-[#C9CFD6] bg-white text-[#1B2430]'
      }`}
    >
      <p className="font-bold">{title}</p>
      {children && <div className="mt-2 text-sm leading-6">{children}</div>}
    </div>
  )
}
