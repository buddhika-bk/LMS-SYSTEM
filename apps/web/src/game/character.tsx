import { useEffect, useMemo, useState, type FormEvent } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { api } from '../api'
import { useLanguage, type Translate } from '../language'
import { itemName } from './names'
import { Button, Field, Icon, Notice, PageTitle } from '../ui'
import type { AvatarCatalogue, AvatarItem, Character, Equipped } from './api'
import { Avatar, type Base } from './Avatar'
import './game.css'

export function categoryLabel(t: Translate, category: string) {
  const labels: Record<string, [string, string]> = {
    skin: ['සමේ පැහැය', 'Skin tone'], hair: ['කොණ්ඩය', 'Hair'], face: ['මුහුණ', 'Face'], headwear: ['තොප්පි', 'Hats'],
    clothing: ['ඉහළ ඇඳුම්', 'Tops & dresses'], bottoms: ['කලිසම් හා සාය', 'Trousers & skirts'], outerwear: ['ජැකට්', 'Jackets'],
    shoes: ['සපත්තු', 'Shoes'], accessories: ['උපාංග', 'Extras'], background: ['පසුබිම', 'Background'], base: ['මූලික චරිතය', 'Base character'],
    makeup: ['තොල් ආලේපන', 'Lipstick'], eyewear: ['අව් කණ්ණාඩි', 'Sunglasses'], neckwear: ['මාල', 'Necklaces'], wrist: ['ඔරලෝසු', 'Watches'],
    pet: ['සුරතල් සතා', 'Pet'],
  }
  return t(...(labels[category] ?? [category, category]))
}

function baseLabel(t: Translate, base: Base) {
  return base === 'female' ? t('ගැහැණු ළමයා', 'Girl') : t('පිරිමි ළමයා', 'Boy')
}

/** Starting looks, so the girl and the boy feel like two different characters. Everything stays changeable. */
const SUGGESTED: Record<Base, Record<string, string>> = {
  female: { skin: 'skin_tan', hair: 'hair_straight_brown', clothing: 'frock_floral_pink', shoes: 'flats_pink', pet: 'pet_cat_ginger', background: 'bg_park' },
  male: { skin: 'skin_tan', hair: 'hair_quiff_brown', clothing: 'tee_graphic_white', shoes: 'sneakers_white', pet: 'pet_dog_brown', background: 'bg_park' },
}

function ProBadge() {
  const { t } = useLanguage()
  return <span className="pro-badge" aria-label={t('විශේෂ', 'Pro')}>{t('විශේෂ', 'PRO')}</span>
}

