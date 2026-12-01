import { Fragment, useEffect, useRef, useState, type FormEvent, type KeyboardEvent } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { api, type Workspace } from '../api'
import { useLanguage } from '../language'
import { Button, Icon, Notice, APP_NAME } from '../ui'
import { byChapter, lessonName, useLoad } from './common'
import './tutor.css'

type Source = { id: string; grade: number; chapter: number; page: number; part: number; lessonName: string; lessonNameSi: string | null; label: string }
type Message = { id: number; role: 'user' | 'assistant'; content: string; language: string; mode: 'ai' | 'textbook' | null; sources: Source[]; followUps: string[]; createdAt: string }
type Conversation = { id: number; title: string; grade: number; topicId: number | null; updatedAt?: string }
type Status = { aiEnabled: boolean; provider: 'gemini' | 'anthropic' | null; grades: number[]; chapters: number; pages: number }
type Reply = 'auto' | 'si' | 'en' | 'singlish' | 'both'

const examples: Record<Exclude<Reply, 'auto'>, string[]> = {
  si: ['භාග එකතු කරන්නේ කොහොමද?', 'ත්‍රිකෝණයක වර්ගඵලය සොයන්නේ කොහොමද?', '2x + 3 = 11 විසඳන්න'],
  en: ['How do I add fractions with different denominators?', 'What is the Pythagoras relation?', 'Explain how to find 25% of 80'],
  singlish: ['bhaga ekathu karanne kohomada?', 'wargapalaya hoyanne kohomada?', '2x + 3 = 11 wisadanne kohomada?'],
  both: ['පයිතගරස් සම්බන්ධය කුමක්ද?', 'භාග එකතු කරන්නේ කොහොමද?', 'ප්‍රතිශත ගණනය කරන්නේ කොහොමද?'],
}

