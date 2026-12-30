import { useCallback, useEffect, useState, type FormEvent } from 'react'
import { Link, useParams } from 'react-router-dom'
import { api, type Workspace } from '../api'
import { useLanguage } from '../language'
import { Button, Empty, Field, Icon, Notice, PageTitle, Status } from '../ui'
import { GRADES } from '../api'
import { type ManagedLevel, type ManagedWorld, type StaffWorld } from './api'
import { MappingChip } from './curriculum'
import './game.css'

export function GameManagement({ data }: { data: Workspace }) {
  const { t } = useLanguage()
  const admin = data.user.role === 'admin'
  const [worlds, setWorlds] = useState<StaffWorld[]>()
  const [error, setError] = useState('')
  const [grade, setGrade] = useState('')
  const [busy, setBusy] = useState(false)
  const load = useCallback(() => api<{ worlds: StaffWorld[] }>('/game/worlds').then(result => setWorlds(result.worlds)).catch(reason => setError(reason.message)), [])
  useEffect(() => { void load() }, [load])
  const missing = GRADES.filter(value => !worlds?.some(world => world.grade === value))

  async function create(event: FormEvent) {
    event.preventDefault()
    setBusy(true)
    setError('')
    try {
      await api('/admin/game/worlds', 'POST', { grade: Number(grade) })
      setGrade('')
      await load()
    } catch (reason) { setError((reason as Error).message) } finally { setBusy(false) }
  }

  return <>
    <PageTitle title={t('ක්‍රීඩා කළමනාකරණය', 'Game management')} description={t('ශ්‍රේණි ලෝක, මට්ටම් සහ ප්‍රශ්න සංචිත සකසන්න.', 'Configure grade worlds, levels and question pools.')}>
      {!admin && <Link className="button primary" to="/game/manage/questions"><Icon name="add" size={17} />{t(' ප්‍රශ්න ලියන්න', ' Write questions')}</Link>}
      {!admin && <Link className="button outline" to="/game/manage/import"><Icon name="file" size={17} />{t(' ප්‍රශ්න ආනයනය', ' Import questions')}</Link>}
      <Link className="button outline" to="/game/manage/reports"><Icon name="chart" size={17} />{t(' වාර්තා', ' Reports')}</Link>
    </PageTitle>
    {error && <Notice>{error}</Notice>}
    {admin && missing.length > 0 && <form className="panel game-create" onSubmit={create}>
      <Field label={t('නව ලෝකයක් සඳහා ශ්‍රේණිය', 'Grade for a new world')}>
        <select required value={grade} onChange={event => setGrade(event.target.value)}>
          <option value="">{t('ශ්‍රේණිය තෝරන්න', 'Choose a grade')}</option>
          {missing.map(value => <option key={value} value={value}>{t(`${value} ශ්‍රේණිය`, `Grade ${value}`)}</option>)}
        </select>
      </Field>
      <Button type="submit" disabled={busy || !grade}><Icon name="add" size={17} />{t(' ලෝකය සාදන්න', ' Create world')}</Button>
      <p className="meta">{t('ප්‍රශ්න 10 බැගින් මට්ටම් 100ක් කෙටුම්පත් ලෙස සාදනු ලැබේ.', 'Creates 100 draft levels of 10 questions each.')}</p>
    </form>}
    {!worlds ? <p role="status">{t('පූරණය වෙමින්…', 'Loading…')}</p> : worlds.length === 0
      ? <Empty icon="game" title={t('තවම ලෝක නැත', 'No worlds yet')}>{admin ? t('ඉහත ශ්‍රේණියක් තෝරා ලෝකයක් සාදන්න.', 'Choose a grade above to create one.') : t('පරිපාලකයා ලෝකයක් සෑදූ පසු මෙහි දිස් වේ.', 'Worlds appear here once an administrator creates them.')}</Empty>
      : <ul className="row-list">{worlds.map(world => <li key={world.id}><Link className="item-row" to={`/game/manage/${world.id}`}>
        <span className="icon-tile small blue"><Icon name="map" size={18} /></span>
        <div className="row-copy"><strong>{t(`${world.grade} ශ්‍රේණිය`, `Grade ${world.grade}`)} · {world.name}</strong>
          <p>{t(`පළ කළ මට්ටම් ${world.publishedLevelCount}/${world.levelCount}`, `${world.publishedLevelCount}/${world.levelCount} levels published`)}</p></div>
        <Status value={world.status} /><Icon name="right" size={18} />
      </Link></li>)}</ul>}
  </>
}

