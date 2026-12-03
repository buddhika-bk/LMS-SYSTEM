import { Fragment, useEffect, useMemo, useRef, useState, type FormEvent, type KeyboardEvent } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { api, type Workspace } from '../api'
import { useLanguage } from '../language'
import { Button, Icon, Notice, APP_NAME } from '../ui'
import { useLoad } from './common'
import './tutor.css'

type SourceKind = 'page' | 'question' | 'tute' | 'assignment'
type Source = { id: string; kind?: SourceKind; grade: number | null; chapter: number | null; page?: number; part?: number; lessonName?: string; lessonNameSi?: string | null; label: string; labelSi?: string }
type Translation = { answer: string; finalAnswer: string | null; followUps: string[] }
type Target = 'si' | 'en'
type Message = { id: number; role: 'user' | 'assistant'; content: string; finalAnswer: string | null; language: string; mode: 'ai' | 'textbook' | null; sources: Source[]; followUps: string[]; translations?: Partial<Record<Target, Translation>>; createdAt: string }
type Conversation = { id: number; title: string; grade: number; topicId: number | null; chapter: number | null; updatedAt?: string }
type Lesson = { chapter: number; title: string; titleSi: string | null; objectives: string[]; hasPages: boolean }
type Status = { aiEnabled: boolean; provider: 'gemini' | 'anthropic' | null; grades: number[]; myGrades: number[]; defaultGrade: number; lessons: Record<string, Lesson[]>; chapters: number; pages: number; questions: number }
type Reply = 'auto' | 'si' | 'en' | 'singlish' | 'both'

const generalExamples: Record<Exclude<Reply, 'auto'>, string[]> = {
  si: ['භාග එකතු කරන්නේ කොහොමද?', 'ත්‍රිකෝණයක වර්ගඵලය සොයන්නේ කොහොමද?', '2x + 3 = 11 විසඳන්න'],
  en: ['How do I add fractions with different denominators?', 'What is the Pythagoras relation?', 'Explain how to find 25% of 80'],
  singlish: ['bhaga ekathu karanne kohomada?', 'triangle eke area eka hoyanne kohomada?', '2x + 3 = 11 wisadanne kohomada?'],
  both: ['පයිතගරස් සම්බන්ධය කුමක්ද?', 'භාග එකතු කරන්නේ කොහොමද?', 'ප්‍රතිශත ගණනය කරන්නේ කොහොමද?'],
}

/** Starter questions once a lesson is chosen, in the reply language. */
function lessonExamples(reply: Exclude<Reply, 'auto'>, name: string): string[] {
  return {
    si: [`"${name}" පාඩම සරලව පැහැදිලි කරන්න`, 'මේ පාඩමෙන් උදාහරණයක් පියවරෙන් පියවර පෙන්වන්න', 'පුහුණු වීමට ප්‍රශ්නයක් දෙන්න'],
    en: [`Explain the "${name}" lesson simply`, 'Show me a worked example from this lesson', 'Give me a practice question'],
    singlish: [`"${name}" padama lesiyen kiyala denna`, 'me padamen example ekak step by step pennanna', 'practice karanna prashnayak denna'],
    both: [`"${name}" පාඩම සරලව පැහැදිලි කරන්න`, 'මේ පාඩමෙන් උදාහරණයක් පෙන්වන්න', 'පුහුණු වීමට ප්‍රශ්නයක් දෙන්න'],
  }[reply]
}

/**
 * Math tutor: the student chooses a grade (6–11) and a lesson, then asks in Sinhala, English or Singlish. Answers
 * are built from that lesson's textbook pages, question bank, tutes and assignments, with a clear final answer.
 */
