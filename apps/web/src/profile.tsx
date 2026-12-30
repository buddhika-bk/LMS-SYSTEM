import { lazy, Suspense, useEffect, useState, type FormEvent, type ReactNode } from 'react'
import { useSearchParams } from 'react-router-dom'
import { api, type User, type Workspace } from './api'
import { useLanguage } from './language'
import { Button, Field, Icon, Notice, PageTitle, SectionTitle } from './ui'
import { Tabs } from './hub/common'
import './profile.css'

const SubscriptionTab = lazy(() => import('./subscription').then(module => ({ default: module.SubscriptionTab })))

export function ProfileAvatar({ user, large = false }: {
  user: Pick<User, 'name' | 'avatarUrl'>; large?: boolean
}) {
  const [image, setImage] = useState<{ url: string; status: 'loaded' | 'failed' }>()
  const url = user.avatarUrl
  const status = image?.url === url ? image.status : null
  const words = user.name.trim().split(/\s+/u)
  const initials = words.slice(0, 2).map(word => Array.from(word)[0] ?? '').join('').toLocaleUpperCase()
  return <span className={`avatar account-avatar${large ? ' large' : ''}`} aria-hidden="true">
    {status !== 'loaded' && (initials || '∑')}
    {url && status !== 'failed' && <img key={url} src={url} alt="" className={status === 'loaded' ? 'loaded' : undefined}
      onLoad={() => setImage({ url, status: 'loaded' })} onError={() => setImage({ url, status: 'failed' })} />}
  </span>
}

type Feedback = { title: string; tone: 'error' | 'success' }

