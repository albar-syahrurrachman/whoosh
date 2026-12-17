import type { ApiEnvelope, ApiErrors } from '../types/api'

const API_URL = (import.meta.env.VITE_API_URL || 'http://localhost:8000/api').replace(/\/$/, '')

export class ApiError extends Error {
  status: number
  errors: ApiErrors

  constructor(message: string, status: number, errors: ApiErrors = {}) {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.errors = errors
  }

  get code(): string | null {
    const code = this.errors.code

    return typeof code === 'string' ? code : null
  }
}

export function validationMessages(errors: ApiErrors): string[] {
  return Object.values(errors).flatMap((value) =>
    Array.isArray(value) ? value : [value],
  )
}

export async function apiFetch<T>(
  path: string,
  options: RequestInit = {},
): Promise<ApiEnvelope<T>> {
  const token = localStorage.getItem('whoosh_token')
  const controller = new AbortController()
  const timeout = window.setTimeout(() => controller.abort(), 10_000)
  const headers = new Headers(options.headers)

  if (!headers.has('Accept')) {
    headers.set('Accept', 'application/json')
  }

  if (options.body && !headers.has('Content-Type')) {
    headers.set('Content-Type', 'application/json')
  }

  if (token) {
    headers.set('Authorization', `Bearer ${token}`)
  }

  try {
    const response = await fetch(`${API_URL}${path}`, {
      ...options,
      headers,
      signal: controller.signal,
    })
    const payload = (await response.json()) as ApiEnvelope<T> & {
      errors?: ApiErrors
    }

    if (!response.ok) {
      if (response.status === 401) {
        localStorage.removeItem('whoosh_token')
        localStorage.removeItem('whoosh_user')
        window.dispatchEvent(new Event('whoosh:unauthorized'))
      }

      throw new ApiError(
        payload.message || 'Permintaan tidak dapat diproses.',
        response.status,
        payload.errors || {},
      )
    }

    return payload
  } catch (error) {
    if (error instanceof ApiError) {
      throw error
    }

    if (controller.signal.aborted) {
      throw new ApiError('Server terlalu lama merespons. Silakan coba kembali.', 0)
    }

    throw new ApiError('Tidak dapat terhubung ke server.', 0)
  } finally {
    window.clearTimeout(timeout)
  }
}
