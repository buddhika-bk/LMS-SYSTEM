import type { Locale, Theme } from './language'

export type Role = 'student' | 'teacher' | 'parent' | 'admin'
export type User = { id: number; name: string; email: string; role: Role; locale: Locale; theme: Theme; bio: string; avatarUrl: string | null }
export type Topic = {
  id: number; title: string; subtitle: string; description: string; slug: string; chapter: string; grade: number
  page: number; reading: string; example: string; mastery: number | null; minutes: number; sourceTitle?: string | null
  titleEn?: string | null; chapterNumber?: number | null
}
export type Assignment = {
  id: number; title: string; description: string; status: string; classId: number; className: string
  topicId: number; dueDate: string | null; questionCount: number; attemptId: number | null
}
export type Attempt = {
  id: number; assignmentId: number; title: string; status: string; score: number | null; total: number
  submittedAt: string | null; studentName: string; feedback: string | null
}
export type AttemptDetail = Pick<Attempt, 'id' | 'title' | 'status' | 'score' | 'total' | 'feedback'> & {
  questions: {
    id: number; prompt: string; type: string; options: string[]; marks: number; response: string | null
    correct: boolean | null; feedback: string | null; attachment: string | boolean | null
  }[]
}
export type LessonQuestion = {
  id: number; topicId: number; prompt: string; type: string; options: string[]
  answer: string; explanation: string; marks: number; status: string
}
export type Learner = { id: number; name: string; email: string; classIds: number[]; mastery: number | null }
export type ChildWork = { practice: number; tutes: number; assignments: number; papers: number }
export type Child = {
  id: number; name: string; grade: number; mastery: number | null; work: ChildWork
  topics: { id: number; title: string; titleEn: string | null; chapterNumber: number | null; progress: number | null; mastery: number | null
    status: 'not_started' | 'in_progress' | 'completed' }[]
}
/** The grades this system teaches (the server's copy is App\Domain\Grades). */
export const GRADES = [9, 10, 11] as const
export type SchoolClass = { id: number; name: string; grade: number; studentCount: number }
export type Textbook = {
  id: number; title: string; edition: string; status: string; pageCount: number
  hasFile: boolean; error?: string | null; topicId?: number | null; grade: number; revision: number; canEdit?: boolean
  pages: { page: number; text: string; needsReview: boolean }[]
}
export type Workspace = {
  user: User
  institution: { id: number; name: string; demo?: boolean }
  topics: Topic[]
  assignments: Assignment[]
  attempts: Attempt[]
  classes: SchoolClass[]
  students: Learner[]
  children: Child[]
  questions: LessonQuestion[]
  textbooks: Textbook[]
  audit: { id: number; action: string; resource: string; actor: string; createdAt: string }[]
  preferences: { inApp: boolean; email: boolean }
  stats: { mastery: number | null; completed: number; assigned: number; streak: number; studyMinutes: number | null; reviewCount: number }
  users: (User & { status: string })[]
  guardianLinks: { guardianId: number; guardianName: string; studentId: number; studentName: string; verifiedAt: string; consentedAt: string }[]
  notifications: { id: number; title: string; message: string; path: string; createdAt: string; readAt: string | null }[]
  features?: { game: boolean }
  subscription?: SubscriptionBrief | null
  childSubscriptions?: SubscriptionBrief[]
}
/** A student's subscription at a glance (workspace payload; see subscription-lock.tsx). */
export type SubscriptionBrief = {
  studentId: number; name: string; plan: 'senior'; status: 'trial' | 'active' | 'expiring' | 'expired'
  expiresAt: string; daysLeft: number; locked: boolean; pending: boolean
}
export type TutorResult = {
  answer: string
  sourceRefs: { title?: string; textbook?: string; chapter?: string; page?: number; edition?: string }[]
  status: string
  confidenceBand: string
}

export class ApiError extends Error {
  status: number
  /** Validation messages per field (Laravel's "errors"), e.g. { "parent.phone": ["…"] }. */
  fields: Record<string, string[]>

  constructor(status: number, message: string, fields: Record<string, string[]> = {}) {
    super(message)
    this.status = status
    this.fields = fields
  }
}

let csrfToken = ''

