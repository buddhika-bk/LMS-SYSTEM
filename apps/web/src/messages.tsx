import { useCallback, useEffect, useRef, useState, type FormEvent } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { api, ApiError, type User } from './api'
import { useLanguage, type Translate } from './language'
import { Button, Empty, Field, Icon, Notice, PageTitle } from './ui'
import './messages.css'

type Contact = { id: number; name: string; unreadCount: number; lastActivity: string | null }
type Message = {
  id: number
  senderId: number
  body: string | null
  createdAt: string
  readAt: string | null
  attachment: { name: string; url: string; size: number } | null
}
type Thread = { contact: Pick<Contact, 'id' | 'name'>; messages: Message[]; nextBefore: number | null }
const CHAT_REFRESH_MS = 5000
const ATTACHMENT_LIMIT = 8 * 1024 * 1024

function chatError(error: unknown, t: Translate) {
  if (error instanceof ApiError) {
    if (error.status === 404 || error.status === 403) {
      return t('මේ සංවාදයට දැන් ප්‍රවේශ විය නොහැක.', 'This conversation is no longer available.')
    }
    if (error.status === 422 || error.status === 413) {
      return t('පණිවිඩය සහ ගොනු වර්ගය හෝ ප්‍රමාණය පරීක්ෂා කරන්න.', 'Check the message, attachment type, and file size.')
    }
    if (error.status === 429) {
      return t('මඳ වේලාවකින් නැවත උත්සාහ කරන්න.', 'Wait a moment and try again.')
    }
  }
  return t('සම්බන්ධතාවය පරීක්ෂා කර නැවත උත්සාහ කරන්න.', 'Check your connection and try again.')
}

function Avatar({ name }: { name: string }) {
  return <span className="avatar message-avatar" aria-hidden="true">{Array.from(name)[0]?.toLocaleUpperCase()}</span>
}

function mergeMessages(current: Message[], incoming: Message[]) {
  const unique = new Map(current.map(message => [message.id, message]))
  for (const message of incoming) unique.set(message.id, message)
  return Array.from(unique.values()).sort((a, b) => a.id - b.id)
}

export function Messages({ user }: { user: User }) {
  const { t } = useLanguage()
  const [params] = useSearchParams()
  const [query, setQuery] = useState('')
  const [contacts, setContacts] = useState<Contact[]>([])
  const [version, setVersion] = useState(0)
  const refreshContacts = useCallback(() => setVersion(value => value + 1), [])
  const [loading, setLoading] = useState(true)
  const [failure, setFailure] = useState<{ error: unknown }>()

  useEffect(() => {
    let current = true
    let pending = false
    const url = '/messages/contacts?' + new URLSearchParams({ q: query.trim() })
    async function load() {
      if (pending || document.hidden) return
      pending = true
      try {
        const data = await api<{ contacts: Contact[] }>(url)
        if (current) {
          setContacts(data.contacts)
          setFailure(undefined)
        }
      } catch (error) {
        if (current) setFailure({ error })
      } finally {
        pending = false
        if (current) setLoading(false)
      }
    }
    const debounce = window.setTimeout(() => void load(), query ? 240 : 0)
    const polling = window.setInterval(() => void load(), CHAT_REFRESH_MS)
    return () => {
      current = false
      window.clearTimeout(debounce)
      window.clearInterval(polling)
    }
  }, [query, version])

  const selected = params.get('contact')
  const contactId = selected && /^\d+$/.test(selected) ? Number(selected) : contacts.length === 1 && !query ? contacts[0].id : null
  const title = user.role === 'student' ? t('ඔබේ ගුරුවරු', 'Your teachers') : t('ඔබේ සිසුන්', 'Your students')

  return <>
    <PageTitle title={t('පණිවිඩ', 'Messages')} description={user.role === 'student'
      ? t('ඔබේ පන්තියේ ගුරුවරයෙකුට පණිවිඩ යවන්න.', 'Send a message to a teacher in your class.')
      : t('ඔබේ පන්තිවල සිසුන් සමඟ කතා කරන්න.', 'Talk with students in your classes.')} />
    <div className="messages-layout">
      <aside className="panel message-contacts">
        <h2>{title}</h2>
        <Field label={t('නම අනුව සොයන්න', 'Search by name')}>
          <input type="search" maxLength={120} value={query} onChange={event => setQuery(event.target.value)} />
        </Field>
        {failure && <Notice>{chatError(failure.error, t)}</Notice>}
        {loading && <p role="status">{t('සම්බන්ධතා පූරණය වෙමින්…', 'Loading contacts…')}</p>}
        {!loading && !contacts.length && !failure && <p>{query
          ? t('ගැළපෙන නමක් හමු වූයේ නැත.', 'No matching contacts.')
          : t('ඔබේ පන්තියට සම්බන්ධ ගිණුම් මෙහි පෙන්වයි.', 'Contacts appear once you share a class.')}</p>}
        <ul className="message-contact-list">
          {contacts.map(contact => <li key={contact.id}>
            <Link to={`/messages?contact=${contact.id}`} aria-current={contactId === contact.id ? 'page' : undefined}>
              <Avatar name={contact.name} /><strong>{contact.name}</strong>
              {contact.unreadCount > 0 && <span className="message-unread" aria-label={t(`නොකියවූ පණිවිඩ ${contact.unreadCount}`, `${contact.unreadCount} unread messages`)}>{contact.unreadCount}</span>}
            </Link>
          </li>)}
        </ul>
      </aside>
      {contactId ? <Conversation key={contactId} contactId={contactId} userId={user.id} refreshContacts={refreshContacts} />
        : <Empty icon="people" title={t('සංවාදයක් තෝරන්න', 'Choose a conversation')}>
          {t('පණිවිඩයක් යැවීමට වම් පසින් නමක් තෝරන්න.', 'Select a contact to send a message.')}
        </Empty>}
    </div>
  </>
}