export function GameWorldManagement({ data }: { data: Workspace }) {
  const { t } = useLanguage()
  const { id } = useParams()
  const admin = data.user.role === 'admin'
  const [world, setWorld] = useState<ManagedWorld>()
  const [error, setError] = useState('')
  const [editing, setEditing] = useState<number>()
  const load = useCallback(() => api<ManagedWorld>(`/teacher/game/worlds/${Number(id)}`).then(setWorld).catch(reason => setError(reason.message)), [id])
  useEffect(() => { void load() }, [load])

  async function setWorldStatus(status: string) {
    setError('')
    try { setWorld(await api<ManagedWorld>(`/admin/game/worlds/${Number(id)}`, 'PATCH', { status })) }
    catch (reason) { setError((reason as Error).message) }
  }

  async function saveLevel(level: ManagedLevel, changes: Partial<ManagedLevel>) {
    setError('')
    try {
      const result = await api<{ level: ManagedLevel }>(`/teacher/game/levels/${level.id}`, 'PATCH', changes)
      setWorld(current => current && { ...current, levels: current.levels.map(item => item.id === level.id ? { ...item, ...result.level } : item) })
      setEditing(undefined)
      return true
    } catch (reason) { setError((reason as Error).message); return false }
  }

  async function setBonus(level: ManagedLevel, value: string) {
    setError('')
    try { setWorld(await api<ManagedWorld>(`/teacher/game/levels/${level.id}/mini-game`, 'PUT', { miniGameId: value ? Number(value) : null })) }
    catch (reason) { setError((reason as Error).message) }
  }

  if (!world) return error ? <Notice>{error}</Notice> : <p role="status">{t('පූරණය වෙමින්…', 'Loading…')}</p>
  const info = world.world
  return <>
    <Link className="text-link back-link" to="/game/manage"><Icon name="back" size={18} />{t(' ක්‍රීඩා කළමනාකරණය', ' Game management')}</Link>
    <PageTitle title={`${t(`${info.grade} ශ්‍රේණිය`, `Grade ${info.grade}`)} · ${info.name}`} description={info.curriculumVersion ? t(`විෂය නිර්දේශ අනුවාදය ${info.curriculumVersion}`, `Curriculum version ${info.curriculumVersion}`) : undefined}>
      <Status value={info.status} />
      {admin && info.status === 'draft' && <Button onClick={() => void setWorldStatus('published')}>{t('ලෝකය පළ කරන්න', 'Publish world')}</Button>}
      {admin && info.status === 'published' && <Button variant="outline" onClick={() => void setWorldStatus('archived')}>{t('සංරක්ෂණය කරන්න', 'Archive')}</Button>}
    </PageTitle>
    {error && <Notice>{error}</Notice>}
    <Notice tone="info">{t('මට්ටමක් පළ කිරීමට, අවශ්‍ය ප්‍රශ්න ගණනට වඩා අනුමත බහුවරණ හෝ සංඛ්‍යා ප්‍රශ්න සිතියම් කළ යුතුය. ඉලක්කය 2–3 ගුණයකි.', 'To publish a level, map at least as many approved choice or number questions as it asks. Aim for 2–3 times that number.')}</Notice>
    <div className="panel table-wrap">
      <table className="level-table">
        <thead><tr><th scope="col">#</th><th scope="col">{t('මාතෘකාව', 'Title')}</th><th scope="col">{t('ප්‍රශ්න', 'Questions')}</th>
          <th scope="col">{t('සමත්', 'Pass')}</th><th scope="col">{t('සංචිතය', 'Pool')}</th><th scope="col">{t('ප්‍රසාද ක්‍රීඩාව', 'Bonus game')}</th><th scope="col">{t('විෂය නිර්දේශය', 'Curriculum')}</th><th scope="col">{t('තත්ත්වය', 'Status')}</th><th scope="col"><span className="sr-only">{t('ක්‍රියා', 'Actions')}</span></th></tr></thead>
        <tbody>{world.levels.map(level => editing === level.id
          ? <tr key={level.id}><td colSpan={9}><LevelForm level={level} save={changes => saveLevel(level, changes)} cancel={() => setEditing(undefined)} /></td></tr>
          : <tr key={level.id}>
            <td>{level.number}</td><td>{level.title}</td><td>{level.questionCount}</td><td>{level.passPercentage}%</td>
            <td><span className={level.canPublish ? 'pool-ok' : 'pool-low'}>{level.poolSize}/{level.questionCount}</span><small className="pool-target">{t('ඉලක්කය', 'target')} {level.poolTarget}</small></td>
            <td><select className="bonus-select" aria-label={t(`මට්ටම ${level.number} ප්‍රසාද ක්‍රීඩාව`, `Level ${level.number} bonus game`)} value={level.miniGame?.id ?? ''} onChange={event => void setBonus(level, event.target.value)}>
              <option value="">{t('නැත', 'None')}</option>
              {world.miniGames?.map(item => <option key={item.id} value={item.id} disabled={!item.playable}>{item.title}{item.playable ? '' : t(' (ඉක්මනින්)', ' (coming soon)')}</option>)}
            </select></td>
            <td><MappingChip status={level.mappingStatus} /></td>
            <td><Status value={level.status} /></td>
            <td className="row-actions">
              <Link className="button text" to={`/game/manage/levels/${level.id}`}>{t('ප්‍රශ්න', 'Questions')}</Link>
              <Button variant="text" onClick={() => setEditing(level.id)}>{t('සංස්කරණය', 'Edit')}</Button>
              {level.status === 'draft' && <Button variant="outline" disabled={!level.canPublish} title={level.canPublish ? undefined : t('ප්‍රශ්න මදි', 'Not enough questions')} onClick={() => void saveLevel(level, { status: 'published' })}>{t('පළ කරන්න', 'Publish')}</Button>}
              {level.status === 'published' && <Button variant="text" onClick={() => void saveLevel(level, { status: 'archived' })}>{t('සංරක්ෂණය', 'Archive')}</Button>}
            </td>
          </tr>)}</tbody>
      </table>
    </div>
  </>
}