/** First entry to each grade world: base, skin tone, hair, name and starter outfit with a live preview. */
export function CharacterSetup() {
  const { t, locale } = useLanguage()
  const navigate = useNavigate()
  const [character, setCharacter] = useState<Character>()
  const [catalogue, setCatalogue] = useState<AvatarCatalogue>()
  const [base, setBase] = useState<Base>('female')
  const [name, setName] = useState('')
  const [picks, setPicks] = useState<Record<string, number>>({}) // keyed "base:category", so each character keeps its own picks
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
  const options = (category: string, forBase: Base = base) => {
    const fits = starters.filter(item => item.category === category && item.compatibleWith.includes(forBase))
    const suggested = fits.find(item => item.code === SUGGESTED[forBase][category])
    return suggested ? [suggested, ...fits.filter(item => item !== suggested)] : fits
  }
  const chosen = (category: string, forBase: Base = base) => options(category, forBase).find(item => item.id === picks[`${forBase}:${category}`]) ?? options(category, forBase)[0]
  const look = (forBase: Base): Equipped => Object.fromEntries(['skin', 'hair', 'face', 'clothing', 'shoes', 'pet', 'background'].map(category => [category, chosen(category, forBase)]))
  const preview = look(base)
  const pick = (category: string, id: number) => setPicks(current => ({ ...current, [`${base}:${category}`]: id }))

  async function submit(event: FormEvent) {
    event.preventDefault()
    setBusy(true)
    setError('')
    try {
      await api('/game/character', 'PUT', { basePresentation: base, characterName: name, outfitItemId: chosen('clothing')?.id ?? null })
      // The server equips default starters; then apply what the student picked (an incompatible pick already
      // fell back to the first option that fits, see chosen()).
      for (const category of ['skin', 'hair', 'shoes', 'pet', 'background'] as const) {
        const item = chosen(category)
        if (item) await api(`/game/avatar-equipment/${category}`, 'PUT', { itemId: item.id })
      }
      navigate('/game/wardrobe')
    } catch (reason) { setError((reason as Error).message); setBusy(false) }
  }

  if (!character || !catalogue) return error ? <Notice>{error}</Notice> : <p role="status">{t('පූරණය වෙමින්…', 'Loading…')}</p>
  if (!character.needsSetup) return <><Notice tone="info">{t('ඔබේ චරිතය දැනටමත් සකසා ඇත.', 'Your character is already set up.')}</Notice>
    <Link className="button primary" to="/game/wardrobe">{t('ඇඳුම් කබඩය විවෘත කරන්න', 'Open wardrobe')}</Link></>

  const choiceGroup = (category: string, legend: string, focus = category) => <fieldset className="choice-cards">
    <legend>{legend}</legend>
    {options(category).map(item => <label key={item.id} className={`choice-card ${chosen(category)?.id === item.id ? 'selected' : ''}`}>
      <input type="radio" name={category} value={item.id} checked={chosen(category)?.id === item.id} onChange={() => pick(category, item.id)} />
      <Avatar base={base} equipped={{ ...preview, [category]: item }} size={64} focus={focus} label="" />
      <span>{itemName(locale, item.title)}</span>
    </label>)}
  </fieldset>

  return <div className={`game-page world-g${character.world.grade}`}>
    <Link className="text-link back-link" to="/game"><Icon name="back" size={18} />{t(' ක්‍රීඩා ප්‍රකාරය', ' Game Mode')}</Link>
    <PageTitle title={t('ඔබේ චරිතය සාදන්න', 'Create your character')} description={t(`${character.world.grade} ශ්‍රේණියේ ලෝකය සඳහා. ඔබට පසුව ඕනෑම දෙයක් වෙනස් කළ හැක.`, `For your Grade ${character.world.grade} world. You can change anything later.`)} />
    {error && <Notice>{error}</Notice>}
    <form className="character-layout" onSubmit={submit}>
      <div className="panel avatar-stage dressup-preview"><Avatar base={base} equipped={preview} size={230} label={t('චරිතයේ පෙරදසුන', 'Character preview')} />
        {name && <strong className="avatar-name">{name}</strong>}</div>
      <div className="panel form-stack">
        <fieldset className="choice-cards">
          <legend>{t('මූලික චරිතය', 'Base character')}</legend>
          {(['female', 'male'] as Base[]).map(option => <label key={option} className={`choice-card ${base === option ? 'selected' : ''}`}>
            <input type="radio" name="base" value={option} checked={base === option} onChange={() => setBase(option)} />
            <Avatar base={option} equipped={look(option)} size={64} focus="face" label="" />
            <span>{baseLabel(t, option)}</span>
          </label>)}
        </fieldset>
        <Field label={t('චරිතයේ නම', 'Character name')}>
          <input required minLength={2} maxLength={30} value={name} onChange={event => setName(event.target.value)} autoComplete="off" />
        </Field>
        <p className="meta">{t('ඔබේ සැබෑ සම්පූර්ණ නම හෝ ලිපිනය භාවිත නොකරන්න.', 'Don’t use your full real name or any contact details.')}</p>
        {choiceGroup('skin', t('සමේ පැහැය', 'Skin tone'))}
        {choiceGroup('hair', t('කොණ්ඩය', 'Hair'))}
        {choiceGroup('clothing', t('ආරම්භක ඇඳුම', 'Starter outfit'))}
        {choiceGroup('pet', t('සුරතල් සතා', 'Pet friend'))}
        <div className="form-actions"><Button type="submit" disabled={busy}>{t('චරිතය සුරකින්න', 'Save character')}</Button>
          <Link className="button outline" to="/game">{t('අවලංගු කරන්න', 'Cancel')}</Link></div>
      </div>
    </form>
  </div>
}