export function MathTutorPage({ data }: { data: Workspace }) {
  const { t, locale } = useLanguage()
  const [params] = useSearchParams()
  const status = useLoad<Status>('/tutor/status')
  const list = useLoad<{ conversations: Conversation[] }>('/tutor/conversations')
  const linkedTopic = data.topics.find(topic => String(topic.id) === params.get('topic') && topic.chapterNumber)
  const [conversation, setConversation] = useState<Conversation>()
  const [messages, setMessages] = useState<Message[]>([])
  const [reply, setReply] = useState<Reply>('auto')
  const [grade, setGrade] = useState<number | undefined>(linkedTopic?.grade)
  const [chapter, setChapter] = useState<number | null>(linkedTopic?.chapterNumber ?? null)
  const [picking, setPicking] = useState(false)
  const [filter, setFilter] = useState('')
  const [text, setText] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [pending, setPending] = useState('')
  // Which version of each answer is shown (original or a translation), and which one is being translated.
  const [views, setViews] = useState<Record<number, Target | undefined>>({})
  const [translating, setTranslating] = useState<{ id: number; to: Target }>()
  const log = useRef<HTMLDivElement>(null)
  const input = useRef<HTMLTextAreaElement>(null)

  const grades = status.data?.grades ?? []
  const activeGrade = conversation?.grade ?? grade ?? status.data?.defaultGrade ?? 6
  const activeChapter = conversation ? conversation.chapter : chapter
  const lessons = useMemo(() => status.data?.lessons[String(activeGrade)] ?? [], [status.data, activeGrade])
  const lesson = lessons.find(item => item.chapter === activeChapter)
  const lessonTitle = (item: Lesson) => locale === 'en' || !item.titleSi ? item.title : item.titleSi
  const shown = lessons.filter(item => !filter.trim() || `${item.chapter} ${item.title} ${item.titleSi ?? ''}`.toLowerCase().includes(filter.trim().toLowerCase()))

  useEffect(() => { log.current?.scrollTo({ top: log.current.scrollHeight, behavior: 'smooth' }) }, [messages, pending])

  async function open(item: Conversation) {
    setError('')
    try {
      const result = await api<{ conversation: Conversation; messages: Message[] }>(`/tutor/conversations/${item.id}`)
      setConversation(result.conversation)
      setMessages(result.messages)
      setGrade(result.conversation.grade); setChapter(result.conversation.chapter); setPicking(false)
    } catch (reason) { setError((reason as Error).message) }
  }

  function startNew() {
    setConversation(undefined); setMessages([]); setError(''); input.current?.focus()
  }

  /** A different grade or lesson starts a fresh conversation, so answers never mix lessons. */
  function choose(nextGrade: number, nextChapter: number | null) {
    setGrade(nextGrade); setChapter(nextChapter); setPicking(false); setFilter('')
    if (conversation && (conversation.grade !== nextGrade || conversation.chapter !== nextChapter)) startNew()
    else input.current?.focus()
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
        message, conversationId: conversation?.id ?? null, grade: activeGrade, chapter: activeChapter ?? null, language: reply,
      })
      setConversation(result.conversation)
      setMessages(current => [...current, ...result.messages])
      if (!conversation) list.reload()
    } catch (reason) {
      setError((reason as Error).message)
      setText(message)
    } finally { setBusy(false); setPending(''); input.current?.focus() }
  }

  /** Translate an answer into Sinhala or English (saved on the server, so the second time is instant). */
  async function translate(message: Message, to: Target) {
    if (message.translations?.[to]) { setViews(current => ({ ...current, [message.id]: to })); return }
    setTranslating({ id: message.id, to }); setError('')
    try {
      const result = await api<{ translation: Translation }>(`/tutor/messages/${message.id}/translate`, 'POST', { to })
      setMessages(current => current.map(item => item.id === message.id ? { ...item, translations: { ...item.translations, [to]: result.translation } } : item))
      setViews(current => ({ ...current, [message.id]: to }))
    } catch (reason) { setError((reason as Error).message) } finally { setTranslating(undefined) }
  }

  function submit(event: FormEvent) { event.preventDefault(); void ask(text) }
  function keys(event: KeyboardEvent<HTMLTextAreaElement>) {
    if (event.key === 'Enter' && !event.shiftKey) { event.preventDefault(); void ask(text) }
  }

  const topicFor = (g: number | null, c: number | null) => data.topics.find(topic => topic.grade === g && topic.chapterNumber === c)
  const replyKey: Exclude<Reply, 'auto'> = reply === 'auto' ? (locale === 'en' ? 'en' : 'si') : reply
  const exampleSet = lesson ? lessonExamples(replyKey, replyKey === 'en' || replyKey === 'singlish' || !lesson.titleSi ? lesson.title : lesson.titleSi) : generalExamples[replyKey]

  function sourceChip(source: Source) {
    const kind = source.kind ?? 'page'
    const topic = topicFor(source.grade, source.chapter)
    const label = kind === 'page'
      ? `${t(`${source.grade} ශ්‍රේ.`, `G${source.grade}`)} · ${locale === 'si' && source.lessonNameSi ? source.lessonNameSi : source.lessonName} · ${t(`පිටුව ${source.page}`, `p. ${source.page}`)}`
      : kind === 'question' ? `${t('ප්‍රශ්න බැංකුව', 'Question bank')}: ${locale === 'si' && source.labelSi ? source.labelSi : source.label}`
        : `${kind === 'tute' ? t('ටියුට්', 'Tute') : t('පැවරුම', 'Assignment')}: ${source.label}`
    const icon = kind === 'page' ? 'book' : kind === 'question' ? 'check' : 'download'
    const content = <><Icon name={icon} size={14} /> <span className="source-text">{label}</span></>
    return <li key={source.id} className={`source-${kind}`}>{topic ? <Link to={`/topics/${topic.id}`} title={label}>{content}</Link> : <span title={label}>{content}</span>}</li>
  }

  return <div className="tutor-page">
    <aside className="panel tutor-history" aria-label={t('පෙර සංවාද', 'Past conversations')}>
      <Button onClick={startNew}><Icon name="add" size={18} /> {t('නව ප්‍රශ්නයක්', 'New question')}</Button>
      <h2>{t('මගේ සංවාද', 'My conversations')}</h2>
      {list.data?.conversations.length ? <ul>{list.data.conversations.map(item => <li key={item.id} className={conversation?.id === item.id ? 'active' : ''}>
        <button type="button" className="history-open" onClick={() => void open(item)}>
          <Icon name="messages" size={16} /><span>{item.title}<small>{t(`${item.grade} ශ්‍රේණිය`, `Grade ${item.grade}`)}{item.chapter ? t(` · පාඩම ${item.chapter}`, ` · Lesson ${item.chapter}`) : ''}</small></span></button>
        <button type="button" className="history-delete" aria-label={t('මකන්න', 'Delete')} onClick={() => void remove(item)}><Icon name="close" size={14} /></button>
      </li>)}</ul> : <p className="meta">{t('ඔබ අසන ප්‍රශ්න මෙහි සුරැකේ.', 'Your questions are saved here.')}</p>}
    </aside>

    <section className="panel tutor-chat">
      <header className="tutor-head">
        <span className="tutor-avatar" aria-hidden="true">∑</span>
        <div><h1>{t('ගණිත සහායක', 'Math tutor')}</h1>
          <p>{status.data ? t(`6–11 ශ්‍රේණි · පාඩම් ${status.data.chapters} · පෙළපොත් පිටු ${status.data.pages} · ප්‍රශ්න ${status.data.questions}`, `Grades 6–11 · ${status.data.chapters} lessons · ${status.data.pages} textbook pages · ${status.data.questions} checked questions`) : t('පෙළපොත් පූරණය වෙමින්…', 'Loading textbooks…')}</p></div>
        {status.data && <span className={`tutor-mode ${status.data.aiEnabled ? 'ai' : 'book'}`}>{status.data.aiEnabled ? t('AI පැහැදිලි කිරීම්', 'AI explanations') + (status.data.provider === 'gemini' ? ' · Gemini' : status.data.provider === 'anthropic' ? ' · Claude' : '') : t('පෙළපොත් ප්‍රකාරය', 'Textbook mode')}</span>}
      </header>

      <div className="tutor-focus">
        <div className="grade-chips" role="group" aria-label={t('ශ්‍රේණිය', 'Grade')}>
          {grades.map(item => <button key={item} type="button" aria-pressed={activeGrade === item} className={activeGrade === item ? 'active' : ''}
            onClick={() => choose(item, null)}>{t(`${item} ශ්‍රේ.`, `G${item}`)}{status.data?.myGrades.includes(item) && <span className="mine-dot" title={t('ඔබේ පන්තිය', 'Your class')} />}</button>)}
        </div>
        <button type="button" className={`lesson-button ${lesson ? 'chosen' : ''}`} onClick={() => setPicking(value => !value)} aria-expanded={picking}>
          <Icon name="book" size={16} />
          <span>{lesson ? t(`පාඩම ${lesson.chapter} · ${lessonTitle(lesson)}`, `Lesson ${lesson.chapter} · ${lesson.title}`) : t('පාඩමක් තෝරන්න', 'Choose a lesson')}</span>
          <span className={`lesson-chevron ${picking ? 'open' : ''}`} aria-hidden="true"><Icon name="right" size={14} /></span>
        </button>
        <div className="reply-switch" role="group" aria-label={t('පිළිතුරු භාෂාව', 'Reply language')}>
          {([['auto', t('ස්වයං', 'Auto')], ['si', 'සිංහල'], ['en', 'English'], ['singlish', 'Singlish'], ['both', 'සිං + En']] as [Reply, string][]).map(([key, label]) =>
            <button key={key} type="button" aria-pressed={reply === key} className={reply === key ? 'active' : ''} onClick={() => setReply(key)}>{label}</button>)}
        </div>
      </div>

      {picking && <div className="lesson-picker">
        <div className="lesson-picker-head">
          <strong>{t(`${activeGrade} ශ්‍රේණියේ පාඩම්`, `Grade ${activeGrade} lessons`)}</strong>
          <input type="search" value={filter} onChange={event => setFilter(event.target.value)} placeholder={t('පාඩමක් සොයන්න…', 'Search lessons…')} aria-label={t('පාඩමක් සොයන්න', 'Search lessons')} />
        </div>
        <ul>
          <li><button type="button" className={activeChapter === null ? 'active' : ''} onClick={() => choose(activeGrade, null)}>
            <span className="lesson-no">∗</span><span><strong>{t('ඕනෑම පාඩමක්', 'Any lesson')}</strong><small>{t('ප්‍රශ්නයට ගැළපෙන පාඩම සහායක සොයා ගනී', 'The tutor finds the matching lesson')}</small></span></button></li>
          {shown.map(item => <li key={item.chapter}><button type="button" className={activeChapter === item.chapter ? 'active' : ''} onClick={() => choose(activeGrade, item.chapter)}>
            <span className="lesson-no">{item.chapter}</span><span><strong>{lessonTitle(item)}</strong><small>{locale === 'en' ? item.titleSi : item.title}</small></span></button></li>)}
        </ul>
      </div>}

      <div className="tutor-log" ref={log} role="log" aria-live="polite" aria-label={t('සංවාදය', 'Conversation')}>
        {!messages.length && !pending && <div className="tutor-welcome">
          <span className="tutor-avatar big" aria-hidden="true">∑</span>
          {lesson ? <>
            <h2>{t(`${activeGrade} ශ්‍රේණිය · පාඩම ${lesson.chapter}`, `Grade ${activeGrade} · Lesson ${lesson.chapter}`)}<br />{lessonTitle(lesson)}</h2>
            {lesson.objectives.length > 0 && <div className="lesson-card">
              <strong>{t('මෙම පාඩමෙන් ඉගෙන ගන්නේ', 'In this lesson you learn to')}</strong>
              <ul>{lesson.objectives.map(line => <li key={line}>{line}</li>)}</ul>
            </div>}
            <p>{t('මෙම පාඩමේ පෙළපොත, ප්‍රශ්න බැංකුව, ටියුට් සහ පැවරුම් ඇසුරින් පිළිතුරු දෙමි. ඕනෑම ප්‍රශ්නයක් අහන්න.', 'I’ll answer from this lesson’s textbook pages, question bank, tutes and assignments. Ask anything.')}</p>
          </> : <>
            <h2>{t('ආයුබෝවන්! මම ඔබේ ගණිත මිතුරා.', 'Hi! I’m your maths friend.')}</h2>
            <ol className="tutor-steps">
              <li><span>1</span>{t('ශ්‍රේණිය තෝරන්න', 'Choose your grade')}</li>
              <li><span>2</span>{t('පාඩම තෝරන්න', 'Choose the lesson')}</li>
              <li><span>3</span>{t('සිංහලෙන්, English හෝ Singlish වලින් අහන්න', 'Ask in Sinhala, English or Singlish')}</li>
            </ol>
            <Button variant="outline" onClick={() => setPicking(true)}><Icon name="book" size={16} /> {t('පාඩමක් තෝරන්න', 'Choose a lesson')}</Button>
          </>}
          <div className="tutor-examples">{exampleSet.map(example => <button type="button" key={example} onClick={() => void ask(example)}>{example}</button>)}</div>
        </div>}
        {messages.map(message => message.role === 'user'
          ? <p key={message.id} className="tutor-bubble mine">{message.content}</p>
          : (() => {
            const view = views[message.id]
            const shown = view ? message.translations?.[view] : undefined
            const content = shown?.answer ?? message.content
            const final = shown ? shown.finalAnswer : message.finalAnswer
            const followUps = shown?.followUps ?? message.followUps
            const answerLanguage = view ?? message.language
            const targets = (['si', 'en'] as Target[]).filter(to => to !== message.language)
            return <article key={message.id} className="tutor-bubble theirs" lang={answerLanguage === 'si' ? 'si' : 'en'}>
              <span className="bubble-name"><span className="tutor-avatar small" aria-hidden="true">∑</span>{APP_NAME}
                <span className={`mode-tag ${message.mode}`}>{message.mode === 'ai' ? t('AI', 'AI') : t('පෙළපොත', 'Textbook')}</span>
                {view && <span className="mode-tag translated">{view === 'si' ? 'සිංහල පරිවර්තනය' : 'English translation'}</span>}</span>
              <div className="bubble-text">{content.split(/\n*-{3}\s*English\s*-{3}\n*/).map((part, index) =>
                <Fragment key={index}>{index > 0 && <span className="bubble-divider">English</span>}{part}</Fragment>)}</div>
              {final && <div className="final-answer"><Icon name="check" size={16} />
                <span>{answerLanguage === 'singlish' ? 'Uththaraya' : answerLanguage === 'en' ? 'Answer' : 'පිළිතුර'}</span><strong>{final}</strong></div>}
              {status.data?.aiEnabled && <div className="tutor-translate" role="group" aria-label={t('පරිවර්තනය', 'Translate')}>
                <Icon name="function" size={14} />
                {view && <button type="button" onClick={() => setViews(current => ({ ...current, [message.id]: undefined }))}>{t('මුල් පිළිතුර', 'Original')}</button>}
                {targets.filter(to => to !== view).map(to => {
                  const busyHere = translating?.id === message.id && translating.to === to
                  return <button key={to} type="button" disabled={Boolean(translating)} onClick={() => void translate(message, to)}>
                    {busyHere ? t('පරිවර්තනය කරමින්…', 'Translating…') : to === 'si' ? 'සිංහලට පරිවර්තනය' : 'Translate to English'}</button>
                })}
              </div>}
              {message.sources.length > 0 && <ul className="tutor-sources" aria-label={t('මූලාශ්‍ර', 'Sources')}>{message.sources.map(sourceChip)}</ul>}
              {followUps.length > 0 && <div className="tutor-followups">{followUps.map(item =>
                <button type="button" key={item} disabled={busy} onClick={() => void ask(item)}>{item}</button>)}</div>}
            </article>
          })())}
        {pending && <><p className="tutor-bubble mine">{pending}</p>
          <div className="tutor-bubble theirs typing" role="status"><span /><span /><span /> <small>{t('පාඩම, පෙළපොත සහ ප්‍රශ්න බැංකුව පරීක්ෂා කරමින්…', 'Checking the lesson, textbook and question bank…')}</small></div></>}
      </div>

      <form className="tutor-input" onSubmit={submit}>
        {error && <Notice>{error}</Notice>}
        <div className="tutor-compose">
          <textarea ref={input} rows={2} value={text} maxLength={1500} onChange={event => setText(event.target.value)} onKeyDown={keys}
            placeholder={lesson ? t(`"${lessonTitle(lesson)}" ගැන ඔබේ ප්‍රශ්නය… (Enter = යවන්න)`, `Your question about "${lesson.title}"… (Enter to send)`) : t('ඔබේ ගණිත ප්‍රශ්නය ලියන්න… (Enter = යවන්න)', 'Type your maths question… (Enter to send)')} aria-label={t('ගණිත ප්‍රශ්නය', 'Maths question')} />
          <Button type="submit" disabled={busy || !text.trim()} aria-label={t('යවන්න', 'Send')}><Icon name="right" size={20} /></Button>
        </div>
        <p className="meta tutor-note">{t('පිළිතුරු පෙළපොත් සහ ගුරුවරුන් පරීක්ෂා කළ ප්‍රශ්න ඇසුරින් සකසයි. සැකයක් ඇත්නම් ගුරුවරයාගෙන් අහන්න.', 'Answers use your textbooks and teacher-checked questions. If something seems wrong, check with your teacher.')}</p>
      </form>
    </section>
  </div>
}
