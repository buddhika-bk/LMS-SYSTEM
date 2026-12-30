import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { api } from '../api'
import { useLanguage, type Translate } from '../language'
import { worldName } from './names'
import { dateLabel, Icon, Notice, PageTitle } from '../ui'
import type { AchievementsPage, EarnedAchievement, Rewards } from './api'
import './game.css'

const achievementText: Record<string, [string, string, string, string]> = {
  first_level: ['පළමු පියවර', 'First steps', 'පළමු මට්ටම සම්පූර්ණ කරන්න.', 'Complete your first level.'],
  five_levels: ['ගවේෂකයා', 'Explorer', 'මට්ටම් 5ක් සම්පූර්ණ කරන්න.', 'Complete 5 levels.'],
  ten_levels: ['මාර්ගෝපදේශකයා', 'Pathfinder', 'මට්ටම් 10ක් සම්පූර්ණ කරන්න.', 'Complete 10 levels.'],
  perfect_quiz: ['පූර්ණ ලකුණු', 'Perfect score', 'ප්‍රශ්නාවලියකින් 100% ලබා ගන්න.', 'Score 100% on a quiz.'],
  bonus_trio: ['ප්‍රසාද ශූරයා', 'Bonus champion', 'වෙනස් මට්ටම් තුනක ප්‍රසාද ක්‍රීඩා සම්පූර්ණ කරන්න.', 'Finish bonus games on 3 different levels.'],
  world_complete: ['ලෝක ශූරයා', 'World master', 'මෙම ලෝකයේ සියලු මට්ටම් සම්පූර්ණ කරන්න.', 'Complete every level in this world.'],
}

export function achievementName(t: Translate, code: string, fallback: string) {
  const text = achievementText[code]
  return text ? t(text[0], text[1]) : fallback
}

const transactionText: Record<string, [string, string]> = {
  level_pass: ['මට්ටම සමත් විය', 'Level passed'], mini_game_bonus: ['ප්‍රසාද ක්‍රීඩාව', 'Bonus game'],
  achievement: ['ජයග්‍රහණය', 'Achievement'], purchase: ['මිලදී ගැනීම', 'Purchase'],
}

/** "You earned …" line shared by the quiz result and the bonus game finish screens. */
export function RewardSummary({ rewards, achievements = [] }: { rewards: Rewards; achievements?: EarnedAchievement[] }) {
  const { t } = useLanguage()
  if (!rewards.xp && !rewards.coins && !achievements.length) return null
  return <div className="reward-summary" role="status">
    {(rewards.xp > 0 || rewards.coins > 0) && <p><Icon name="star" size={17} /> <strong>{t(`ඔබ උපයා ගත්තේ: අත්දැකීම් ලකුණු ${rewards.xp} · කාසි ${rewards.coins}`, `You earned ${rewards.xp} XP and ${rewards.coins} coins`)}</strong></p>}
    {achievements.map(item => <p key={item.code} className="badge-earned"><Icon name="award" size={17} /> {t('නව ජයග්‍රහණය', 'New achievement')}: <strong>{achievementName(t, item.code, item.title)}</strong> (+{item.xp} XP, +{item.coins} {t('කාසි', 'coins')})</p>)}
  </div>
}

export function Achievements() {
  const { t, locale } = useLanguage()
  const [data, setData] = useState<AchievementsPage>()
  const [error, setError] = useState('')
  useEffect(() => { api<AchievementsPage>('/game/achievements').then(setData).catch(reason => setError(reason.message)) }, [])
  if (error) return <Notice>{error}</Notice>
  if (!data) return <p role="status">{t('පූරණය වෙමින්…', 'Loading…')}</p>
  const earned = data.achievements.filter(item => item.earned).length
  return <div className={`game-page world-g${data.world.grade}`}>
    <Link className="text-link back-link" to="/game"><Icon name="back" size={18} />{t(' ක්‍රීඩා ප්‍රකාරය', ' Game Mode')}</Link>
    <PageTitle title={t('ජයග්‍රහණ', 'Achievements')} description={t(`${data.world.grade} ශ්‍රේණිය · ${worldName('si', data.world.name)}`, `Grade ${data.world.grade} · ${data.world.name}`)} />
    <div className="metric-grid reward-metrics">
      <div className="panel metric"><span className="icon-tile small lilac"><Icon name="star" size={18} /></span><strong>{data.totalXp}</strong><p>{t('අත්දැකීම් ලකුණු', 'XP')}</p></div>
      <div className="panel metric"><span className="icon-tile small gold"><Icon name="coins" size={18} /></span><strong>{data.coins.balance}</strong>
        <p>{t(`කාසි · උපයා ගත් ${data.coins.earned} · වියදම් ${data.coins.spent}`, `Coins · earned ${data.coins.earned} · spent ${data.coins.spent}`)}</p></div>
      <div className="panel metric"><span className="icon-tile small mint"><Icon name="award" size={18} /></span><strong>{earned}/{data.achievements.length}</strong>
        <p>{t(`ජයග්‍රහණ · අයිතම ${data.items.owned} (මිලදී ගත් ${data.items.purchased})`, `Badges · ${data.items.owned} items (${data.items.purchased} bought)`)}</p></div>
    </div>
    <div className="reading-layout">
      <section className="panel">
        <h2 className="panel-heading">{t('පදක්කම්', 'Badges')}</h2>
        <ul className="badge-grid">{data.achievements.map(item => {
          const text = achievementText[item.code]
          return <li key={item.code} className={item.earned ? 'earned' : 'locked'}>
            <span className="badge-icon" aria-hidden="true"><Icon name={item.earned ? 'award' : 'lock'} size={24} /></span>
            <strong>{achievementName(t, item.code, item.title)}</strong>
            <span>{text ? t(text[2], text[3]) : ''}</span>
            <small>{item.earned ? t(`ලැබුණා ${dateLabel(item.achievedAt, locale)}`, `Earned ${dateLabel(item.achievedAt, locale)}`) : `+${item.xp} අත්දැකීම් ලකුණු · +${item.coins} ${t('කාසි', 'coins')}`}</small>
          </li>
        })}</ul>
      </section>
      <aside className="panel">
        <h2 className="panel-heading">{t('අත්දැකීම් ලකුණු ඉතිහාසය', 'XP history')}</h2>
        {data.xpHistory.length === 0 ? <p className="meta">{t('මට්ටමක් සමත් වී අත්දැකීම් ලකුණු උපයන්න.', 'Pass a level to earn XP.')}</p>
          : <ul className="xp-history">{data.xpHistory.map((row, index) => <li key={index}>
            <span>{t(...(transactionText[row.type] ?? [row.type, row.type]))}</span><strong>+{row.amount}</strong><small>{dateLabel(row.createdAt, locale)}</small>
          </li>)}</ul>}
      </aside>
    </div>
  </div>
}
