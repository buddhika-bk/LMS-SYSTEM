import { useEffect, useMemo, useState, type FormEvent } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { api } from '../api'
import { useLanguage, type Translate } from '../language'
import { Button, Field, Icon, Notice, PageTitle, Status } from '../ui'
import type { AvatarCatalogue, AvatarItem, Character, Equipped } from './api'
import { Avatar, type Base } from './Avatar'
import './game.css'

export function categoryLabel(t: Translate, category: string) {
  const labels: Record<string, [string, string]> = {
    hair: ['කොණ්ඩය', 'Hair'], face: ['මුහුණ', 'Face'], clothing: ['ඇඳුම්', 'Clothing'], outerwear: ['ජැකට්', 'Jackets'],
    shoes: ['සපත්තු', 'Shoes'], accessories: ['උපාංග', 'Accessories'], background: ['පසුබිම', 'Background'], base: ['මූලික චරිතය', 'Base character'],
  }
  return t(...(labels[category] ?? [category, category]))
}

function baseLabel(t: Translate, base: Base) {
  return base === 'female' ? t('ගැහැණු ළමයා', 'Girl') : t('පිරිමි ළමයා', 'Boy')
}

/** First entry to each grade world: base, name and starter outfit with a live preview. */
export function CharacterSetup() {
  const { t } = useLanguage()
  const navigate = useNavigate()
  const [character, setCharacter] = useState<Character>()
  const [catalogue, setCatalogue] = useState<AvatarCatalogue>()
  const [base, setBase] = useState<Base>('female')
  const [name, setName] = useState('')
  const [outfit, setOutfit] = useState<number>()
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)

  useEffect(() => {
    Promise.all([api<Character>('/game/character'), api<AvatarCatalogue>('/game/avatar-items')]).then(([current, items]) => {
      setCharacter(current)
      setCatalogue(items)
      if (current.basePresentation) setBase(current.basePresentation)
      setName(current.characterName ?? '')
    }).catch(reason => setError(reason.message))
  }, [])

  const starters = useMemo(() => catalogue?.items.filter(item => item.starter) ?? [], [catalogue])
  const outfits = starters.filter(item => item.category === 'clothing' && item.compatibleWith.includes(base))
  const pick = (category: string) => starters.find(item => item.category === category && item.compatibleWith.includes(base))
  const chosenOutfit = outfits.find(item => item.id === outfit) ?? outfits[0]
  const preview: Equipped = { hair: pick('hair'), face: pick('face'), shoes: pick('shoes'), clothing: chosenOutfit }

  async function submit(event: FormEvent) {
    event.preventDefault()
    setBusy(true)
    setError('')
    try {
      await api('/game/character', 'PUT', { basePresentation: base, characterName: name, outfitItemId: chosenOutfit?.id ?? null })
      navigate('/game/wardrobe')
    } catch (reason) { setError((reason as Error).message); setBusy(false) }
  }

  if (!character || !catalogue) return error ? <Notice>{error}</Notice> : <p role="status">{t('පූරණය වෙමින්…', 'Loading…')}</p>
  if (!character.needsSetup) return <><Notice tone="info">{t('ඔබේ චරිතය දැනටමත් සකසා ඇත.', 'Your character is already set up.')}</Notice>
    <Link className="button primary" to="/game/wardrobe">{t('ඇඳුම් කබඩය විවෘත කරන්න', 'Open wardrobe')}</Link></>

  return <div className={`game-page world-g${character.world.grade}`}>
    <Link className="text-link back-link" to="/game"><Icon name="back" size={18} />{t(' ක්‍රීඩා ප්‍රකාරය', ' Game Mode')}</Link>
    <PageTitle title={t('ඔබේ චරිතය සාදන්න', 'Create your character')} description={t(`${character.world.grade} ශ්‍රේණියේ ලෝකය සඳහා. ඔබට පසුව ඕනෑම දෙයක් වෙනස් කළ හැක.`, `For your Grade ${character.world.grade} world. You can change anything later.`)} />
    {error && <Notice>{error}</Notice>}
    <form className="character-layout" onSubmit={submit}>
      <div className="panel avatar-stage"><Avatar base={base} equipped={preview} size={190} label={t('චරිතයේ පෙරදසුන', 'Character preview')} />
        {name && <strong className="avatar-name">{name}</strong>}</div>
      <div className="panel form-stack">
        <fieldset className="choice-cards">
          <legend>{t('මූලික චරිතය', 'Base character')}</legend>
          {(['female', 'male'] as Base[]).map(option => <label key={option} className={`choice-card ${base === option ? 'selected' : ''}`}>
            <input type="radio" name="base" value={option} checked={base === option} onChange={() => { setBase(option); setOutfit(undefined) }} />
            <Avatar base={option} equipped={{ ...preview, clothing: starters.find(item => item.category === 'clothing' && item.compatibleWith.includes(option)) }} size={64} label="" />
            <span>{baseLabel(t, option)}</span>
          </label>)}
        </fieldset>
        <Field label={t('චරිතයේ නම', 'Character name')}>
          <input required minLength={2} maxLength={30} value={name} onChange={event => setName(event.target.value)} autoComplete="off" />
        </Field>
        <p className="meta">{t('ඔබේ සැබෑ සම්පූර්ණ නම හෝ ලිපිනය භාවිත නොකරන්න.', 'Don’t use your full real name or any contact details.')}</p>
        <fieldset className="choice-cards outfits">
          <legend>{t('ආරම්භක ඇඳුම', 'Starter outfit')}</legend>
          {outfits.map(item => <label key={item.id} className={`choice-card ${chosenOutfit?.id === item.id ? 'selected' : ''}`}>
            <input type="radio" name="outfit" value={item.id} checked={chosenOutfit?.id === item.id} onChange={() => setOutfit(item.id)} />
            <Avatar base={base} equipped={{ ...preview, clothing: item }} size={52} label="" />
            <span>{item.title}</span>
          </label>)}
        </fieldset>
        <div className="form-actions"><Button type="submit" disabled={busy}>{t('චරිතය සුරකින්න', 'Save character')}</Button>
          <Link className="button outline" to="/game">{t('අවලංගු කරන්න', 'Cancel')}</Link></div>
      </div>
    </form>
  </div>
}

