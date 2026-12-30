import { Fragment, useEffect, useMemo, useRef, useState, type ClipboardEvent, type FormEvent, type KeyboardEvent } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { api, apiStream, GRADES, type Workspace } from '../api'
import { useLanguage } from '../language'
import { Button, Icon, Notice, APP_NAME } from '../ui'
import { useLoad } from './common'
import './tutor.css'

type SourceKind = 'page' | 'question' | 'tute' | 'assignment' | 'web'
type Source = { id: string; kind?: SourceKind; grade: number | null; chapter: number | null; page?: number; part?: number; medium?: 'si' | 'en'; url?: string; lessonName?: string; lessonNameSi?: string | null; label: string; labelSi?: string }
type Step = { title: string; work: string; note: string }
type Attachment = { index: number; name: string; mime: string; url: string }
type Translation = { answer: string; finalAnswer: string | null; followUps: string[]; intro?: string; steps?: Step[]; check?: string | null; tryThis?: string | null }
type Target = 'si' | 'en'
type Message = { id: number; role: 'user' | 'assistant'; content: string; finalAnswer: string | null; language: string; mode: 'ai' | 'textbook' | null; sources: Source[]; followUps: string[]; translations?: Partial<Record<Target, Translation>>; createdAt: string
  intro?: string | null; steps?: Step[]; check?: string | null; tryThis?: string | null; attachments?: Attachment[] }
type Conversation = { id: number; title: string; grade: number; topicId: number | null; chapter: number | null; updatedAt?: string }
type Lesson = { chapter: number; title: string; titleSi: string | null; objectives: string[]; objectivesSi?: string[]; hasPages: boolean }
type Status = { aiEnabled: boolean; provider: 'gemini' | 'anthropic' | null; grades: number[]; myGrades: number[]; defaultGrade: number; lessons: Record<string, Lesson[]>; chapters: number; pages: number; questions: number }
type Reply = 'auto' | 'si' | 'en' | 'singlish' | 'both'

const MAX_FILES = 3

/** Text written as Sinhala, then "--- English ---", then English (the Sinhala + English reply), with a divider. */
function BothLanguages({ text }: { text: string }) {
  return <>{text.split(/\n*-{3}\s*English\s*-{3}\n*/).map((part, index) =>
    <Fragment key={index}>{index > 0 && <span className="bubble-divider">English</span>}{part}</Fragment>)}</>
}

/** The solution as numbered steps, the way a teacher writes it on the board: the rule, the maths line, why. */
function StepList({ steps, language }: { steps: Step[]; language: string }) {
  const word = language === 'si' || language === 'both' ? 'පියවර' : 'Step'
  // In a Sinhala + English reply a title is "Sinhala / English" and a note is Sinhala, a new line, then English.
  const both = language === 'both'
  return <ol className="tutor-steps-list">{steps.map((step, index) => <li key={index}>
    <span className="step-no" aria-hidden="true">{index + 1}</span>
    <div className="step-body">
      <span className="step-title"><small>{word} {index + 1}</small>{both ? step.title.split(' / ').map((part, i) => <span key={i} className={i ? 'step-en' : ''}>{part}</span>) : step.title}</span>
      {step.work && <div className="step-work">{step.work}</div>}
      {step.note && <p className="step-note">{both ? step.note.split('\n').map((part, i) => <span key={i} className={i ? 'step-en' : ''}>{part}</span>) : step.note}</p>}
    </div>
  </li>)}</ol>
}

/** Phone photos are large: images are shrunk to at most 1800 px (JPEG) before upload, which keeps them sharp enough to read. */
async function shrink(file: File): Promise<File> {
  if (!/^image\/(jpeg|png|webp)$/.test(file.type) || file.size < 900_000) return file
  try {
    const bitmap = await createImageBitmap(file)
    const scale = Math.min(1, 1800 / Math.max(bitmap.width, bitmap.height))
    const canvas = document.createElement('canvas')
    canvas.width = Math.round(bitmap.width * scale); canvas.height = Math.round(bitmap.height * scale)
    canvas.getContext('2d')!.drawImage(bitmap, 0, 0, canvas.width, canvas.height)
    const blob = await new Promise<Blob | null>(done => canvas.toBlob(done, 'image/jpeg', 0.86))
    return blob && blob.size < file.size ? new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file
  } catch { return file }
}

