import { Link } from 'react-router-dom'
import type { SubscriptionBrief } from './api'
import { useLanguage } from './language'
import { Icon, dateLabel } from './ui'
import './subscription.css'

/**
 * The lock screen an expired student sees instead of lessons, practice, tutes, the tutor and Game Mode, and the
 * renewal banners shown before expiry (students) or when a child's subscription needs attention (parents).
 * The API enforces the same lock (EnsureActiveSubscription); this keeps the app friendly about it.
 */
export function SubscriptionLocked({ subscription }: { subscription: SubscriptionBrief }) {
  const { t, locale } = useLanguage()
  return <section className="panel sub-locked" aria-labelledby="locked-title">
    <span className="lock-badge" aria-hidden="true"><Icon name="lock" size={40} filled /></span>
    <h1 id="locked-title">{t('ඔබේ දායකත්වය කල් ඉකුත් වී ඇත', 'Your subscription has expired')}</h1>
    <p>{t(`${dateLabel(subscription.expiresAt, locale)} දින සිට පාඩම්, පුහුණුව, ටියුට්, ගණිත සහායක සහ ක්‍රීඩා ප්‍රකාරය අගුළු දමා ඇත. ඔබේ ප්‍රගතිය සුරැකිව ඇත — අලුත් කළ විගස සියල්ල නැවත විවෘත වේ.`,
      `Since ${dateLabel(subscription.expiresAt, locale)}, lessons, practice, tutes, the maths tutor and Game Mode are locked. Your progress is saved — everything opens again as soon as you renew.`)}</p>
    {subscription.pending
      ? <div className="sub-pending"><Icon name="clock" size={20} filled /><div><strong>{t('ඔබේ ගෙවීම අනුමැතිය බලාපොරොත්තුවෙන්', 'Your payment is waiting for approval')}</strong>
        <p>{t('ගුරුවරයා හෝ පරිපාලක අනුමත කළ විගස ප්‍රවේශය විවෘත වේ.', 'Access opens the moment the teacher or an administrator approves it.')}</p></div></div>
      : <div className="sub-actions">
        <Link className="button gold" to={`/checkout?student=${subscription.studentId}&billing=monthly`}><Icon name="rocket" size={18} />{t('දැන් අලුත් කරන්න', 'Renew now')}</Link>
        <Link className="button outline" to={`/checkout?student=${subscription.studentId}&billing=annual`}>{t('වාර්ෂිකව ගෙවන්න', 'Pay yearly and save')}</Link>
      </div>}
    <ul className="lock-open">
      <li><Icon name="profile" size={16} /><Link to="/profile?tab=subscription">{t('දායකත්වය සහ ගෙවීම්', 'Subscription and payments')}</Link></li>
      <li><Icon name="messages" size={16} /><Link to="/messages">{t('ගුරුවරයාට පණිවිඩ', 'Message the teacher')}</Link></li>
      <li><Icon name="help" size={16} /><Link to="/help">{t('උදව්', 'Help')}</Link></li>
    </ul>
  </section>
}

export function RenewalBanner({ items, self }: { items: SubscriptionBrief[]; self: boolean }) {
  const { t } = useLanguage()
  const due = items.filter(item => item.status === 'expiring' || item.status === 'expired')
  if (!due.length) return null
  return <div className="renewal-banner" role="status">
    <Icon name={due.some(item => item.locked) ? 'lock' : 'clock'} size={20} filled />
    <span>{due.map(item => {
      const who = self ? t('ඔබේ දායකත්වය', 'Your subscription') : t(`${item.name} ගේ දායකත්වය`, `${item.name}’s subscription`)
      if (item.pending) return t(`${who} — ගෙවීම අනුමැතිය බලාපොරොත්තුවෙන්.`, `${who}: payment waiting for approval.`)
      return item.locked
        ? t(`${who} කල් ඉකුත් වී ඇත; ඉගෙනීම අගුළු දමා ඇත.`, `${who} has expired, so learning is locked.`)
        : t(`${who} දින ${item.daysLeft}කින් අවසන් වේ.`, `${who} ends in ${item.daysLeft} ${item.daysLeft === 1 ? 'day' : 'days'}.`)
    }).join(' ')}</span>
    {due.some(item => !item.pending) && <Link className="button gold" to="/profile?tab=subscription">{t('අලුත් කරන්න', 'Renew')}</Link>}
  </div>
}
