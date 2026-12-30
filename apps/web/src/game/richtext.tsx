import { Fragment, useId, useRef, type ReactNode } from 'react'
import { useLanguage } from '../language'

/**
 * Light question formatting shared by the teacher editor and the student quiz:
 * line breaks are kept and **text** is bold. Maths symbols are plain Unicode (× ÷ ² √ π …),
 * so nothing is ever rendered as HTML.
 */
export function RichText({ text, as: Tag = 'span', className, id }: { text: string; as?: 'span' | 'p' | 'h2' | 'strong'; className?: string; id?: string }) {
  const lines = text.split('\n')
  return <Tag className={className} id={id}>{lines.map((line, index) => <Fragment key={index}>
    {index > 0 && <br />}
    {line.split(/(\*\*[^*]+\*\*)/g).map((part, partIndex) => part.startsWith('**') && part.endsWith('**') && part.length > 4
      ? <strong key={partIndex}>{part.slice(2, -2)}</strong>
      : <Fragment key={partIndex}>{part}</Fragment>)}
  </Fragment>)}</Tag>
}

/** The question in the reader's language, falling back to Sinhala when no English version exists. */
export function useQuestionText() {
  const { locale } = useLanguage()
  return {
    prompt: (question: { prompt: string; promptEn?: string | null }) => locale === 'en' && question.promptEn ? question.promptEn : question.prompt,
    option: (question: { options: string[]; optionsEn?: string[] }, index: number) =>
      locale === 'en' && question.optionsEn?.length === question.options.length ? question.optionsEn[index] : question.options[index],
    /** Display label for a stored choice value (always the Sinhala option text). */
    answerLabel: (question: { options: string[]; optionsEn?: string[] }, value: string) => {
      const index = question.options.indexOf(value)
      return index >= 0 && locale === 'en' && question.optionsEn?.length === question.options.length ? question.optionsEn[index] : value
    },
  }
}

const SYMBOLS = ['×', '÷', '−', '=', '≠', '<', '>', '≤', '≥', '²', '³', '√', 'π', '°', '½', '¼', '¾', '⁄']

/** A textarea with a small toolbar: bold and common maths symbols, inserted at the cursor. */
export function FormattedInput({ label, value, onChange, lang, rows = 3, maxLength = 1800, required }: {
  label: string; value: string; onChange: (value: string) => void; lang: 'si' | 'en'; rows?: number; maxLength?: number; required?: boolean
}) {
  const { t } = useLanguage()
  const area = useRef<HTMLTextAreaElement>(null)
  const id = useId()
  function insert(before: string, after = '') {
    const element = area.current
    if (!element) return
    const { selectionStart: start, selectionEnd: end } = element
    const next = value.slice(0, start) + before + value.slice(start, end) + after + value.slice(end)
    if (next.length > maxLength) return
    onChange(next)
    requestAnimationFrame(() => {
      element.focus()
      const cursor = end + before.length + (start === end ? 0 : after.length)
      element.setSelectionRange(start === end ? start + before.length : cursor, start === end ? start + before.length : cursor)
    })
  }
  return <div className="field formatted-input">
    <label htmlFor={id}>{label}</label>
    <div className="format-toolbar" role="toolbar" aria-label={t('ආකෘතිකරණය', 'Formatting')}>
      <button type="button" onClick={() => insert('**', '**')} aria-label={t('තද අකුරු', 'Bold')}><strong>B</strong></button>
      {SYMBOLS.map(symbol => <button key={symbol} type="button" onClick={() => insert(symbol)} aria-label={t(`${symbol} ඇතුළු කරන්න`, `Insert ${symbol}`)}>{symbol}</button>)}
    </div>
    <textarea ref={area} id={id} lang={lang} rows={rows} maxLength={maxLength} required={required} value={value} onChange={event => onChange(event.target.value)} />
  </div>
}

export function Bilingual({ si, en }: { si: ReactNode; en: ReactNode }) {
  return <div className="bilingual-pair"><div lang="si">{si}</div><div lang="en">{en}</div></div>
}