/** Math tutor: asks the tutor (grounded in the Grade 6–11 textbooks) in Sinhala, English or Singlish. */
export function MathTutorPage({ data }: { data: Workspace }) {
  const { t, locale } = useLanguage()
  const [params] = useSearchParams()
  const status = useLoad<Status>('/tutor/status')
  const list = useLoad<{ conversations: Conversation[] }>('/tutor/conversations')
  const [conversation, setConversation] = useState<Conversation>()
  const [messages, setMessages] = useState<Message[]>([])
  const [reply, setReply] = useState<Reply>('auto')
  const [grade, setGrade] = useState<number>()
  const [topicId, setTopicId] = useState(params.get('topic') ?? '')
  const [text, setText] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [pending, setPending] = useState('')
  const log = useRef<HTMLDivElement>(null)
  const input = useRef<HTMLTextAreaElement>(null)
  const grades = status.data?.grades ?? []
  const activeGrade = conversation?.grade ?? grade ?? grades[0]
  const lessons = data.topics.filter(topic => topic.grade === activeGrade && topic.chapterNumber).sort(byChapter)

  useEffect(() => { log.current?.scrollTo({ top: log.current.scrollHeight, behavior: 'smooth' }) }, [messages, pending])

  async function open(item: Conversation) {
    setError('')
    try {
      const result = await api<{ conversation: Conversation; messages: Message[] }>(`/tutor/conversations/${item.id}`)
      setConversation(result.conversation)
      setMessages(result.messages)
    } catch (reason) { setError((reason as Error).message) }
  }

  function startNew() {
    setConversation(undefined); setMessages([]); setError(''); input.current?.focus()
  }

  async function remove(item: Conversation) {
    try {
      await api(`/tutor/conversations/${item.id}`, 'DELETE')
      if (conversation?.id === item.id) startNew()
      list.reload()
    } catch (reason) { setError((reason as Error).message) }
  }

  async function ask(question: string) {
    const message = question.trim()
    if (!message || busy) return
    setBusy(true); setError(''); setPending(message); setText('')
    try {
      const result = await api<{ conversation: Conversation; messages: Message[] }>('/tutor/ask', 'POST', {
        message, conversationId: conversation?.id ?? null, topicId: !conversation && topicId ? Number(topicId) : null,
        language: reply, grade: activeGrade ?? null,
      })
      setConversation(result.conversation)
      setMessages(current => [...current, ...result.messages])
      if (!conversation) list.reload()
    } catch (reason) {
      setError((reason as Error).message)
      setText(message)
    } finally { setBusy(false); setPending(''); input.current?.focus() }
  }

  function submit(event: FormEvent) { event.preventDefault(); void ask(text) }
  function keys(event: KeyboardEvent<HTMLTextAreaElement>) {
    if (event.key === 'Enter' && !event.shiftKey) { event.preventDefault(); void ask(text) }
  }

  const lessonLink = (source: Source) => data.topics.find(topic => topic.grade === source.grade && topic.chapterNumber === source.chapter)
  const exampleSet = examples[reply === 'auto' ? (locale === 'en' ? 'en' : 'si') : reply]

  return <div className="tutor-page">
    <aside className="panel tutor-history" aria-label={t('පෙර සංවාද', 'Past conversations')}>
      <Button onClick={startNew}><Icon name="add" size={18} /> {t('නව ප්‍රශ්නයක්', 'New question')}</Button>
      <h2>{t('මගේ සංවාද', 'My conversations')}</h2>
      {list.data?.conversations.length ? <ul>{list.data.conversations.map(item => <li key={item.id} className={conversation?.id === item.id ? 'active' : ''}>
        <button type="button" className="history-open" onClick={() => void open(item)}>
          <Icon name="messages" size={16} /><span>{item.title}</span></button>
        <button type="button" className="history-delete" aria-label={t('මකන්න', 'Delete')} onClick={() => void remove(item)}><Icon name="close" size={14} /></button>
      </li>)}</ul> : <p className="meta">{t('ඔබ අසන ප්‍රශ්න මෙහි සුරැකේ.', 'Your questions are saved here.')}</p>}
    </aside>

    <section className="panel tutor-chat">
      <header className="tutor-head">
        <span className="tutor-avatar" aria-hidden="true">∑</span>
        <div><h1>{t('ගණිත සහායක', 'Math tutor')}</h1>
          <p>{status.data ? t(`${status.data.grades.join(', ')} ශ්‍රේණි පෙළපොත් · පාඩම් ${status.data.chapters} · පිටු ${status.data.pages}`, `Grade ${status.data.grades.join(', ')} textbooks · ${status.data.chapters} lessons · ${status.data.pages} pages`) : t('පෙළපොත් පූරණය වෙමින්…', 'Loading textbooks…')}</p></div>
        {status.data && <span className={`tutor-mode ${status.data.aiEnabled ? 'ai' : 'book'}`}>{status.data.aiEnabled ? t('AI පැහැදිලි කිරීම්', 'AI explanations') + (status.data.provider === 'gemini' ? ' · Gemini' : status.data.provider === 'anthropic' ? ' · Claude' : '') : t('පෙළපොත් ප්‍රකාරය', 'Textbook mode')}</span>}
      </header>

      <div className="tutor-controls">
        <div className="reply-switch" role="group" aria-label={t('පිළිතුරු භාෂාව', 'Reply language')}>
          {([['auto', t('ස්වයංක්‍රීය', 'Auto')], ['si', 'සිංහල'], ['en', 'English'], ['singlish', 'Singlish'], ['both', 'සිංහල + English']] as [Reply, string][]).map(([key, label]) =>
            <button key={key} type="button" aria-pressed={reply === key} className={reply === key ? 'active' : ''} onClick={() => setReply(key)}>{label}</button>)}
        </div>
        {grades.length > 1 && !conversation && <select value={activeGrade} onChange={event => { setGrade(Number(event.target.value)); setTopicId('') }} aria-label={t('ශ්‍රේණිය', 'Grade')}>
          {grades.map(item => <option key={item} value={item}>{t(`${item} ශ්‍රේණිය`, `Grade ${item}`)}</option>)}</select>}
        {!conversation && <select value={topicId} onChange={event => setTopicId(event.target.value)} aria-label={t('පාඩම', 'Lesson')}>
          <option value="">{t('ඕනෑම පාඩමක්', 'Any lesson')}</option>
          {lessons.map(topic => <option key={topic.id} value={topic.id}>{lessonName(topic, locale)}</option>)}</select>}
      </div>

      <div className="tutor-log" ref={log} role="log" aria-live="polite" aria-label={t('සංවාදය', 'Conversation')}>
        {!messages.length && !pending && <div className="tutor-welcome">
          <span className="tutor-avatar big" aria-hidden="true">∑</span>
          <h2>{t('ආයුබෝවන්! මම ඔබේ ගණිත මිතුරා.', 'Hi! I’m your maths friend.')}</h2>
          <p>{t('සිංහලෙන්, ඉංග්‍රීසියෙන් හෝ Singlish වලින් ඕනෑම ගණිත ප්‍රශ්නයක් අහන්න. ඔබේ පෙළපොත ඇසුරින් පියවරෙන් පියවර පැහැදිලි කරන්නම්.', 'Ask any maths question in Sinhala, English or Singlish. I’ll explain it step by step from your textbook.')}</p>
          <div className="tutor-examples">{exampleSet.map(example => <button type="button" key={example} onClick={() => void ask(example)}>{example}</button>)}</div>
        </div>}
        {messages.map(message => message.role === 'user'
          ? <p key={message.id} className="tutor-bubble mine">{message.content}</p>
          : <article key={message.id} className="tutor-bubble theirs">
            <span className="bubble-name"><span className="tutor-avatar small" aria-hidden="true">∑</span>{APP_NAME}
              <span className={`mode-tag ${message.mode}`}>{message.mode === 'ai' ? t('AI', 'AI') : t('පෙළපොත', 'Textbook')}</span></span>
            <div className="bubble-text">{message.content.split(/\n*-{3}\s*English\s*-{3}\n*/).map((part, index) =>
              <Fragment key={index}>{index > 0 && <span className="bubble-divider">English</span>}{part}</Fragment>)}</div>
            {message.sources.length > 0 && <ul className="tutor-sources" aria-label={t('මූලාශ්‍ර', 'Sources')}>{message.sources.map(source => {
              const topic = lessonLink(source)
              const label = `${t(`${source.grade} ශ්‍රේ.`, `G${source.grade}`)} · ${locale === 'si' && source.lessonNameSi ? source.lessonNameSi : source.lessonName} · ${t(`පිටුව ${source.page}`, `p. ${source.page}`)}`
              return <li key={source.id}>{topic ? <Link to={`/topics/${topic.id}`}><Icon name="book" size={14} /> {label}</Link> : <span><Icon name="book" size={14} /> {label}</span>}</li>
            })}</ul>}
            {message.followUps.length > 0 && <div className="tutor-followups">{message.followUps.map(item =>
              <button type="button" key={item} disabled={busy} onClick={() => void ask(item)}>{item}</button>)}</div>}
          </article>)}
        {pending && <><p className="tutor-bubble mine">{pending}</p>
          <div className="tutor-bubble theirs typing" role="status"><span /><span /><span /> <small>{t('පෙළපොතේ සොයමින් පැහැදිලි කරමින්…', 'Checking the textbook and explaining…')}</small></div></>}
      </div>

      <form className="tutor-input" onSubmit={submit}>
        {error && <Notice>{error}</Notice>}
        <div className="tutor-compose">
          <textarea ref={input} rows={2} value={text} maxLength={1500} onChange={event => setText(event.target.value)} onKeyDown={keys}
            placeholder={t('ඔබේ ගණිත ප්‍රශ්නය ලියන්න… (Enter = යවන්න)', 'Type your maths question… (Enter to send)')} aria-label={t('ගණිත ප්‍රශ්නය', 'Maths question')} />
          <Button type="submit" disabled={busy || !text.trim()} aria-label={t('යවන්න', 'Send')}><Icon name="right" size={20} /></Button>
        </div>
        <p className="meta tutor-note">{t('පිළිතුරු පෙළපොත් ඇසුරින් සකසයි. සැකයක් ඇත්නම් ගුරුවරයාගෙන් අහන්න.', 'Answers are based on your textbooks. If something seems wrong, check with your teacher.')}</p>
      </form>
    </section>
  </div>
}