export function Profile({ data, refresh, preferences }: {
  data: Workspace; refresh: () => Promise<void>; preferences?: ReactNode
}) {
  const { t } = useLanguage()
  const user = data.user
  const [name, setName] = useState(user.name)
  const [bio, setBio] = useState(user.bio ?? '')
  const [file, setFile] = useState<File | null>(null)
  const [preview, setPreview] = useState<string | null>(null)
  const [savingDetails, setSavingDetails] = useState(false)
  const [savingPhoto, setSavingPhoto] = useState(false)
  const [detailsFeedback, setDetailsFeedback] = useState<Feedback>()
  const [photoFeedback, setPhotoFeedback] = useState<Feedback>()

  useEffect(() => { setName(user.name); setBio(user.bio ?? '') }, [user.name, user.bio])
  useEffect(() => {
    if (!file) {
      setPreview(null)
      return
    }
    const url = URL.createObjectURL(file)
    setPreview(url)
    return () => URL.revokeObjectURL(url)
  }, [file])

  async function saveDetails(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!name.trim()) {
      setDetailsFeedback({ title: t('ඔබේ නම ඇතුළත් කරන්න.', 'Enter your display name.'), tone: 'error' })
      return
    }
    setSavingDetails(true)
    setDetailsFeedback(undefined)
    try {
      await api<User>('/me', 'PATCH', { name: name.trim(), bio: bio.trim() })
      await refresh()
      setDetailsFeedback({ title: t('ඔබේ විස්තර සුරැකුණා.', 'Your details were saved.'), tone: 'success' })
    } catch (error) {
      setDetailsFeedback({ title: (error as Error).message, tone: 'error' })
    } finally {
      setSavingDetails(false)
    }
  }

  async function updatePhoto(method: 'POST' | 'DELETE', form?: HTMLFormElement) {
    if (method === 'POST' && !file) return
    setSavingPhoto(true)
    setPhotoFeedback(undefined)
    try {
      const body = file && method === 'POST' ? new FormData() : undefined
      if (body && file) body.set('file', file)
      await api<User>('/me/photo', method, body)
      setFile(null)
      form?.reset()
      await refresh()
      const title = method === 'POST'
        ? t('පින්තූරය සුරැකුණා.', 'Your photo was saved.')
        : t('පින්තූරය ඉවත් කළා.', 'Your photo was removed.')
      setPhotoFeedback({ title, tone: 'success' })
    } catch (error) {
      setPhotoFeedback({ title: (error as Error).message, tone: 'error' })
    } finally {
      setSavingPhoto(false)
    }
  }

  function pickPhoto(input: HTMLInputElement) {
    const selected = input.files?.[0] ?? null
    setPhotoFeedback(undefined)
    if (selected && selected.size > 2 * 1024 * 1024) {
      input.value = ''
      setFile(null)
      setPhotoFeedback({ title: t('2 මෙගාබයිට් ට අඩු පින්තූරයක් තෝරන්න.', 'Choose an image no larger than 2 MB.'), tone: 'error' })
      return
    }
    setFile(selected)
  }

  // Students and parents also get a Subscription tab (/profile?tab=subscription).
  const [params, setParams] = useSearchParams()
  const hasSubscription = user.role === 'student' || user.role === 'parent'
  const tab = hasSubscription && params.get('tab') === 'subscription' ? 'subscription' : 'profile'

  return <>
    <PageTitle title={t('මගේ පැතිකඩ', 'My profile')} description={tab === 'subscription'
      ? t('ඔබේ දායක සැලසුම, කල් ඉකුත් දිනය සහ ගෙවීම්.', 'Your subscription plan, expiry date and payments.')
      : t('ඔබේ නම සහ පැතිකඩ පින්තූරය යාවත්කාලීන කරන්න.', 'Update your personal details and profile photo.')} />
    {hasSubscription && <div className="profile-tabs"><Tabs label={t('පැතිකඩ කොටස්', 'Profile sections')} value={tab}
      onChange={value => setParams(value === 'subscription' ? { tab: 'subscription' } : {}, { replace: true })}
      options={[['profile', t('පැතිකඩ', 'Profile')], ['subscription', t('දායකත්වය', 'Subscription')]]} /></div>}
    {tab === 'subscription' ? <Suspense fallback={<p role="status">{t('පූරණය වෙමින්…', 'Loading…')}</p>}><SubscriptionTab /></Suspense> :
    <div className="management-grid profile-grid">
      <section className="panel action-panel">
        <SectionTitle title={t('ගිණුමේ විස්තර', 'Account details')} />
        <form className="form-stack" onSubmit={saveDetails}>
          <Field label={t('පෙන්වන නම', 'Display name')}>
            <input value={name} onChange={event => setName(event.target.value)} maxLength={120} autoComplete="name" required />
          </Field>
          <Field label={t('පිවිසීමේ ඊමේල් ලිපිනය', 'Sign-in email')}>
            <input value={user.email} type="email" autoComplete="email" readOnly />
          </Field>
          <Field label={t('මා ගැන (අත්‍යවශ්‍ය නැහැ)', 'About me (optional)')}>
            <textarea value={bio} onChange={event => setBio(event.target.value)} maxLength={350} rows={4} />
          </Field>
          {detailsFeedback && <Notice tone={detailsFeedback.tone}>{detailsFeedback.title}</Notice>}
          <Button type="submit" disabled={savingDetails}>
            {savingDetails ? t('සුරකිමින්…', 'Saving…') : t('විස්තර සුරකින්න', 'Save details')}
          </Button>
        </form>
      </section>
      <div className="form-stack">
        <section className="panel action-panel">
          <SectionTitle title={t('පැතිකඩ පින්තූරය', 'Profile photo')} />
          <form className="form-stack" onSubmit={event => {
            event.preventDefault()
            void updatePhoto('POST', event.currentTarget)
          }}>
            <div className="profile-photo-header"><ProfileAvatar user={{ name: user.name, avatarUrl: preview ?? user.avatarUrl }} large />
              <span><strong>{user.name}</strong><small>{t('ඡායාරූප ගොනු · උපරිම 2 මෙගාබයිට්', 'JPEG or PNG · 2 MB maximum')}</small></span>
            </div>
            <Field label={t('පින්තූරයක් තෝරන්න', 'Choose a photo')}>
              <input type="file" accept="image/jpeg,image/png" onChange={event => pickPhoto(event.target)} disabled={savingPhoto} />
            </Field>
            {photoFeedback && <Notice tone={photoFeedback.tone}>{photoFeedback.title}</Notice>}
            <div className="form-actions">
              <Button type="submit" disabled={!file || savingPhoto}><Icon name="camera" size={17} />{t('පින්තූරය උඩුගත කරන්න', 'Upload photo')}</Button>
              {user.avatarUrl && <Button variant="outline" disabled={savingPhoto} onClick={event => void updatePhoto('DELETE', event.currentTarget.form ?? undefined)}>
                {t('පින්තූරය ඉවත් කරන්න', 'Remove photo')}
              </Button>}
            </div>
          </form>
        </section>
        {preferences && <section className="panel action-panel">
          <SectionTitle title={t('භාෂාව සහ පෙනුම', 'Language and appearance')} />{preferences}
        </section>}
      </div>
    </div>}
  </>
}