function AttachmentList({ files }: { files: Attachment[] }) {
  return <div className="tutor-attachments">{files.map(file => file.mime.startsWith('image/')
    ? <a key={file.index} href={file.url} target="_blank" rel="noopener noreferrer" title={file.name}><img src={file.url} alt={file.name} /></a>
    : <a key={file.index} className="file-chip" href={file.url} target="_blank" rel="noopener noreferrer"><Icon name="file" size={16} /> {file.name}</a>)}</div>
}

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
 * Math tutor: the student chooses a grade (9–11) and a lesson, then asks in Sinhala, English or Singlish. Answers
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
  /** The explanation so far while the tutor is writing it (streamed). */
  const [draft, setDraft] = useState('')
  const [draftSteps, setDraftSteps] = useState<Step[]>([])
  // Photos or PDFs to send with the next question, and the ones sent with the question being answered.
  const [files, setFiles] = useState<File[]>([])
  const [pendingFiles, setPendingFiles] = useState<Attachment[]>([])
  const picker = useRef<HTMLInputElement>(null)
  // Which version of each answer is shown (original or a translation), and which one is being translated.
  const [views, setViews] = useState<Record<number, Target | undefined>>({})
  const [translating, setTranslating] = useState<{ id: number; to: Target }>()
  const log = useRef<HTMLDivElement>(null)
  const input = useRef<HTMLTextAreaElement>(null)

  const grades = status.data?.grades ?? []
  // A conversation about a grade that is no longer taught continues with the student's own grade.
  const activeGrade = [conversation?.grade, grade, status.data?.defaultGrade].find(value => GRADES.some(item => item === value)) ?? GRADES[0]
  const activeChapter = conversation ? conversation.chapter : chapter
  const lessons = useMemo(() => status.data?.lessons[String(activeGrade)] ?? [], [status.data, activeGrade])
  const lesson = lessons.find(item => item.chapter === activeChapter)
  const lessonTitle = (item: Lesson) => locale === 'en' || !item.titleSi ? item.title : item.titleSi
  const shown = lessons.filter(item => !filter.trim() || `${item.chapter} ${item.title} ${item.titleSi ?? ''}`.toLowerCase().includes(filter.trim().toLowerCase()))

  // The conversation grows down the page: a new answer is brought into view from its top (so it is read from the
  // start), and while the tutor is writing, the page follows the newest line.
  useEffect(() => {
    const last = log.current?.lastElementChild as HTMLElement | null | undefined
    if (last?.classList.contains('theirs')) last.scrollIntoView({ behavior: 'smooth', block: 'start' })
  }, [messages])
  useEffect(() => {
    if (pending) (log.current?.lastElementChild as HTMLElement | null | undefined)?.scrollIntoView({ behavior: 'smooth', block: 'end' })
  }, [pending, draft])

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

  /** Add photos/PDFs (from the button, a paste or a drop), at most three, images shrunk for upload. */
  async function attach(list: FileList | File[]) {
    const accepted = [...list].filter(file => /^image\//.test(file.type) || file.type === 'application/pdf')
    if (accepted.length < [...list].length) setError(t('ඡායාරූප සහ පීඩීඑෆ් ගොනු පමණක් අමුණන්න.', 'Only images (JPG, PNG) and PDF files can be attached.'))
    const ready = await Promise.all(accepted.map(shrink))
    const big = ready.find(file => file.size > 8 * 1024 * 1024)
    if (big) setError(t(`"${big.name}" ඉතා විශාලයි (උපරිම 8 මෙගාබයිට්).`, `"${big.name}" is too large (8 MB at most).`))
    setFiles(current => [...current, ...ready.filter(file => file.size <= 8 * 1024 * 1024)].slice(0, MAX_FILES))
  }

  async function ask(question: string, withFiles: File[] = []) {
    const message = question.trim()
    if ((!message && !withFiles.length) || busy) return
    setBusy(true); setError(''); setPending(message || t('📎 අමුණා ඇති ගැටලුව', '📎 The attached problem')); setText(''); setDraft(''); setDraftSteps([])
    setPendingFiles(withFiles.map((file, index) => ({ index, name: file.name, mime: file.type, url: URL.createObjectURL(file) })))
    setFiles([])
    try {
      // The answer streams in: the explanation appears while it is written, then the saved message replaces it.
      let result: { conversation: Conversation; messages: Message[] } | null = null
      let failed = ''
      const fields = { message, conversationId: conversation?.id ?? null, grade: activeGrade, chapter: activeChapter ?? null, language: reply }
      let body: object | FormData = fields
      if (withFiles.length) {
        const form = new FormData()
        for (const [key, value] of Object.entries(fields)) if (value !== null) form.append(key, String(value))
        withFiles.forEach(file => form.append('files[]', file))
        body = form
      }
      await apiStream('/tutor/ask/stream', body, (event, data) => {
        if (event === 'delta') { const delta = data as { text: string; steps?: Step[] }; setDraft(delta.text); setDraftSteps(delta.steps ?? []) }
        else if (event === 'done') result = data as { conversation: Conversation; messages: Message[] }
        else if (event === 'error') failed = (data as { message: string }).message
      })
      const finished = result as { conversation: Conversation; messages: Message[] } | null
      if (!finished) throw new Error(failed || t('පිළිතුර ලබා ගත නොහැකි විය. නැවත උත්සාහ කරන්න.', 'The answer could not be loaded. Please try again.'))
      setConversation(finished.conversation)
      setMessages(current => [...current, ...finished.messages])
      if (!conversation) list.reload()
    } catch (reason) {
      setError((reason as Error).message)
      setText(message)
      setFiles(withFiles)
    } finally {
      setBusy(false); setPending(''); setDraft(''); setDraftSteps([])
      setPendingFiles(current => { current.forEach(file => URL.revokeObjectURL(file.url)); return [] })
      input.current?.focus()
    }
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

  function submit(event: FormEvent) { event.preventDefault(); void ask(text, files) }
  function keys(event: KeyboardEvent<HTMLTextAreaElement>) {
    if (event.key === 'Enter' && !event.shiftKey) { event.preventDefault(); void ask(text, files) }
  }
  /** A screenshot or photo pasted into the question box is attached. */
  function paste(event: ClipboardEvent<HTMLTextAreaElement>) {
    const pasted = [...event.clipboardData.files]
    if (pasted.length) { event.preventDefault(); void attach(pasted) }
  }

  const topicFor = (g: number | null, c: number | null) => data.topics.find(topic => topic.grade === g && topic.chapterNumber === c)
  const replyKey: Exclude<Reply, 'auto'> = reply === 'auto' ? (locale === 'en' ? 'en' : 'si') : reply
  const objectives = locale === 'en' ? lesson?.objectives ?? [] : lesson?.objectivesSi ?? []
  const exampleSet = lesson ? lessonExamples(replyKey, replyKey === 'en' || replyKey === 'singlish' || !lesson.titleSi ? lesson.title : lesson.titleSi) : generalExamples[replyKey]

  function sourceChip(source: Source) {
    const kind = source.kind ?? 'page'
    const topic = topicFor(source.grade, source.chapter)
    const medium = source.medium === 'si' ? t('සිංහල මාධ්‍ය', 'Sinhala medium') : source.medium === 'en' ? t('ඉංග්‍රීසි මාධ්‍ය', 'English medium') : ''
    const label = kind === 'page'
      ? `${t(`${source.grade} ශ්‍රේ.`, `G${source.grade}`)} · ${locale === 'si' && source.lessonNameSi ? source.lessonNameSi : source.lessonName} · ${t(`පිටුව ${source.page}`, `p. ${source.page}`)}${medium ? ` · ${medium}` : ''}`
      : kind === 'question' ? `${t('ප්‍රශ්න බැංකුව', 'Question bank')}: ${locale === 'si' && source.labelSi ? source.labelSi : source.label}`
        : kind === 'web' ? `${t('වෙබ්', 'Web')}: ${source.label}`
          : `${kind === 'tute' ? t('ටියුට්', 'Tute') : t('පැවරුම', 'Assignment')}: ${source.label}`
    const icon = kind === 'page' ? 'book' : kind === 'question' ? 'check' : kind === 'web' ? 'search' : 'download'
    const content = <><Icon name={icon} size={14} /> <span className="source-text">{label}</span></>
    if (kind === 'web' && source.url) return <li key={source.id} className="source-web"><a href={source.url} target="_blank" rel="noopener noreferrer" title={label}>{content}</a></li>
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
          <p>{status.data ? t(`9–11 ශ්‍රේණි · පාඩම් ${status.data.chapters} · පෙළපොත් පිටු ${status.data.pages} · ප්‍රශ්න ${status.data.questions}`, `Grades 9–11 · ${status.data.chapters} lessons · ${status.data.pages} textbook pages · ${status.data.questions} checked questions`) : t('පෙළපොත් පූරණය වෙමින්…', 'Loading textbooks…')}</p></div>
        {status.data && <span className={`tutor-mode ${status.data.aiEnabled ? 'ai' : 'book'}`}>{status.data.aiEnabled ? t('කෘත්‍රිම බුද්ධි පැහැදිලි කිරීම්', 'AI explanations') + (locale === 'si' ? '' : status.data.provider === 'gemini' ? ' · Gemini' : status.data.provider === 'anthropic' ? ' · Claude' : '') : t('පෙළපොත් ප්‍රකාරය', 'Textbook mode')}</span>}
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
          {([['auto', t('ස්වයං', 'Auto')], ['si', t('සිංහල', 'Sinhala')], ['en', t('ඉංග්‍රීසි', 'English')], ['singlish', t('සිංග්ලිෂ්', 'Singlish')], ['both', t('දෙකම', 'Both')]] as [Reply, string][]).map(([key, label]) =>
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
            <span className="lesson-no">{item.chapter}</span><span><strong>{lessonTitle(item)}</strong></span></button></li>)}
        </ul>
      </div>}

      <div className="tutor-log" ref={log} role="log" aria-live="polite" aria-label={t('සංවාදය', 'Conversation')}>
        {!messages.length && !pending && <div className="tutor-welcome">
          <span className="tutor-avatar big" aria-hidden="true">∑</span>
          {lesson ? <>
            <h2>{t(`${activeGrade} ශ්‍රේණිය · පාඩම ${lesson.chapter}`, `Grade ${activeGrade} · Lesson ${lesson.chapter}`)}<br />{lessonTitle(lesson)}</h2>
            {objectives.length > 0 && <div className="lesson-card">
              <strong>{t('මෙම පාඩමෙන් ඉගෙන ගන්නේ', 'In this lesson you learn to')}</strong>
              <ul>{objectives.map(line => <li key={line}>{line}</li>)}</ul>
            </div>}
            <p>{t('මෙම පාඩමේ පෙළපොත, ප්‍රශ්න බැංකුව, ටියුට් සහ පැවරුම් ඇසුරින් පිළිතුරු දෙමි. ඕනෑම ප්‍රශ්නයක් අහන්න.', 'I’ll answer from this lesson’s textbook pages, question bank, tutes and assignments. Ask anything.')}</p>
          </> : <>
            <h2>{t('ආයුබෝවන්! මම ඔබේ ගණිත මිතුරා.', 'Hi! I’m your maths friend.')}</h2>
            <ol className="tutor-steps">
              <li><span>1</span>{t('ශ්‍රේණිය තෝරන්න', 'Choose your grade')}</li>
              <li><span>2</span>{t('පාඩම තෝරන්න', 'Choose the lesson')}</li>
              <li><span>3</span>{t('සිංහලෙන්, ඉංග්‍රීසියෙන් හෝ සිංග්ලිෂ් වලින් අහන්න', 'Ask in Sinhala, English or Singlish')}</li>
            </ol>
            <Button variant="outline" onClick={() => setPicking(true)}><Icon name="book" size={16} /> {t('පාඩමක් තෝරන්න', 'Choose a lesson')}</Button>
          </>}
          <div className="tutor-examples">{exampleSet.map(example => <button type="button" key={example} onClick={() => void ask(example)}>{example}</button>)}</div>
        </div>}
        {messages.map(message => message.role === 'user'
          ? <div key={message.id} className="tutor-bubble mine">{message.attachments?.length ? <AttachmentList files={message.attachments} /> : null}{message.content}</div>
          : (() => {
            const view = views[message.id]
            const shown = view ? message.translations?.[view] : undefined
            const content = shown?.answer ?? message.content
            const final = shown ? shown.finalAnswer : message.finalAnswer
            const followUps = shown?.followUps ?? message.followUps
            // Teacher-style steps (newer answers); older answers and old translations are plain text.
            const stepped = (shown ? shown.steps : message.steps) ?? []
            const intro = shown ? (shown.intro ?? shown.answer) : (message.intro ?? message.content)
            const check = shown ? shown.check : message.check
            const tryThis = shown ? shown.tryThis : message.tryThis
            const answerLanguage = view ?? message.language
            const targets = (['si', 'en'] as Target[]).filter(to => to !== message.language)
            return <article key={message.id} className="tutor-bubble theirs" lang={answerLanguage === 'si' ? 'si' : 'en'}>
              <span className="bubble-name"><span className="tutor-avatar small" aria-hidden="true">∑</span>{APP_NAME}
                <span className={`mode-tag ${message.mode}`}>{message.mode === 'ai' ? t('AI', 'AI') : t('පෙළපොත', 'Textbook')}</span>
                {view && <span className="mode-tag translated">{view === 'si' ? 'සිංහල පරිවර්තනය' : 'English translation'}</span>}</span>
              {stepped.length
                ? <>
                  {intro && <div className="bubble-text tutor-intro"><BothLanguages text={intro} /></div>}
                  <StepList steps={stepped} language={answerLanguage} />
                </>
                : <div className="bubble-text"><BothLanguages text={content} /></div>}
              {final && <div className="final-answer"><Icon name="check" size={16} />
                <span>{answerLanguage === 'singlish' ? 'Uththaraya' : answerLanguage === 'en' ? 'Answer' : 'පිළිතුර'}</span><strong>{final}</strong></div>}
              {stepped.length > 0 && check && <div className="tutor-check"><strong>{answerLanguage === 'en' ? 'Check' : answerLanguage === 'singlish' ? 'Check karamu' : 'පරීක්ෂා කිරීම'}</strong>
                <span><BothLanguages text={check} /></span></div>}
              {stepped.length > 0 && tryThis && <div className="tutor-try"><strong>{answerLanguage === 'en' ? 'Try this' : answerLanguage === 'singlish' ? 'Try karanna' : 'උත්සාහ කරන්න'}</strong>
                <span>{tryThis}</span></div>}
              {status.data?.aiEnabled && <div className="tutor-translate" role="group" aria-label={t('පරිවර්තනය', 'Translate')}>
                <Icon name="function" size={14} />
                {view && <button type="button" onClick={() => setViews(current => ({ ...current, [message.id]: undefined }))}>{t('මුල් පිළිතුර', 'Original')}</button>}
                {targets.filter(to => to !== view).map(to => {
                  const busyHere = translating?.id === message.id && translating.to === to
                  return <button key={to} type="button" disabled={Boolean(translating)} onClick={() => void translate(message, to)}>
                    {busyHere ? t('පරිවර්තනය කරමින්…', 'Translating…') : to === 'si' ? t('සිංහලට පරිවර්තනය', 'Translate to Sinhala') : t('ඉංග්‍රීසියට පරිවර්තනය', 'Translate to English')}</button>
                })}
              </div>}
              {message.sources.length > 0 && <ul className="tutor-sources" aria-label={t('මූලාශ්‍ර', 'Sources')}>{message.sources.map(sourceChip)}</ul>}
              {followUps.length > 0 && <div className="tutor-followups">{followUps.map(item =>
                <button type="button" key={item} disabled={busy} onClick={() => void ask(item)}>{item}</button>)}</div>}
            </article>
          })())}
        {pending && <><div className="tutor-bubble mine">{pendingFiles.length > 0 && <AttachmentList files={pendingFiles} />}{pending}</div>
          {draft || draftSteps.length
            ? <article className="tutor-bubble theirs streaming" aria-live="polite">
              {draft && <div className="bubble-text tutor-intro"><BothLanguages text={draft} /></div>}
              {draftSteps.length > 0 && <StepList steps={draftSteps} language={reply === 'auto' ? (locale === 'en' ? 'en' : 'si') : reply} />}
              <small className="meta">{t('ලියමින්…', 'Writing…')}</small></article>
            : <div className="tutor-bubble theirs typing" role="status"><span /><span /><span /> <small>{pendingFiles.length
              ? t('ඔබ එවූ ගොනුව කියවා, පෙළපොත් සහ ප්‍රශ්න බැංකුව පරීක්ෂා කරමින්…', 'Reading your file, then checking the textbooks and question bank…')
              : t('සිංහල සහ ඉංග්‍රීසි පෙළපොත්, පාඩම සහ ප්‍රශ්න බැංකුව පරීක්ෂා කරමින්…', 'Checking the Sinhala and English textbooks, the lesson and the question bank…')}</small></div>}</>}
      </div>

      <form className="tutor-input" onSubmit={submit} onDragOver={event => event.preventDefault()}
        onDrop={event => { if (event.dataTransfer.files.length) { event.preventDefault(); void attach(event.dataTransfer.files) } }}>
        {error && <Notice>{error}</Notice>}
        {files.length > 0 && <ul className="tutor-picked" aria-label={t('අමුණන ගොනු', 'Files to send')}>{files.map((file, index) => <li key={`${file.name}-${index}`}>
          <Icon name={file.type === 'application/pdf' ? 'file' : 'camera'} size={14} /><span>{file.name}</span>
          <button type="button" aria-label={t(`${file.name} ඉවත් කරන්න`, `Remove ${file.name}`)} onClick={() => setFiles(current => current.filter((_, i) => i !== index))}><Icon name="close" size={12} /></button>
        </li>)}</ul>}
        <div className="tutor-compose">
          <input ref={picker} type="file" className="tutor-file-input" hidden multiple accept="image/jpeg,image/png,image/webp,image/heic,application/pdf"
            onChange={event => { if (event.target.files) void attach(event.target.files); event.target.value = '' }} />
          <button type="button" className="tutor-attach" disabled={busy || files.length >= MAX_FILES} onClick={() => picker.current?.click()}
            title={t('ගැටලුවේ ඡායාරූපයක් හෝ පීඩීඑෆ් එකක් අමුණන්න (උපරිම 3)', 'Attach a photo or PDF of the problem (up to 3)')}
            aria-label={t('ඡායාරූපයක් හෝ ගොනුවක් අමුණන්න', 'Attach a photo or file')}><Icon name="camera" size={20} /></button>
          <textarea ref={input} rows={2} value={text} maxLength={1500} onChange={event => setText(event.target.value)} onKeyDown={keys} onPaste={paste}
            placeholder={files.length ? t('ගැටලුව ගැන කියන්න (විකල්ප)… උදා: "3 වන ප්‍රශ්නය"', 'Say what to do (optional)… e.g. "question 3"')
              : lesson ? t(`"${lessonTitle(lesson)}" ගැන ඔබේ ප්‍රශ්නය…`, `Your question about "${lesson.title}"… (Enter to send)`) : t('ඔබේ ගණිත ප්‍රශ්නය ලියන්න, හෝ ගැටලුවේ ඡායාරූපයක් අමුණන්න…', 'Type your maths question, or attach a photo of the problem…')} aria-label={t('ගණිත ප්‍රශ්නය', 'Maths question')} />
          <Button type="submit" disabled={busy || (!text.trim() && !files.length)} aria-label={t('යවන්න', 'Send')}><Icon name="right" size={20} /></Button>
        </div>
        <p className="meta tutor-note">{t('පිළිතුරු පෙළපොත් සහ ගුරුවරුන් පරීක්ෂා කළ ප්‍රශ්න ඇසුරින් සකසයි. සැකයක් ඇත්නම් ගුරුවරයාගෙන් අහන්න.', 'Answers use your textbooks and teacher-checked questions. If something seems wrong, check with your teacher.')}</p>
      </form>
    </section>
  </div>
}
