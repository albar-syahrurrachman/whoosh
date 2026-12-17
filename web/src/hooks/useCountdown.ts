import { useEffect, useState } from 'react'

export function useCountdown(expiresAt?: string): number {
  const [seconds, setSeconds] = useState(() =>
    expiresAt ? Math.max(0, Math.floor((new Date(expiresAt).getTime() - Date.now()) / 1000)) : 0,
  )

  useEffect(() => {
    if (!expiresAt) {
      return
    }

    const update = () => {
      setSeconds(Math.max(0, Math.floor((new Date(expiresAt).getTime() - Date.now()) / 1000)))
    }

    update()
    const timer = window.setInterval(update, 1_000)

    return () => window.clearInterval(timer)
  }, [expiresAt])

  return seconds
}