function Conversation({ contactId, userId, refreshContacts }: { contactId: number; userId: number; refreshContacts: () => void }) {
  const { locale, t } = useLanguage()
  const endpoint = `/messages/contacts/${contactId}`
  const [contact, setContact] = useState<Thread['contact']>()
  const [messages, setMessages] = useState<Message[]>([])
  const [nextBefore, setNextBefore] = useState<number | null>(null)
  const [loading, setLoading] = useState(true)
  const [historyBusy, setHistoryBusy] = useState(false)
  const [sending, setSending] = useState(false)
  const [body, setBody] = useState('')
  const [file, setFile] = useState<File>()
  const [loadError, setLoadError] = useState<{ error: unknown }>()
  const [sendError, setSendError] = useState('')
  const fileInput = useRef<HTMLInputElement>(null)
  const history = useRef<HTMLDivElement>(null)
  const fetchedThrough = useRef(0)
  const readThrough = useRef(0)
  const lastId = messages.at(-1)?.id

  useEffect(() => {
    let current = true
    let pending = false
    async function fetchLatest() {
      if (pending || document.hidden) return
      pending = true
      try {
        const after = fetchedThrough.current
        const data = await api<Thread>(endpoint + '/thread' + (after ? `?after=${after}` : ''))
        if (!current) return
        setContact(data.contact)
        setLoadError(undefined)
        if (!after) setNextBefore(data.nextBefore)
        if (data.messages.length) {
          fetchedThrough.current = data.messages.at(-1)!.id
          setMessages(existing => mergeMessages(existing, data.messages))
        }
        const newestUnread = data.messages.reduce((latest, message) =>
          message.senderId !== userId && !message.readAt ? message.id : latest, 0)
        if (newestUnread > readThrough.current) {
          try {
            await api(endpoint + '/read', 'PATCH', { through: newestUnread })
            readThrough.current = newestUnread
            if (current) refreshContacts()
          } catch {
            // The next poll retries marking the unread messages.
            fetchedThrough.current = after
          }
        }
      } catch (error) {
        if (current) {
          setLoadError({ error })
          if (error instanceof ApiError && (error.status === 404 || error.status === 403)) {
            setContact(undefined)
            setMessages([])
            setNextBefore(null)
            fetchedThrough.current = 0
          }
        }
      } finally {
        pending = false
        if (current) setLoading(false)
      }
    }
    void fetchLatest()
    const poll = window.setInterval(() => void fetchLatest(), CHAT_REFRESH_MS)
    return () => {
      current = false
      window.clearInterval(poll)
    }
  }, [endpoint, refreshContacts, userId])

  useEffect(() => {
    const pane = history.current
    if (pane && lastId) pane.scrollTop = pane.scrollHeight
  }, [lastId])

  async function loadOlder() {
    if (!nextBefore || historyBusy) return
    setHistoryBusy(true)
    try {
      const data = await api<Thread>(`${endpoint}/thread?before=${nextBefore}`)
      setMessages(existing => mergeMessages(existing, data.messages))
      setNextBefore(data.nextBefore)
    } catch (error) {
      setLoadError({ error })
    } finally {
      setHistoryBusy(false)
    }
  }

  function clearFile() {
    setFile(undefined)
    if (fileInput.current) fileInput.current.value = ''
  }

  async function send(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if ((!body.trim() && !file) || sending) return
    setSending(true)
    setSendError('')
    try {
      const form = new FormData()
      if (body.trim()) form.set('body', body.trim())
      if (file) form.set('file', file)
      const message = await api<Message>(endpoint + '/thread', 'POST', form)
      setMessages(existing => mergeMessages(existing, [message]))
      setBody('')
      clearFile()
      refreshContacts()
    } catch (error) {
      setSendError(chatError(error, t))
    } finally {
      setSending(false)
    }
  }

  const date = new Intl.DateTimeFormat(locale === 'en' ? 'en-LK' : 'en-GB', {
    dateStyle: 'short', timeStyle: 'short', timeZone: 'Asia/Colombo',
  })

  return <section className="panel conversation">
    <header className="message-thread-header">
      {contact && <Avatar name={contact.name} />}
      <h2>{contact?.name ?? t('සංවාදය', 'Conversation')}</h2>
    </header>
    {loadError && <div className="message-notice"><Notice>{chatError(loadError.error, t)}</Notice></div>}
    <div className="message-history" ref={history} role="log" aria-label={t('සංවාද ඉතිහාසය', 'Conversation history')}>
      {nextBefore && <Button className="message-older" variant="outline" onClick={loadOlder} disabled={historyBusy}>
        {t('පෙර පණිවිඩ බලන්න', 'Load earlier messages')}
      </Button>}
      {loading && <p role="status">{t('පණිවිඩ පූරණය වෙමින්…', 'Loading messages…')}</p>}
      {!loading && !messages.length && !loadError && <p className="message-start">
        {t('මේ සංවාදය අරඹන්න. පහළින් පණිවිඩයක් ලියන්න.', 'Start the conversation by writing a message below.')}
      </p>}
      {messages.map(message => {
        const mine = message.senderId === userId
        return <article className={`direct-message ${mine ? 'outgoing' : 'incoming'}`} key={message.id}>
          <span className="message-who">{mine ? t('ඔබ', 'You') : contact?.name}</span>
          {message.body && <p>{message.body}</p>}
          {message.attachment && <a className="message-attachment" href={message.attachment.url} download>
            <Icon name="file" size={18} /><span>{message.attachment.name}</span>
            <span className="message-file-size">({Math.max(1, Math.ceil(message.attachment.size / 1024))} KB)</span>
          </a>}
          <time dateTime={message.createdAt}>{date.format(new Date(message.createdAt))}</time>
        </article>
      })}
    </div>
    {contact && <form className="message-compose" onSubmit={send}>
      {sendError && <Notice>{sendError}</Notice>}
      <Field label={t('ඔබේ පණිවිඩය', 'Your message')}>
        <textarea rows={2} maxLength={2000} value={body} disabled={sending} onChange={event => setBody(event.target.value)} />
      </Field>
      <div className="message-compose-actions">
        <label className="button outline message-file-button">
          <Icon name="file" size={18} /> {t('ගොනුවක් එක් කරන්න', 'Attach file')}
          <input type="file" ref={fileInput} className="message-file-input" accept=".pdf,.jpg,.jpeg,.png,.txt"
            disabled={sending} aria-label={t('ගොනුවක් එක් කරන්න', 'Attach file')} aria-describedby="message-file-rules"
            onChange={event => {
              const selected = event.target.files?.item(0)
              setSendError('')
              if (selected && selected.size > ATTACHMENT_LIMIT) {
                clearFile()
                setSendError(t('8 මෙගාබයිට් හෝ ඊට අඩු ගොනුවක් තෝරන්න.', 'Choose a file up to 8 MB.'))
              } else {
                setFile(selected ?? undefined)
              }
            }} />
        </label>
        <Button type="submit" disabled={sending || (!body.trim() && !file)}>
          {sending ? t('යවමින්…', 'Sending…') : t('යවන්න', 'Send')} <Icon name="right" size={18} />
        </Button>
      </div>
      {file && <div className="message-selected-file">
        <span>{file.name}</span>
        <Button variant="text" onClick={clearFile} disabled={sending} aria-label={t('ගොනුව ඉවත් කරන්න', 'Remove attachment')}>
          <Icon name="close" size={18} />
        </Button>
      </div>}
      <p id="message-file-rules" className="message-file-rules">{t('පීඩීඑෆ්, ඡායාරූප හෝ පෙළ ගොනු · උපරිම 8 මෙගාබයිට්', 'PDF, JPEG, PNG or TXT · up to 8 MB')}</p>
    </form>}
  </section>
}