export async function api<T>(path: string, method = 'GET', body?: object, extraHeaders?: Record<string, string>) {
  const english = document.documentElement.lang === 'en'
  const changesState = method !== 'GET'
  const isForm = body instanceof FormData
  if (changesState && !csrfToken) {
    csrfToken = (await api<{ csrfToken: string }>('/auth/csrf')).csrfToken
  }
  const headers = new Headers({ Accept: 'application/json', 'Accept-Language': english ? 'en' : 'si' })
  if (changesState) headers.set('X-CSRF-TOKEN', csrfToken)
  if (body && !isForm) headers.set('Content-Type', 'application/json')
  for (const [name, value] of Object.entries(extraHeaders ?? {})) headers.set(name, value)

  let response: Response
  try {
    response = await fetch('/api/v1' + path, {
      method,
      credentials: 'same-origin',
      headers,
      body: isForm ? body : body ? JSON.stringify(body) : undefined,
    })
  } catch {
    throw new ApiError(0, english ? 'The connection was lost. Try again.' : 'සම්බන්ධතාවය අහිමි වුණා. නැවත උත්සාහ කරන්න.')
  }
  const result = await response.json().catch(() => null)
  if (!response.ok) failure(response, result, path, english)
  if (result?.csrfToken) csrfToken = result.csrfToken
  if (path === '/auth/logout') csrfToken = ''
  return result as T
}

/**
 * POST to an endpoint that answers with server-sent events (the math tutor's streamed answers): onEvent is called
 * for each event as it arrives, and the promise resolves when the stream ends. Errors before the stream starts
 * (validation, sign-in, subscription) are thrown as ApiError, like api().
 */
export async function apiStream(path: string, body: object | FormData, onEvent: (event: string, data: unknown) => void) {
  const english = document.documentElement.lang === 'en'
  if (!csrfToken) csrfToken = (await api<{ csrfToken: string }>('/auth/csrf')).csrfToken
  let response: Response
  try {
    response = await fetch('/api/v1' + path, {
      method: 'POST',
      credentials: 'same-origin',
      // FormData (files) sets its own multipart Content-Type.
      headers: { Accept: 'application/json, text/event-stream', 'Accept-Language': english ? 'en' : 'si', 'X-CSRF-TOKEN': csrfToken,
        ...(body instanceof FormData ? {} : { 'Content-Type': 'application/json' }) },
      body: body instanceof FormData ? body : JSON.stringify(body),
    })
  } catch {
    throw new ApiError(0, english ? 'The connection was lost. Try again.' : 'සම්බන්ධතාවය අහිමි වුණා. නැවත උත්සාහ කරන්න.')
  }
  if (!response.ok || !response.body) failure(response, await response.json().catch(() => null), path, english)
  const reader = response.body!.getReader()
  const decoder = new TextDecoder()
  let buffer = ''
  for (;;) {
    const { done, value } = await reader.read()
    buffer += decoder.decode(value, { stream: !done })
    let end: number
    while ((end = buffer.indexOf('\n\n')) >= 0) {
      const block = buffer.slice(0, end)
      buffer = buffer.slice(end + 2)
      const event = /^event: (.*)$/m.exec(block)?.[1] ?? 'message'
      const data = /^data: (.*)$/m.exec(block)?.[1]
      if (data !== undefined) onEvent(event, JSON.parse(data))
    }
    if (done) return
  }
}

/** Turn an error response into an ApiError (and tell the app when the session or subscription ended). */
function failure(response: Response, result: { message?: string; code?: string; errors?: Record<string, string[]> } | null, path: string, english: boolean): never {
  if (response.status === 419) csrfToken = ''
  if (response.status === 401 && !path.startsWith('/auth/')) {
    // The sign-in session ended (idle timeout or signed out elsewhere): let the app return to the sign-in page.
    csrfToken = ''
    window.dispatchEvent(new CustomEvent('session-expired'))
    throw new ApiError(401, english ? 'Your session has ended. Please sign in again.' : 'ඔබේ පිවිසුම් කාලය අවසන්. කරුණාකර නැවත පිවිසෙන්න.')
  }
  if (response.status === 402 && result?.code === 'subscription_expired') {
    // The student's subscription ran out mid-session: the app reloads the workspace and shows the lock screen.
    window.dispatchEvent(new CustomEvent('subscription-expired'))
  }
  const fields = result?.errors
  const message = response.status >= 500
    ? (english ? 'The service is unavailable. Try again.' : 'සේවාවට සම්බන්ධ වීමට නොහැකි වුණා. නැවත උත්සාහ කරන්න.')
    : (fields && Object.values(fields)[0]?.[0]) || result?.message || (english ? 'Could not complete this action.' : 'මෙම ක්‍රියාව සම්පූර්ණ කිරීමට නොහැකි වුණා.')
  throw new ApiError(response.status, message, fields ?? {})
}