/** Wardrobe with live preview, reset, save and cancel. Only owned, compatible items can be chosen. */
export function Wardrobe() {
  const { t } = useLanguage()
  const navigate = useNavigate()
  const [character, setCharacter] = useState<Character>()
  const [catalogue, setCatalogue] = useState<AvatarCatalogue>()
  const [tab, setTab] = useState('hair')
  const [draft, setDraft] = useState<Equipped>({})
  const [base, setBase] = useState<Base>('female')
  const [error, setError] = useState('')
  const [saved, setSaved] = useState('')
  const [busy, setBusy] = useState(false)
  const [confirming, setConfirming] = useState<number>()

  async function load() {
    const [current, items] = await Promise.all([api<Character>('/game/character'), api<AvatarCatalogue>('/game/avatar-items')])
    if (current.needsSetup) { navigate('/game/character', { replace: true }); return }
    setCharacter(current)
    setCatalogue(items)
    setDraft(current.equipped)
    setBase(current.basePresentation ?? 'female')
  }
  useEffect(() => { load().catch(reason => setError(reason.message)) }, []) // eslint-disable-line react-hooks/exhaustive-deps

  if (!character || !catalogue) return error ? <Notice>{error}</Notice> : <p role="status">{t('පූරණය වෙමින්…', 'Loading…')}</p>
  const fits = (item: AvatarItem) => item.compatibleWith.includes(base)
  const changed = base !== character.basePresentation || catalogue.categories.some(category => draft[category]?.id !== character.equipped[category]?.id)
  const items = catalogue.items.filter(item => item.category === tab)
  const optional = catalogue.optionalCategories.includes(tab)

  function chooseBase(next: Base) {
    setBase(next)
    // Preview the server rule: items that don't fit the new rig come off (owned items are kept), and
    // required categories fall back to the first owned item that fits.
    setDraft(current => {
      const kept: Equipped = Object.fromEntries(Object.entries(current).filter(([, item]) => {
        const full = catalogue!.items.find(entry => entry.id === item?.id)
        return !full || full.compatibleWith.includes(next)
      }))
      for (const category of catalogue!.categories) {
        if (!kept[category] && !catalogue!.optionalCategories.includes(category)) {
          kept[category] = catalogue!.items.find(item => item.category === category && item.owned && item.compatibleWith.includes(next))
        }
      }
      return kept
    })
  }

  /** Two-step buy: the first click asks for confirmation, the second spends the coins. */
  async function buy(item: AvatarItem) {
    if (confirming !== item.id) { setConfirming(item.id); return }
    setBusy(true)
    setError('')
    setSaved('')
    try {
      const next = await api<AvatarCatalogue>(`/game/avatar-items/${item.id}/purchase`, 'POST', {})
      setCatalogue(next)
      setConfirming(undefined)
      setSaved(t(`${item.title} ඔබේ ඇඳුම් කබඩයට එක් විය!`, `${item.title} is now in your wardrobe!`))
      if (fits(item)) setDraft(current => ({ ...current, [item.category]: next.items.find(entry => entry.id === item.id) }))
    } catch (reason) { setError((reason as Error).message) } finally { setBusy(false) }
  }

  async function save() {
    setBusy(true)
    setError('')
    setSaved('')
    try {
      let result = character!
      if (base !== character!.basePresentation) {
        result = await api<Character>('/game/character', 'PUT', { basePresentation: base, characterName: character!.characterName })
      }
      for (const category of catalogue!.categories) {
        if (draft[category]?.id !== result.equipped[category]?.id && (draft[category] || catalogue!.optionalCategories.includes(category))) {
          result = await api<Character>(`/game/avatar-equipment/${category}`, 'PUT', { itemId: draft[category]?.id ?? null })
        }
      }
      await load()
      setSaved(t('ඔබේ චරිතය සුරකින ලදී.', 'Your character was saved.'))
    } catch (reason) { setError((reason as Error).message) } finally { setBusy(false) }
  }

  return <div className={`game-page world-g${character.world.grade}`}>
    <Link className="text-link back-link" to="/game"><Icon name="back" size={18} />{t(' ක්‍රීඩා ප්‍රකාරය', ' Game Mode')}</Link>
    <PageTitle title={t('ඇඳුම් කබඩය', 'Wardrobe')} description={character.characterName ?? undefined}>
      <span className="grade-pill"><Icon name="coins" size={17} /> {catalogue.coins} {t('කාසි', 'coins')}</span>
    </PageTitle>
    {error && <Notice>{error}</Notice>}
    {saved && <Notice tone="success">{saved}</Notice>}
    <div className="character-layout">
      <div className="panel avatar-stage">
        <Avatar base={base} equipped={draft} size={200} label={t('චරිතයේ පෙරදසුන', 'Character preview')} />
        <fieldset className="segmented base-switch"><legend className="sr-only">{t('මූලික චරිතය', 'Base character')}</legend>
          {(['female', 'male'] as Base[]).map(option => <Button key={option} variant={base === option ? 'primary' : 'outline'} aria-pressed={base === option} onClick={() => chooseBase(option)}>{baseLabel(t, option)}</Button>)}
        </fieldset>
        <div className="form-actions">
          <Button disabled={!changed || busy} onClick={() => void save()}>{t('සුරකින්න', 'Save')}</Button>
          <Button variant="outline" disabled={!changed || busy} onClick={() => { setDraft(character.equipped); setBase(character.basePresentation ?? 'female') }}>{t('යළි සකසන්න', 'Reset')}</Button>
          <Link className="button text" to="/game">{t('අවලංගු කරන්න', 'Cancel')}</Link>
        </div>
      </div>
      <div className="panel wardrobe">
        <div className="wardrobe-tabs" role="tablist" aria-label={t('කාණ්ඩ', 'Categories')} onKeyDown={event => {
          // WAI-ARIA tabs pattern: arrow keys / Home / End move between categories.
          const keys: Record<string, number> = { ArrowRight: 1, ArrowLeft: -1 }
          const index = catalogue.categories.indexOf(tab)
          const next = event.key === 'Home' ? 0 : event.key === 'End' ? catalogue.categories.length - 1
            : keys[event.key] ? (index + keys[event.key] + catalogue.categories.length) % catalogue.categories.length : -1
          if (next < 0) return
          event.preventDefault()
          setTab(catalogue.categories[next])
          document.getElementById(`wardrobe-tab-${catalogue.categories[next]}`)?.focus()
        }}>
          {catalogue.categories.map(category => <button key={category} id={`wardrobe-tab-${category}`} type="button" role="tab" aria-selected={tab === category}
            aria-controls="wardrobe-panel" tabIndex={tab === category ? 0 : -1} className={tab === category ? 'active' : ''} onClick={() => setTab(category)}>{categoryLabel(t, category)}</button>)}
        </div>
        <div role="tabpanel" id="wardrobe-panel" aria-labelledby={`wardrobe-tab-${tab}`}>
          <ul className="item-grid">
            {optional && <li><button type="button" className={`item-card ${!draft[tab] ? 'selected' : ''}`} aria-pressed={!draft[tab]} onClick={() => setDraft({ ...draft, [tab]: undefined })}>
              <span className="item-none" aria-hidden="true"><Icon name="close" size={22} /></span><span>{t('කිසිවක් නැත', 'None')}</span></button></li>}
            {items.map(item => {
              const usable = item.owned && fits(item)
              const selected = draft[tab]?.id === item.id
              if (!item.owned) {
                const short = item.priceCoins - catalogue.coins
                return <li key={item.id}><div className="item-card shop">
                  <Avatar base={base} equipped={{ ...draft, [tab]: item }} size={64} label="" />
                  <span>{item.title}</span>
                  <small className="item-lock"><Icon name="coins" size={13} /> {item.priceCoins} {t('කාසි', 'coins')}</small>
                  {short > 0
                    ? <small className="item-lock">{t(`තව කාසි ${short}ක් අවශ්‍යයි`, `${short} more coins needed`)}</small>
                    : <Button variant={confirming === item.id ? 'gold' : 'outline'} disabled={busy} onClick={() => void buy(item)}>
                      {confirming === item.id ? t(`තහවුරු කරන්න · ${item.priceCoins}`, `Confirm · ${item.priceCoins}`) : t('මිලදී ගන්න', 'Buy')}</Button>}
                </div></li>
              }
              return <li key={item.id}><button type="button" className={`item-card ${selected ? 'selected' : ''} ${usable ? '' : 'unavailable'}`} aria-pressed={selected} disabled={!usable}
                onClick={() => setDraft({ ...draft, [tab]: item })}>
                <Avatar base={base} equipped={{ ...draft, [tab]: item }} size={64} label="" />
                <span>{item.title}</span>
                {!fits(item) ? <small className="item-lock">{t('මෙම චරිතයට නොගැලපේ', 'Doesn’t fit this base')}</small>
                  : selected ? <Status value="active" /> : null}
              </button></li>
            })}
          </ul>
          <p className="meta">{t('ප්‍රශ්නාවලි සමත් වීමෙන්, ප්‍රසාද ක්‍රීඩා සහ ජයග්‍රහණ වලින් කාසි උපයන්න. ඇඳුම් ඔබේ ලකුණුවලට බලපාන්නේ නැත.', 'Earn coins by passing quizzes, finishing bonus games and unlocking achievements. Outfits never affect your marks.')}</p>
        </div>
      </div>
    </div>
  </div>
}