function LevelForm({ level, save, cancel }: { level: ManagedLevel; save: (changes: Partial<ManagedLevel>) => Promise<boolean>; cancel: () => void }) {
  const { t } = useLanguage()
  const [form, setForm] = useState({
    title: level.title, topicSummary: level.topicSummary ?? '', questionCount: String(level.questionCount),
    passPercentage: String(level.passPercentage), xpReward: String(level.xpReward), maxAttempts: level.maxAttempts ? String(level.maxAttempts) : '',
  })
  const [busy, setBusy] = useState(false)
  const set = (key: keyof typeof form) => (event: { target: { value: string } }) => setForm({ ...form, [key]: event.target.value })

  async function submit(event: FormEvent) {
    event.preventDefault()
    setBusy(true)
    await save({
      title: form.title, topicSummary: form.topicSummary || null, questionCount: Number(form.questionCount),
      passPercentage: Number(form.passPercentage), xpReward: Number(form.xpReward), maxAttempts: form.maxAttempts ? Number(form.maxAttempts) : null,
    })
    setBusy(false)
  }

  return <form className="level-form" onSubmit={submit} aria-label={t(`මට්ටම ${level.number} සංස්කරණය`, `Edit level ${level.number}`)}>
    <Field label={t('මාතෘකාව', 'Title')}><input required maxLength={160} value={form.title} onChange={set('title')} /></Field>
    <Field label={t('මාතෘකා සාරාංශය', 'Topic summary')}><input maxLength={1000} value={form.topicSummary} onChange={set('topicSummary')} /></Field>
    <Field label={t('ප්‍රශ්න ගණන', 'Question count')}><input required type="number" min={1} max={100} value={form.questionCount} onChange={set('questionCount')} /></Field>
    <Field label={t('සමත් ප්‍රතිශතය', 'Pass percentage')}><input required type="number" min={1} max={100} value={form.passPercentage} onChange={set('passPercentage')} /></Field>
    <Field label="XP"><input required type="number" min={0} max={1000} value={form.xpReward} onChange={set('xpReward')} /></Field>
    <Field label={t('උපරිම උත්සාහ (හිස් = අසීමිත)', 'Max attempts (blank = unlimited)')}><input type="number" min={1} max={50} value={form.maxAttempts} onChange={set('maxAttempts')} /></Field>
    <div className="form-actions"><Button type="submit" disabled={busy}>{t('සුරකින්න', 'Save')}</Button><Button variant="outline" onClick={cancel}>{t('අවලංගු කරන්න', 'Cancel')}</Button></div>
  </form>
}
