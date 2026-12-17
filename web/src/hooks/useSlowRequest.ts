import { useEffect, useState } from 'react'

export function useSlowRequest(isPending: boolean): boolean {
  const [isSlow, setIsSlow] = useState(false)

  useEffect(() => {
    if (!isPending) {
      const resetTimer = window.setTimeout(() => setIsSlow(false), 0)

      return () => window.clearTimeout(resetTimer)
    }

    const timer = window.setTimeout(() => setIsSlow(true), 5_000)

    return () => window.clearTimeout(timer)
  }, [isPending])

  return isSlow
}
