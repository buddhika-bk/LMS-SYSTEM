import type { Locale } from './language'

const titles: [string, string][] = [
  ['අලුත් පුහුණු පත්‍රයක්', 'New practice paper'], ['ඔබේ පිළිතුර සමාලෝචනය කළා', 'Your answer was reviewed'], ['පිළිතුරක් සමාලෝචනයට', 'An answer to review'],
  ['නව පණිවිඩයක්', 'New message'], ['නව පැවරුමක්', 'New assignment'], ['පැවරුම සමාලෝචනය කළා', 'Assignment reviewed'], ['නව සිසුවෙක් ලියාපදිංචි විය', 'New student registered'],
  ['නව පාඩම් වීඩියෝවක්', 'New lesson video'], ['නව මාර්ගගත පන්තියක්', 'New online class'], ['පැවරුමක් ඉදිරිපත් කර නැත', 'Assignment not handed in'],
  ['අනුමත කිරීමට දායකත්ව ගෙවීමක්', 'Subscription payment to approve'], ['දායකත්ව ගෙවීම අනුමත කළා', 'Subscription payment approved'],
  ['දායකත්ව ගෙවීම අනුමත කළේ නැත', 'Subscription payment not approved'], ['සතිපතා ප්‍රගති සාරාංශය', 'Weekly progress summary'],
]
const months: Record<string, string> = {
  Jan: 'ජනවාරි', Feb: 'පෙබරවාරි', Mar: 'මාර්තු', Apr: 'අප්‍රේල්', May: 'මැයි', Jun: 'ජූනි', Jul: 'ජූලි', Aug: 'අගෝස්තු', Sep: 'සැප්තැම්බර්', Oct: 'ඔක්තෝබර්', Nov: 'නොවැම්බර්', Dec: 'දෙසැම්බර්',
}
const messages: [RegExp, (...parts: string[]) => string, Locale][] = [
  [/^You received a direct message\.$/, () => 'ඔබට පෞද්ගලික පණිවිඩයක් ලැබී ඇත.', 'si'],
  [/^Rs\. ([\d,]+) received for (.+)\. The subscription now runs until (\d+) (\w{3}) (\d{4})\.$/, (amount, name, day, month, year) => `${name} සඳහා රු. ${amount}ක් ලැබුණා. දායකත්වය ${year} ${months[month] ?? month} ${day} දක්වා වලංගුයි.`, 'si'],
  [/^The payment for (.+) could not be approved: (.+)$/s, (name, note) => `${name} සඳහා වූ ගෙවීම අනුමත කළ නොහැකි විය: ${note}`, 'si'],
  [/^ඔබට පෞද්ගලික පණිවිඩයක් ලැබී ඇත\.$/, () => 'You received a direct message.', 'en'],
  [/^ගුරුවරයාගේ ප්‍රතිචාරය ඔබේ පුහුණු පත්‍රයේ බලන්න\.$/, () => 'See your teacher’s feedback in your practice paper.', 'en'],
  [/^පිළිතුරු සමාලෝචන පෝලිම පරීක්ෂා කරන්න\.$/, () => 'Check the answer review queue.', 'en'],
  [/^පසුගිය දින හතේ නිම කළ වැඩ ගණන (\d+) යි.*$/s, count => `Work completed in the last seven days: ${count}. Open the progress page for details.`, 'en'],
]

/** Notifications are stored once, in the language of the event; the known ones are shown in the reader's language. */
export function notificationText(locale: Locale, item: { title: string; message: string }) {
  const known = titles.find(([si, en]) => item.title === si || item.title === en || item.title === `${si} · ${en}`)
  let message = item.message
  for (const [pattern, write, target] of messages) {
    const match = target === locale ? pattern.exec(item.message) : null
    if (match) { message = write(...match.slice(1)); break }
  }
  return { title: known ? known[locale === 'en' ? 1 : 0] : item.title, message }
}
