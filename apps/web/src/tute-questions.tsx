import { useState, type FormEvent } from 'react'
import { useLanguage, type Locale } from './language'
import { Button, Icon, Notice } from './ui'

export type TuteQuestion = {
  id: number; number: number; type: 'choice' | 'number' | 'text'
  prompt: string; promptEn: string; options: string[]; optionsEn: string[]; figure: string | null
  /** Present only after the exercise was sent. */
  result: { answer: string; correct: boolean; correctAnswer: string; explanation: string | null; explanationEn: string | null } | null
}
type Answers = Record<number, string>

function readDraft(key: string): Answers {
  try { return JSON.parse(sessionStorage.getItem(key) ?? '{}') as Answers } catch { return {} }
}

/** An option number becomes its text; −4 is shown with a real minus sign. */
function answerText(question: TuteQuestion, value: string, locale: Locale) {
  if (question.type === 'choice') return (locale === 'en' ? question.optionsEn : question.options)[Number(value)] ?? value
  return question.type === 'number' ? value.replace(/^-/, '−') : value
}

function QuestionBody({ question, locale }: { question: TuteQuestion; locale: Locale }) {
  const { t } = useLanguage()
  return <>
    <p className="tq-prompt">{locale === 'en' ? question.promptEn : question.prompt}</p>
    {question.figure && <img className="tq-figure" src={`data:image/svg+xml,${encodeURIComponent(question.figure)}`}
      alt={t(`ප්‍රශ්න ${question.number} සඳහා රූපය`, `Figure for question ${question.number}`)} />}
  </>
}

/** The marked questions of an exercise: the student's answer, the correct answer and why. */
export function TuteResults({ questions, score, total, name }: { questions: TuteQuestion[]; score: number | null; total: number | null; name?: string }) {
  const { t, locale } = useLanguage()
  const percent = total ? Math.round(100 * (score ?? 0) / total) : 0
  return <div className="tq-results">
    <div className="tq-score" role="status"><strong>{score ?? 0}/{total ?? questions.length}</strong>
      <span>{name ? t('ලබාගත් ලකුණු', 'Marks') : percent === 100 ? t('නියමයි! සියල්ල නිවැරදියි.', 'Excellent! All correct.')
        : percent >= 60 ? t('හොඳයි! වැරදුණු ප්‍රශ්න නැවත බලන්න.', 'Well done! Look again at the ones you missed.')
          : t('පාඩම නැවත කියවා වැරදුණු ප්‍රශ්න බලන්න.', 'Read the lesson again and look at the ones you missed.')}</span></div>
    <ol className="tq-list">{questions.map(question => {
      const result = question.result
      if (!result) return null
      const explanation = locale === 'en' ? result.explanationEn : result.explanation
      return <li key={question.id} className={`tq-card ${result.correct ? 'right' : 'wrong'}`}>
        <span className="tq-number" aria-hidden="true">{question.number}</span>
        <div className="tq-body">
          <QuestionBody question={question} locale={locale} />
          <p className={`tq-given ${result.correct ? 'right' : 'wrong'}`}><Icon name={result.correct ? 'check' : 'close'} size={16} />
            <span>{name ? t('සිසුවාගේ පිළිතුර', 'Student’s answer') : t('ඔබේ පිළිතුර', 'Your answer')}: <strong>{answerText(question, result.answer, locale)}</strong> · {result.correct ? t('නිවැරදියි', 'Correct') : t('වැරදියි', 'Not correct')}</span></p>
          {!result.correct && <p className="tq-answer">{t('නිවැරදි පිළිතුර', 'Correct answer')}: <strong>{answerText(question, result.correctAnswer, locale)}</strong></p>}
          {explanation && <p className="tq-why">{explanation}</p>}
        </div>
      </li>
    })}</ol>
  </div>
}

/** Choose or write an answer to every question, then send the exercise once. */
export function TuteAnswerForm({ questions, draftKey, saving, error, onSubmit }: {
  questions: TuteQuestion[]; draftKey: string; saving: boolean; error: string | null; onSubmit: (answers: Answers) => Promise<boolean>
}) {
  const { t, locale } = useLanguage()
  const [answers, setAnswers] = useState<Answers>(() => readDraft(draftKey))
  const [showMissing, setShowMissing] = useState(false)
  const missing = questions.filter(question => !answers[question.id]?.trim())

  function answer(id: number, value: string) {
    const next = { ...answers, [id]: value }
    setAnswers(next)
    try { sessionStorage.setItem(draftKey, JSON.stringify(next)) } catch { /* the draft stays on this page only */ }
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (saving) return
    if (missing.length) {
      setShowMissing(true)
      const target = document.getElementById(`tq-${missing[0].id}`)
      target?.scrollIntoView({ block: 'center' })
      target?.querySelector<HTMLInputElement>('input')?.focus({ preventScroll: true })
      return
    }
    if (await onSubmit(answers)) { try { sessionStorage.removeItem(draftKey) } catch { /* nothing to clear */ } }
  }

  return <form className="tq-form" onSubmit={submit} noValidate>
    <ol className="tq-list">{questions.map(question => {
      const empty = showMissing && !answers[question.id]?.trim()
      const label = t(`ප්‍රශ්න ${question.number} පිළිතුර`, `Answer to question ${question.number}`)
      return <li key={question.id} id={`tq-${question.id}`} className={`tq-card ${empty ? 'missing' : ''}`}>
        <span className="tq-number" aria-hidden="true">{question.number}</span>
        <div className="tq-body">
          <QuestionBody question={question} locale={locale} />
          {question.type === 'choice'
            ? <div className="tq-options" role="radiogroup" aria-label={label}>{(locale === 'en' ? question.optionsEn : question.options).map((option, index) =>
              <label key={index} className={answers[question.id] === String(index) ? 'selected' : ''}>
                <input type="radio" name={`q${question.id}`} value={index} checked={answers[question.id] === String(index)} disabled={saving}
                  onChange={() => answer(question.id, String(index))} /><span>{option}</span></label>)}</div>
            : <input className="tq-input" type="text" autoComplete="off" maxLength={60} aria-label={label} aria-invalid={empty || undefined}
              value={answers[question.id] ?? ''} disabled={saving} placeholder={t('පිළිතුර මෙහි ලියන්න', 'Write your answer here')}
              onChange={event => answer(question.id, event.target.value)} />}
          {empty && <p className="tq-missing">{t('මෙම ප්‍රශ්නයට පිළිතුරක් දෙන්න.', 'Answer this question.')}</p>}
        </div>
      </li>
    })}</ol>
    {error && <Notice>{error}</Notice>}
    <div className="tq-send">
      <p className="meta">{t(`පිළිතුරු දුන් ප්‍රශ්න ${questions.length - missing.length}/${questions.length}. යැවූ පසු පිළිතුරු වෙනස් කළ නොහැක.`,
        `${questions.length - missing.length} of ${questions.length} answered. You cannot change your answers after you send them.`)}</p>
      <Button type="submit" disabled={saving}>{saving ? t('යවමින්…', 'Sending…') : t('පිළිතුරු යවන්න', 'Send answers')} <Icon name="right" size={16} /></Button>
    </div>
  </form>
}
