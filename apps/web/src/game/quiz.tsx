import { useCallback, useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { api } from '../api'
import { useLanguage } from '../language'
import { worldName } from './names'
import { Button, Icon, Notice, PageTitle, Progress } from '../ui'
import { idempotencyKey, type QuizAttempt, type QuizQuestion } from './api'
import { RewardSummary } from './rewards'
import { RichText, useQuestionText } from './richtext'
import './game.css'

/** Start (or resume) a level quiz and open the player. Shared by the briefing and the retry button. */
export function useStartQuiz() {
  const navigate = useNavigate()
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const start = useCallback(async (levelId: number) => {
    setBusy(true)
    setError('')
    try {
      const attempt = await api<QuizAttempt>(`/game/levels/${levelId}/quiz-attempts`, 'POST', {}, { 'Idempotency-Key': idempotencyKey() })
      navigate(`/game/quiz/${attempt.id}`)
    } catch (reason) { setError((reason as Error).message) } finally { setBusy(false) }
  }, [navigate])
  return { start, busy, error }
}

type SaveState = 'idle' | 'saving' | 'saved' | 'error'

/** Mandatory quiz player (report §10): progress, answers, save/resume, previous/next, submit. No skip control. */
export function QuizPlayer() {
  const { t, locale } = useLanguage()
  const text = useQuestionText()
  const { id } = useParams()
  const [attempt, setAttempt] = useState<QuizAttempt>()
  const [answers, setAnswers] = useState<Record<number, string>>({})
  const [index, setIndex] = useState(0)
  const [saveState, setSaveState] = useState<SaveState>('idle')
  const [error, setError] = useState('')
  const [submitting, setSubmitting] = useState(false)
  const dialog = useRef<HTMLDialogElement>(null)
  const pending = useRef(new Map<number, string>())
  const timer = useRef<number>(undefined)
  // Countdown: the deadline is measured on this page's monotonic clock from the server's secondsLeft,
  // so a wrong computer clock can't add time. The server refuses late answers either way.
  const deadline = useRef(0)
  const [remaining, setRemaining] = useState<number | null>(null)
  const [timeUp, setTimeUp] = useState(false)
  const autoSubmitted = useRef(false)

  useEffect(() => {
    api<QuizAttempt>(`/game/quiz-attempts/${Number(id)}`).then(result => {
      deadline.current = performance.now() + result.secondsLeft * 1000
      setRemaining(result.secondsLeft)
      setAttempt(result)
      setAnswers(Object.fromEntries(result.questions.filter(question => question.answer !== null).map(question => [question.id, question.answer!])))
      const firstOpen = result.questions.findIndex(question => !question.answer)
      setIndex(firstOpen === -1 ? 0 : firstOpen)
    }).catch(reason => setError(reason.message))
  }, [id])

  const flush = useCallback(async () => {
    window.clearTimeout(timer.current)
    const entries = [...pending.current.entries()]
    if (!entries.length) return true
    pending.current.clear()
    setSaveState('saving')
    try {
      for (const [questionId, value] of entries) {
        await api(`/game/quiz-attempts/${Number(id)}/answers/${questionId}`, 'PUT', { answer: value })
      }
      setSaveState('saved')
      return true
    } catch (reason) {
      const message = (reason as Error).message
      if (/time is up/i.test(message)) {
        // The server has submitted the quiz: show the result.
        setTimeUp(true)
        setAttempt(await api<QuizAttempt>(`/game/quiz-attempts/${Number(id)}`))
        return false
      }
      entries.forEach(([questionId, value]) => { if (!pending.current.has(questionId)) pending.current.set(questionId, value) })
      setSaveState('error')
      setError(message)
      return false
    }
  }, [id])

  const autoSubmit = useCallback(async () => {
    if (autoSubmitted.current) return
    autoSubmitted.current = true
    setTimeUp(true)
    dialog.current?.close()
    await flush()
    try {
      setAttempt(await api<QuizAttempt>(`/game/quiz-attempts/${Number(id)}/submit`, 'POST', {}))
    } catch {
      // Already submitted by the server, or offline: load whatever the server has.
      await api<QuizAttempt>(`/game/quiz-attempts/${Number(id)}`).then(setAttempt).catch(reason => setError((reason as Error).message))
    }
    window.scrollTo({ top: 0 })
  }, [flush, id])

  const running = attempt?.status === 'in_progress'
  useEffect(() => {
    if (!running) return
    const tick = () => {
      const left = Math.max(0, Math.ceil((deadline.current - performance.now()) / 1000))
      setRemaining(left)
      if (left === 0) void autoSubmit()
    }
    tick()
    const interval = window.setInterval(tick, 1000)
    return () => window.clearInterval(interval)
  }, [running, autoSubmit])

  useEffect(() => () => { void flush() }, [flush])

  function answer(question: QuizQuestion, value: string) {
    if (timeUp) return
    setAnswers(current => ({ ...current, [question.id]: value }))
    pending.current.set(question.id, value)
    setSaveState('saving')
    window.clearTimeout(timer.current)
    timer.current = window.setTimeout(() => { void flush() }, 700)
  }

  async function go(next: number) {
    await flush()
    setIndex(next)
  }

  async function submit() {
    setSubmitting(true)
    setError('')
    if (!(await flush())) { setSubmitting(false); return }
    try {
      setAttempt(await api<QuizAttempt>(`/game/quiz-attempts/${Number(id)}/submit`, 'POST', {}))
      dialog.current?.close()
      window.scrollTo({ top: 0 })
    } catch (reason) { setError((reason as Error).message) } finally { setSubmitting(false) }
  }

  if (!attempt) return error ? <Notice>{error}</Notice> : <p role="status">{t('පූරණය වෙමින්…', 'Loading…')}</p>
  if (attempt.status === 'submitted') return <QuizResult attempt={attempt} />
  const left = remaining ?? attempt.secondsLeft
  const clock = `${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`
  const urgency = left <= 60 ? 'danger' : left <= 120 ? 'warning' : ''

  const question = attempt.questions[index]
  const answered = attempt.questions.filter(item => (answers[item.id] ?? '').trim() !== '').length
  const unanswered = attempt.questionCount - answered
  const last = index === attempt.questions.length - 1

  return <div className={`game-page world-g${attempt.world.grade}`}>
    <Link className="text-link back-link" to={`/game/levels/${attempt.level.id}`} onClick={() => void flush()}><Icon name="back" size={18} />{t(' මට්ටමේ විස්තර', ' Level details')}</Link>
    <PageTitle title={`${t(`මට්ටම ${attempt.level.number}`, `Level ${attempt.level.number}`)} · ${t('ප්‍රශ්නාවලිය', 'Quiz')}`}
      description={t(`සමත් වීමට ${attempt.level.passPercentage}% අවශ්‍යයි. ඔබේ පිළිතුරු ස්වයංක්‍රීයව සුරැකේ.`, `You need ${attempt.level.passPercentage}% to pass. Your answers save automatically.`)}>
      <span className="save-state" role="status" aria-live="polite">
        {saveState === 'saving' ? t('සුරකිමින්…', 'Saving…') : saveState === 'saved' ? <><Icon name="check" size={15} /> {t('සුරැකිණි', 'Saved')}</> : saveState === 'error' ? t('සුරැකීම අසාර්ථකයි', 'Not saved') : ''}
      </span>
    </PageTitle>
    <div className={`quiz-timer ${urgency}`} role="timer" aria-label={t(`ඉතිරි කාලය ${clock}`, `Time left ${clock}`)}>
      <Icon name="clock" size={22} />
      <div><span className="timer-label">{t('ඉතිරි කාලය', 'Time left')}</span><strong className="timer-clock">{clock}</strong></div>
      <div className="timer-bar" aria-hidden="true"><span style={{ width: `${left / attempt.timeLimitSeconds * 100}%` }} /></div>
      <span className="timer-note">{timeUp
        ? t('කාලය අවසන්! ප්‍රශ්නාවලිය භාර දෙමින්…', 'Time is up! Submitting your quiz…')
        : t(`උපරිම මිනිත්තු ${attempt.timeLimitSeconds / 60}යි. කාලය අවසන් වූ විට ස්වයංක්‍රීයව භාර දෙනු ලැබේ.`, `${attempt.timeLimitSeconds / 60} minutes maximum. Your quiz is submitted automatically when time runs out.`)}</span>
    </div>
    {/* Spoken only at milestones, not every second. */}
    <p className="sr-only" aria-live="assertive">{[300, 60, 30].includes(left) ? t(`තව ${left >= 60 ? `මිනිත්තු ${left / 60}` : `තත්පර ${left}`}ක් ඉතිරියි`, `${left >= 60 ? `${left / 60} minute${left === 60 ? '' : 's'}` : `${left} seconds`} left`) : ''}</p>
    {error && <Notice>{error}</Notice>}
    <div className="quiz-layout">
      <section className="panel quiz-card" aria-labelledby="quiz-question">
        <div className="quiz-progress">
          <span>{t(`ප්‍රශ්නය ${index + 1} / ${attempt.questionCount}`, `Question ${index + 1} of ${attempt.questionCount}`)}</span>
          <span>{t(`ලකුණු ${question.marks}`, `${question.marks} mark${question.marks === 1 ? '' : 's'}`)}</span>
        </div>
        <Progress value={answered / attempt.questionCount * 100} label={t('පිළිතුරු දුන් ප්‍රශ්න', 'Questions answered')} />
        {question.topicTitle && <p className="meta">{locale === 'en' && question.topicTitleEn ? question.topicTitleEn : question.topicTitle}</p>}
        <RichText as="h2" id="quiz-question" className="quiz-prompt" text={text.prompt(question)} />
        {question.type === 'choice'
          ? <fieldset className="quiz-choices"><legend className="sr-only">{t('පිළිතුර තෝරන්න', 'Choose an answer')}</legend>
            {question.options.map((option, optionIndex) => <label key={option} className={`quiz-choice ${answers[question.id] === option ? 'selected' : ''}`}>
              <input type="radio" name={`q${question.id}`} value={option} checked={answers[question.id] === option} onChange={() => answer(question, option)} />
              <span className="choice-letter" aria-hidden="true">{question.format === 'true_false' ? '' : String.fromCharCode(65 + optionIndex)}</span><RichText text={text.option(question, optionIndex)} />
            </label>)}</fieldset>
          : <label className="field quiz-number"><span>{t('ඔබේ පිළිතුර', 'Your answer')}</span>
            <input key={question.id} type="text" inputMode="text" autoComplete="off" maxLength={200} value={answers[question.id] ?? ''}
              onChange={event => answer(question, event.target.value)} aria-describedby="number-hint" />
            <small id="number-hint" className="meta">{t('උදා: 25, 0.5 හෝ 3/4', 'For example 25, 0.5 or 3/4')}</small></label>}
        <div className="quiz-nav">
          <Button variant="outline" disabled={index === 0} onClick={() => void go(index - 1)}><Icon name="back" size={17} />{t(' පෙර', ' Previous')}</Button>
          {last
            ? <Button onClick={() => dialog.current?.showModal()}>{t('ප්‍රශ්නාවලිය භාර දෙන්න', 'Submit quiz')}</Button>
            : <Button onClick={() => void go(index + 1)}>{t('ඊළඟ ', 'Next ')}<Icon name="right" size={17} /></Button>}
        </div>
      </section>
      <aside className="panel quiz-palette" aria-label={t('ප්‍රශ්න ලැයිස්තුව', 'Question list')}>
        <h2>{t(`පිළිතුරු ${answered}/${attempt.questionCount}`, `${answered}/${attempt.questionCount} answered`)}</h2>
        <ol>{attempt.questions.map((item, itemIndex) => {
          const done = (answers[item.id] ?? '').trim() !== ''
          return <li key={item.id}><button type="button" className={`${done ? 'done' : ''} ${itemIndex === index ? 'current' : ''}`} aria-current={itemIndex === index ? 'step' : undefined}
            aria-label={t(`ප්‍රශ්නය ${itemIndex + 1}${done ? ', පිළිතුරු දී ඇත' : ''}`, `Question ${itemIndex + 1}${done ? ', answered' : ''}`)} onClick={() => void go(itemIndex)}>
            {itemIndex + 1}{done && <span className="palette-tick" aria-hidden="true">✓</span>}</button></li>
        })}</ol>
        <Button variant="outline" className="full" onClick={() => dialog.current?.showModal()}>{t('භාර දෙන්න', 'Submit')}</Button>
      </aside>
    </div>
    <dialog ref={dialog} className="quiz-dialog" aria-labelledby="submit-title">
      <h2 id="submit-title">{t('ප්‍රශ්නාවලිය භාර දෙන්නද?', 'Submit your quiz?')}</h2>
      <p>{unanswered > 0
        ? t(`ප්‍රශ්න ${unanswered}කට තවම පිළිතුරු නැත. පිළිතුරු නැති ප්‍රශ්නවලට ලකුණු නොලැබේ.`, `${unanswered} question${unanswered === 1 ? ' has' : 's have'} no answer yet. Unanswered questions score zero.`)
        : t('සියලු ප්‍රශ්නවලට පිළිතුරු දී ඇත. භාර දුන් පසු පිළිතුරු වෙනස් කළ නොහැක.', 'Every question has an answer. You can’t change answers after submitting.')}</p>
      <div className="form-actions">
        <Button disabled={submitting || timeUp} onClick={() => void submit()}>{submitting ? t('භාර දෙමින්…', 'Submitting…') : t('භාර දෙන්න', 'Submit')}</Button>
        <Button variant="outline" disabled={submitting} onClick={() => dialog.current?.close()}>{t('ආපසු යන්න', 'Keep working')}</Button>
      </div>
    </dialog>
  </div>
}

function QuizResult({ attempt }: { attempt: QuizAttempt }) {
  const { t, locale } = useLanguage()
  const text = useQuestionText()
  const { start, busy, error } = useStartQuiz()
  const navigate = useNavigate()
  const result = attempt.result!
  const mapPath = `/game/worlds/${attempt.world.id}`

  async function skipBonus() {
    // Record the skip; it never affects the unlocked next level, so navigate even if the call fails.
    await api(`/game/levels/${attempt.level.id}/mini-game-attempts`, 'POST', { skip: true }).catch(() => undefined)
    navigate(mapPath)
  }
  return <div className={`game-page world-g${attempt.world.grade}`}>
    <Link className="text-link back-link" to={mapPath}><Icon name="back" size={18} /> {worldName(locale, attempt.world.name)}</Link>
    <PageTitle title={`${t(`මට්ටම ${attempt.level.number}`, `Level ${attempt.level.number}`)} · ${t('ප්‍රතිඵලය', 'Result')}`} />
    {error && <Notice>{error}</Notice>}
    <div className="reading-layout">
      <section className={`panel result-hero ${result.passed ? 'passed' : 'failed'}`}>
        <span className={`state-chip ${result.passed ? 'completed' : 'locked'}`}><Icon name={result.passed ? 'check' : 'alert'} size={15} /> {result.passed ? t('සමත්', 'Passed') : t('තවම සමත් නැත', 'Not passed yet')}</span>
        <RewardSummary rewards={result.rewards} achievements={attempt.newAchievements} />
        {result.timedOut && <Notice tone="info">{t('කාලය අවසන් වූ නිසා ඔබ දුන් පිළිතුරු සමඟ ප්‍රශ්නාවලිය ස්වයංක්‍රීයව භාර දෙන ලදී.', 'Time ran out, so your quiz was submitted automatically with the answers you gave.')}</Notice>}
        <p className="result-score"><strong>{Math.round(result.percentage)}%</strong><span>{t(`ලකුණු ${result.score} / ${attempt.totalMarks}`, `${result.score} of ${attempt.totalMarks} marks`)}</span></p>
        <p>{result.passed
          ? (result.nextLevel ? t(`මට්ටම ${result.nextLevel.number} දැන් විවෘතයි!`, `Level ${result.nextLevel.number} is now unlocked!`) : t('ඔබ මෙම ලෝකයේ අවසාන මට්ටම සමත් වුණා!', 'You passed the final level of this world!'))
          : t(`සමත් වීමට ${attempt.level.passPercentage}% අවශ්‍යයි. පහත මාතෘකා පුනරීක්ෂණය කර නැවත උත්සාහ කරන්න.`, `You need ${attempt.level.passPercentage}% to pass. Revise the topics below and try again.`)}</p>
        <div className="form-actions">
          {result.passed && result.miniGameAvailable && <>
            <Link className="button gold" to={`/game/levels/${attempt.level.id}/bonus`}>{t('ප්‍රසාද ක්‍රීඩාව', 'Play bonus game')}</Link>
            <Button variant="outline" onClick={() => void skipBonus()}>{t('දැනට මඟ හරින්න', 'Skip for now')}</Button>
          </>}
          {result.passed && !result.miniGameAvailable && <Link className="button primary" to={result.nextLevel && result.nextLevel.state !== 'locked' ? `/game/levels/${result.nextLevel.id}` : mapPath}>
            {t('දිගටම යන්න ', 'Continue ')}<Icon name="right" size={17} /></Link>}
          {!result.passed && result.canRetry && <Button disabled={busy} onClick={() => void start(attempt.level.id)}>{t('නැවත උත්සාහ කරන්න', 'Retry quiz')}</Button>}
          {!result.passed && !result.canRetry && <Notice tone="info">{t('ඔබ සියලු උත්සාහ භාවිත කර ඇත. ඔබේ ගුරුවරයාගෙන් විමසන්න.', 'You have used every attempt. Ask your teacher.')}</Notice>}
          {!result.passed && <Link className="button outline" to={mapPath}>{t('සිතියමට', 'Back to map')}</Link>}
        </div>
        {result.passed && result.miniGameAvailable && <p className="meta">{t('ප්‍රසාද ක්‍රීඩාව විකල්පයි. ඔබ මඟ හැරියත් ඊළඟ මට්ටම විවෘතව පවතී.', 'The bonus game is optional. The next level stays unlocked even if you skip it.')}</p>}
      </section>
      <aside className="panel">
        <h2 className="panel-heading">{t('මාතෘකා අනුව', 'By topic')}</h2>
        <ul className="topic-feedback">{result.topicFeedback.map(topic => <li key={topic.topicId}>
          <div><strong>{locale === 'en' && topic.titleEn ? topic.titleEn : topic.title}</strong><span>{topic.correct}/{topic.total}</span></div>
          <Progress value={topic.correct / Math.max(topic.total, 1) * 100} label={locale === 'en' && topic.titleEn ? topic.titleEn : topic.title} />
          {topic.correct < topic.total && topic.canRevise !== false && <Link className="text-link" to={`/topics/${topic.topicId}`}>{t('පාඩම පුනරීක්ෂණය කරන්න', 'Revise this lesson')}</Link>}
        </li>)}</ul>
      </aside>
    </div>
    <section className="panel quiz-review">
      <h2 className="panel-heading">{t('ඔබේ පිළිතුරු', 'Your answers')}</h2>
      <ol>{attempt.questions.map(question => <li key={question.id} className={question.isCorrect ? 'right' : 'wrong'}>
        <span className="review-mark" aria-hidden="true"><Icon name={question.isCorrect ? 'check' : 'close'} size={16} /></span>
        <div><RichText as="p" text={text.prompt(question)} />
          <small>{t('ඔබේ පිළිතුර', 'Your answer')}: {question.answer ? text.answerLabel(question, question.answer) : t('පිළිතුරක් නැත', 'No answer')} · {question.isCorrect ? t('නිවැරදියි', 'Correct') : t('වැරදියි', 'Incorrect')}</small></div>
      </li>)}</ol>
    </section>
  </div>
}
