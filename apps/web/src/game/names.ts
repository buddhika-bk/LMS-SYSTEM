import type { Locale } from '../language'

/** World and wardrobe names are stored in English; these are their Sinhala names. */
const worlds: Record<string, string> = {
  'Wonderwood Discovery Island': 'විස්මිත වන දූපත', 'Creative Problem City': 'නිර්මාණශීලී ගැටලු නගරය', 'Mountain Expedition': 'කඳුකර ගවේෂණය', 'Ocean Research Archipelago': 'සාගර පර්යේෂණ දූපත් සමූහය',
  'Desert Research Route': 'කාන්තාර පර්යේෂණ මාවත', 'Modern Engineering City': 'නවීන ඉංජිනේරු නගරය', 'Advanced Science Region': 'උසස් විද්‍යා කලාපය',
}

const items: Record<string, string> = {
  'Base character (female)': 'මූලික චරිතය (ගැහැණු)', 'Base character (male)': 'මූලික චරිතය (පිරිමි)', 'Short hair': 'කෙටි කොණ්ඩය', 'Long hair': 'දිගු කොණ්ඩය',
  'Explorer outfit': 'ගවේෂක ඇඳුම', 'School uniform': 'පාසල් නිල ඇඳුම', 'Canvas shoes': 'කැන්වස් සපත්තු', 'Curly hair': 'බොකුටු කොණ්ඩය', Braids: 'ගෙතූ කොණ්ඩය',
  'Big smile': 'ලොකු සිනහව', Calm: 'සන්සුන්', Wink: 'ඇස් ඉඟිය', 'T-shirt': 'ටී ෂර්ට්', Dress: 'ගවුම', Kurta: 'කුර්තාව', 'Denim jacket': 'ඩෙනිම් ජැකට්',
  'Grey hoodie': 'අළු හුඩී', 'Lab coat': 'විද්‍යාගාර කබාය', Sandals: 'සෙරෙප්පු', 'Explorer boots': 'ගවේෂක බූට්ස්', 'Round glasses': 'රවුම් කණ්ණාඩි', Sunglasses: 'අව් කණ්ණාඩි',
  'Explorer hat': 'ගවේෂක තොප්පිය', 'Star badge': 'තරු ලාංඡනය', Forest: 'වනාන්තරය', Ocean: 'සාගරය', City: 'නගරය', 'Skin tone': 'සමේ පැහැය',
  'Wavy hair': 'රැලි කොණ්ඩය', Ponytail: 'පෝනිටේල්', Bob: 'බොබ් කොණ්ඩය', Cheerful: 'ප්‍රීතිමත්', 'Big grin': 'මහ සිනහව', 'Starry eyes': 'තරු ඇස්',
  Cap: 'තොප්පිය', Beanie: 'උල් තොප්පිය', 'Bow headband': 'බෝ හිස් පටිය', 'Maths champion crown': 'ගණිත ශූර කිරුළ', 'School shirt and tie': 'පාසල් කමිසය සහ ටයි',
  'Striped T-shirt': 'ඉරි ටී ෂර්ට්', Sweater: 'ස්වීටරය', 'Polo shirt': 'පෝලෝ කමිසය', Frock: 'ගවුම', Jeans: 'ඩෙනිම් කලිසම', 'School trousers': 'පාසල් කලිසම',
  'Pleated skirt': 'රැලි සාය', Shorts: 'කොට කලිසම', 'Cargo trousers': 'කාගෝ කලිසම', 'Frill skirt': 'රැලි අග සාය', 'Bomber jacket': 'බෝම්බර් ජැකට්', Sneakers: 'ක්‍රීඩා සපත්තු',
  'School shoes': 'පාසල් සපත්තු', 'High-tops': 'උස් සපත්තු', 'Maths book': 'ගණිත පොත', Backpack: 'පිටේ බෑගය', Headphones: 'හෙඩ්ෆෝන්', 'School corridor': 'පාසල් කොරිඩෝව',
  'Maths classroom': 'ගණිත පන්ති කාමරය', Quiff: 'ඉස්සූ කොණ්ඩය', 'Fade cut': 'ෆේඩ් කොණ්ඩය', 'Long straight': 'දිගු සෘජු කොණ්ඩය', 'Space buns': 'කොණ්ඩ ගෙඩි දෙක',
  Spiky: 'උල් කොණ්ඩය', 'Afro puff': 'ඇෆ්‍රෝ කොණ්ඩය', 'Cool smile': 'සන්සුන් සිනහව', 'Heart eyes': 'හෘද ඇස්', Lipstick: 'ලිප්ස්ටික්', 'Lip gloss': 'ලිප් ග්ලොස්',
  'Glitter gloss': 'දිලිසෙන ග්ලොස්', 'Aviator sunglasses': 'ගුවන් නියමු අව් කණ්ණාඩි', 'Sport shades': 'ක්‍රීඩා අව් කණ්ණාඩි', 'Heart sunglasses': 'හෘද අව් කණ්ණාඩි', 'Star shades': 'තරු අව් කණ්ණාඩි',
  'Neon visor': 'නියොන් වයිසරය', Snapback: 'ස්නැප්බැක් තොප්පිය', 'Backwards cap': 'පසුපසට හැරවූ තොප්පිය', 'Bucket hat': 'බකට් තොප්පිය', 'Gold snapback': 'රන් ස්නැප්බැක් තොප්පිය',
  'Graphic T-shirt': 'රූප ටී ෂර්ට්', 'Check shirt': 'කොටු කමිසය', 'Denim shirt': 'ඩෙනිම් කමිසය', 'Tie-dye T-shirt': 'ටයි-ඩයි ටී ෂර්ට්', 'Party frock': 'සාද ගවුම',
  'Denim shorts': 'ඩෙනිම් කොට කලිසම', 'Denim skirt': 'ඩෙනිම් සාය', 'Ripped jeans': 'ඉරුණු ඩෙනිම් කලිසම', 'Wide-leg jeans': 'පළල් ඩෙනිම් කලිසම', 'Ballet flats': 'බැලේ සපත්තු',
  'Ankle boots': 'වළලුකර බූට්ස්', 'Neon sneakers': 'නියොන් ක්‍රීඩා සපත්තු', 'Heart necklace': 'හෘද මාලය', 'Silver chain': 'රිදී දම්වැල', 'Bow tie': 'බෝ ටයි', 'Pearl necklace': 'මුතු මාලය',
  'Diamond pendant': 'දියමන්ති පෙන්ඩනය', 'Sports watch': 'ක්‍රීඩා ඔරලෝසුව', 'Bead bracelet': 'පබළු වළල්ල', Smartwatch: 'ස්මාර්ට් ඔරලෝසුව', 'Gold watch': 'රන් ඔරලෝසුව', 'Gaming headset': 'ක්‍රීඩා හෙඩ්සෙට්',
  'Cat-ear headset': 'පූස් කන් හෙඩ්සෙට්', Puppy: 'බලු පැටියා', Kitten: 'පූස් පැටියා', 'Corgi with bandana': 'ලේන්සුව බැඳි කෝර්ගි බල්ලා', 'Fluffy white cat with bow': 'බෝ එකක් බැඳි සුදු පූසා',
  'Sunny park': 'හිරු එළිය වැටෙන උද්‍යානය', Beach: 'වෙරළ', 'My room': 'මගේ කාමරය', Stadium: 'ක්‍රීඩාංගණය', 'City at night': 'රාත්‍රී නගරය', 'Outer space': 'අභ්‍යවකාශය',
  black: 'කළු', brown: 'දුඹුරු', blue: 'නිල්', green: 'කොළ', yellow: 'කහ', maroon: 'මෙරූන්', red: 'රතු', pink: 'රෝස', orange: 'තැඹිලි', purple: 'දම්', navy: 'තද නිල්', white: 'සුදු', gold: 'රන්',
  blonde: 'රන්වන්', auburn: 'රතු දුඹුරු', light: 'ලා', medium: 'මධ්‍යම', 'warm brown': 'උණුසුම් දුඹුරු', 'deep brown': 'තද දුඹුරු', 'sky blue': 'අහස් නිල්', plaid: 'කොටු රටා', 'electric blue': 'දීප්ත නිල්',
  coral: 'කොරල්', berry: 'බෙරි', 'black star': 'කළු තරුව', 'pink flowers': 'රෝස මල්', 'red polka dots': 'රතු තිත්', sparkle: 'දිලිසෙන', ginger: 'රත් පැහැ', spotty: 'පුල්ලි',
}

export function worldName(locale: Locale, name: string) {
  return locale === 'si' ? worlds[name] ?? name : name
}

/** "Short hair · black" is a name and a colour; each part is translated. */
export function itemName(locale: Locale, title: string) {
  return locale === 'si' ? items[title] ?? title.split(' · ').map(part => items[part] ?? part).join(' · ') : title
}