/**
 * Dress-up wardrobe: the character stands on its scene in the middle and the current category's items sit in
 * tiles on both sides. Any item can be tried on; only owned, compatible items are saved. Unowned items show a
 * buy bar under the stage (two-step confirm).
 */
export function Wardrobe() {
  const { t, locale } = useLanguage()
  const navigate = useNavigate()
  const [character, setCharacter] = useState<Character>()
  const [catalogue, setCatalogue] = useState<AvatarCatalogue>()
  const [tab, setTab] = useState('clothing')
  const [draft, setDraft] = useState<Equipped>({})
  const [base, setBase] = useState<Base>('female')
  const [error, setError] = useState('')
  const [saved, setSaved] = useState('')
  const [busy, setBusy] = useState(false)
  const [confirming, setConfirming] = useState(false)
  const [filter, setFilter] = useState<'all' | 'pro'>('all')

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
  const full = (id?: number) => catalogue.items.find(item => item.id === id)
  const fits = (item: AvatarItem) => item.compatibleWith.includes(base)
  const owned = (id?: number) => id === undefined || full(id)?.owned === true
  const tryingOn = catalogue.categories.map(category => full(draft[category]?.id)).find(item => item && !item.owned)
  const savable = (category: string) => owned(draft[category]?.id) ? draft[category] : character.equipped[category]
  const changed = base !== character.basePresentation || catalogue.categories.some(category => savable(category)?.id !== character.equipped[category]?.id)
  const items = catalogue.items.filter(item => item.category === tab && fits(item) && (filter === 'all' || item.pro))
  const optional = catalogue.optionalCategories.includes(tab) && filter === 'all'
  const tiles: (AvatarItem | null)[] = [...(optional ? [null] : []), ...items]
  const half = Math.ceil(tiles.length / 2)

  function chooseBase(next: Base) {
    setBase(next)
    // Preview the server rule: items that don't fit the new rig come off (owned items are kept), and
    // required categories fall back to the first owned item that fits.
    setDraft(current => {
      const kept: Equipped = Object.fromEntries(Object.entries(current).filter(([, item]) => {
        const entry = catalogue!.items.find(candidate => candidate.id === item?.id)
        return !entry || entry.compatibleWith.includes(next)
      }))
      for (const category of catalogue!.categories) {
        if (!kept[category] && !catalogue!.optionalCategories.includes(category)) {
          kept[category] = catalogue!.items.find(item => item.category === category && item.owned && item.compatibleWith.includes(next))
        }
      }
      return kept
    })
  }

  function wear(item: AvatarItem | null) {
    setConfirming(false)
    setSaved('')
    setDraft(current => ({ ...current, [tab]: item ?? undefined }))
  }

  /** "Surprise me": a random owned, compatible look. Optional slots are sometimes left empty. */
  function surprise() {
    const next: Equipped = {}
    for (const category of catalogue!.categories) {
      const choices = catalogue!.items.filter(item => item.category === category && item.owned && fits(item))
      const skip = catalogue!.optionalCategories.includes(category) && category !== 'background' && Math.random() < 0.4
      next[category] = skip || !choices.length ? undefined : choices[Math.floor(Math.random() * choices.length)]
    }
    setDraft(next)
    setConfirming(false)
  }

  async function buy(item: AvatarItem) {
    if (!confirming) { setConfirming(true); return }
    setBusy(true)
    setError('')
    setSaved('')
    try {
      const next = await api<AvatarCatalogue>(`/game/avatar-items/${item.id}/purchase`, 'POST', {})
      setCatalogue(next)
      setConfirming(false)
      setSaved(t(`${itemName('si', item.title)} ඔබේ ඇඳුම් කබඩයට එක් විය! සුරකින්න ඔබන්න.`, `${item.title} is now in your wardrobe! Press Save to keep this look.`))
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
        const wanted = savable(category)
        if (wanted?.id !== result.equipped[category]?.id && (wanted || catalogue!.optionalCategories.includes(category))) {
          result = await api<Character>(`/game/avatar-equipment/${category}`, 'PUT', { itemId: wanted?.id ?? null })
        }
      }
      await load()
      setSaved(t('ඔබේ චරිතය සුරකින ලදී.', 'Your character was saved.'))
    } catch (reason) { setError((reason as Error).message) } finally { setBusy(false) }
  }

  const tile = (item: AvatarItem | null, side: 'left' | 'right') => {
    const selected = item ? draft[tab]?.id === item.id : !draft[tab]
    const label = item ? itemName(locale, item.title) : t('කිසිවක් නැත', 'None')
    return <li key={item?.id ?? 'none'}>
      <button type="button" className={`dress-tile ${side} ${selected ? 'selected' : ''} ${item && !item.owned ? 'locked' : ''} ${item?.pro ? 'pro' : ''}`} aria-pressed={selected}
        aria-label={`${item?.pro ? t('විශේෂ · ', 'Pro · ') : ''}${item && !item.owned ? t(`${label} · කාසි ${item.priceCoins} · අඳින්න බලන්න`, `${label} · ${item.priceCoins} coins · try on`) : label}`}
        onClick={() => wear(item)}>
        <span className="dress-tile-art">{item
          ? <Avatar base={base} equipped={{ ...draft, [tab]: item }} size={tab === 'shoes' ? 82 : 70} focus={tab} label="" />
          : <Icon name="close" size={26} />}</span>
        <span className="dress-tile-name">{label}</span>
        {item && !item.owned && <span className="dress-tile-price"><Icon name="coins" size={12} /> {item.priceCoins}</span>}
        {item?.pro && <ProBadge />}
        {selected && <span className="dress-tile-check" aria-hidden="true">✓</span>}
      </button>
    </li>
  }

  return <div className={`game-page world-g${character.world.grade}`}>
    <Link className="text-link back-link" to="/game"><Icon name="back" size={18} />{t(' ක්‍රීඩා ප්‍රකාරය', ' Game Mode')}</Link>
    <PageTitle title={t('ඇඳුම් කබඩය', 'Wardrobe')} description={character.characterName ?? undefined}>
      <span className="grade-pill"><Icon name="coins" size={17} /> {catalogue.coins} {t('කාසි', 'coins')}</span>
    </PageTitle>
    {error && <Notice>{error}</Notice>}
    {saved && <Notice tone="success">{saved}</Notice>}

    <div className="category-bar" role="tablist" aria-label={t('කාණ්ඩ', 'Categories')} onKeyDown={event => {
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
        aria-controls="wardrobe-panel" tabIndex={tab === category ? 0 : -1} className={tab === category ? 'active' : ''} onClick={() => { setTab(category); setConfirming(false) }}>
        <span className="category-art"><Avatar base={base} equipped={draft} size={category === 'shoes' ? 46 : 38} focus={category} label="" /></span>
        <span>{categoryLabel(t, category)}</span>
      </button>)}
    </div>

    <div className="wardrobe-filter" role="group" aria-label={t('පෙරහන', 'Filter')}>
      <Button variant={filter === 'all' ? 'primary' : 'outline'} aria-pressed={filter === 'all'} onClick={() => setFilter('all')}>{t('සියල්ල', 'All items')}</Button>
      <Button variant={filter === 'pro' ? 'gold' : 'outline'} aria-pressed={filter === 'pro'} onClick={() => setFilter('pro')}><ProBadge /> {t('විශේෂ එකතුව', 'Pro collection')}</Button>
      <span className="meta">{t(`විශේෂ අයිතම ${catalogue.items.filter(item => item.pro && fits(item)).length}ක් · කාසි වලින් මිලදී ගන්න`, `${catalogue.items.filter(item => item.pro && fits(item)).length} Pro items · buy them with coins`)}</span>
    </div>

    <div className="dressup" role="tabpanel" id="wardrobe-panel" aria-labelledby={`wardrobe-tab-${tab}`}>
      <ul className="dressup-column left">{tiles.slice(0, half).map(item => tile(item, 'left'))}
        {!tiles.length && <li className="meta">{t('මෙම කාණ්ඩයේ විශේෂ අයිතම නැත.', 'No Pro items in this category.')}</li>}</ul>
      <div className="dressup-stage">
        <div className="dressup-scene">
          <Avatar base={base} equipped={draft} size={300} label={t('චරිතයේ පෙරදසුන', 'Character preview')} />
          {character.characterName && <strong className="dressup-name">{character.characterName}</strong>}
        </div>
        {tryingOn && <div className="try-on-bar" role="status">
          <span>{tryingOn.pro && <ProBadge />} {t('අඳින්න බලමින්:', 'Trying on:')} <strong>{itemName(locale, tryingOn.title)}</strong> · <Icon name="coins" size={14} /> {tryingOn.priceCoins}</span>
          {tryingOn.priceCoins > catalogue.coins
            ? <small>{t(`තව කාසි ${tryingOn.priceCoins - catalogue.coins}ක් අවශ්‍යයි`, `${tryingOn.priceCoins - catalogue.coins} more coins needed`)}</small>
            : <Button variant={confirming ? 'gold' : 'primary'} disabled={busy} onClick={() => void buy(tryingOn)}>
              {confirming ? t(`තහවුරු කරන්න · ${tryingOn.priceCoins}`, `Confirm · ${tryingOn.priceCoins}`) : t('මිලදී ගන්න', 'Buy')}</Button>}
        </div>}
        <fieldset className="segmented base-switch"><legend className="sr-only">{t('මූලික චරිතය', 'Base character')}</legend>
          {(['female', 'male'] as Base[]).map(option => <Button key={option} variant={base === option ? 'primary' : 'outline'} aria-pressed={base === option} onClick={() => chooseBase(option)}>{baseLabel(t, option)}</Button>)}
        </fieldset>
        <div className="form-actions">
          <Button disabled={!changed || busy} onClick={() => void save()}>{t('සුරකින්න', 'Save')}</Button>
          <Button variant="outline" disabled={busy} onClick={surprise}><Icon name="spark" size={16} /> {t('අහඹු පෙනුමක්', 'Surprise me')}</Button>
          <Button variant="outline" disabled={busy} onClick={() => { setDraft(character.equipped); setBase(character.basePresentation ?? 'female'); setConfirming(false) }}>{t('යළි සකසන්න', 'Reset')}</Button>
          <Link className="button text" to="/game">{t('අවලංගු කරන්න', 'Cancel')}</Link>
        </div>
      </div>
      <ul className="dressup-column right">{tiles.slice(half).map(item => tile(item, 'right'))}</ul>
    </div>
    <p className="meta dressup-note">{t('ඕනෑම ඇඳුමක් අඳින්න බලන්න. ප්‍රශ්නාවලි සමත් වීමෙන්, ප්‍රසාද ක්‍රීඩා සහ ජයග්‍රහණ වලින් කාසි උපයන්න. ඇඳුම් ඔබේ ලකුණුවලට බලපාන්නේ නැත.', 'Try on anything. Earn coins by passing quizzes, finishing bonus games and unlocking achievements. Outfits never affect your marks.')}</p>
  </div>
}
