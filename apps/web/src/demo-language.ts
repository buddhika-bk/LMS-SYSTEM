import type { Workspace } from './api'
import { classLabel, type Locale } from './language'

// Translate only the original sample text. Teacher edits and uploaded documents keep their wording.
const sampleTranslations = new Map([
  ['9 ශ්‍රේණිය A', 'Grade 9 A'],
  ['MathPath ආදර්ශ පාඩම්', 'MathPath sample lessons'],
  ['පිළිතුරු සමාලෝචනය කර නැවත පුහුණු වන්න.', 'Review your answers and practice again.'],
  ['ඔබේ පිළිතුරු ගුරුවරයාගේ පරීක්ෂාවට යවා ඇත.', 'Your teacher will review your answers.'],
  ['ගුරුවරයා ඔබේ පිළිතුර පරීක්ෂා කරයි.', 'Your teacher will review this answer.'],
  ['ස්වාභාවික සංඛ්‍යා', 'Whole numbers'],
  ['ස්වාභාවික සංඛ්‍යා · පුහුණුව', 'Whole numbers · Practice'],
  ['සංඛ්‍යා කියවීම, ලිවීම සහ ස්ථානීය අගය හඳුනා ගනිමු.', 'Read and write numbers and recognize place value.'],
  ['ස්වාභාවික සංඛ්‍යා ගණන් කිරීම සඳහා භාවිතා කරයි. 348 යන සංඛ්‍යාවේ 3 සියයේ ස්ථානයේ, 4 දහයේ ස්ථානයේ, 8 එකේ ස්ථානයේ ඇත. ඒ නිසා 348 = 300 + 40 + 8 වේ. එකතු කිරීමේදී එකම ස්ථානයේ ඉලක්කම් එකට ගණනය කරමු. උදාහරණයක් ලෙස 20 + 5 = 25 වේ.', 'We use whole numbers for counting. In 348, 3 is in the hundreds place, 4 is in the tens place, and 8 is in the ones place. So 348 = 300 + 40 + 8. When adding, combine digits with the same place value. For example, 20 + 5 = 25.'],
  ['25 + 14 හි අගය කීයද?', 'What is 25 + 14?'],
  ['එකේ ස්ථාන 5 + 4 = 9. දහයේ ස්ථාන 20 + 10 = 30. එකතුව 39.', 'Add the ones, 5 + 4 = 9, and the tens, 20 + 10 = 30. The sum is 39.'],
  ['භාග', 'Fractions'],
  ['භාග · පුහුණුව', 'Fractions · Practice'],
  ['සමාන කොටස් හඳුනාගෙන සරල භාග එකතු කරමු.', 'Recognize equal parts and add simple fractions.'],
  ['භාගයක් මඟින් සමස්තයක සමාන කොටස්වලින් කිහිපයක් පෙන්වයි. හරය සමාන කොටස් ගණනයි. ලවය තෝරාගත් කොටස් ගණනයි. හරය සමාන භාග එකතු කරන විට ලව එකතු කර හරය එලෙසම තබන්න. 1/4 + 2/4 = 3/4. හර වෙනස් නම් සමාන හරයක් සොයා ගන්න: 1/2 + 1/4 = 3/4.', 'A fraction shows some of the equal parts of a whole. The denominator tells you how many equal parts there are. The numerator tells you how many of those parts you have. To add fractions with the same denominator, add the numerators and keep the denominator. For example, 1/4 + 2/4 = 3/4. If the denominators differ, use a common denominator: 1/2 + 1/4 = 3/4.'],
  ['1/4 + 2/4 ගණනය කරන්න.', 'Calculate 1/4 + 2/4.'],
  ['හරය 4 ලෙස තබා ලව 1 + 2 = 3 එකතු කරන්න. පිළිතුර 3/4.', 'Keep the denominator at 4 and add the numerators: 1 + 2 = 3. The answer is 3/4.'],
  ['ජ්‍යාමිතිය', 'Geometry'],
  ['ජ්‍යාමිතිය · පුහුණුව', 'Geometry · Practice'],
  ['හැඩතල, රේඛා සහ කෝණ හඳුනා ගනිමු.', 'Recognize shapes, lines, and angles.'],
  ['සෘජු කෝණයක් අංශක 90 කි. වර්ගයක පැති හතරම එකම දිගකින් යුක්ත වන අතර සෘජු කෝණ හතරක් ඇත. ත්‍රිකෝණයක පැති තුනක් සහ ශීර්ෂ තුනක් ඇත. දිග සහ පළල වෙනස් වුවත් සෘජුකෝණාස්‍රයක සෑම කෝණයක්ම සෘජු කෝණයකි.', 'A right angle measures 90 degrees. A square has four equal sides and four right angles. A triangle has three sides and three vertices. A rectangle has four right angles even when its length and width are different.'],
  ['සෘජු කෝණය = 90°', 'Right angle = 90°'],
  ['සෘජු කෝණයක අංශක ගණන කීයද?', 'How many degrees are in a right angle?'],
  ['සෘජු කෝණයක ප්‍රමාණය අංශක 90 කි.', 'A right angle measures 90 degrees.'],
  ['මිනුම්', 'Measurement'],
  ['මිනුම් · පුහුණුව', 'Measurement · Practice'],
  ['දිග, ස්කන්ධය සහ ධාරිතාව මැනීමට ඒකක තෝරමු.', 'Choose units for length, mass, and capacity.'],
  ['දිග මැනීමට සෙන්ටිමීටර සහ මීටර භාවිතා කරමු. මීටරයක් සෙන්ටිමීටර 100 ට සමාන වේ. මීටර සෙන්ටිමීටරවලට පරිවර්තනය කිරීමට 100 න් ගුණ කරන්න. 2 × 100 = 200. එබැවින් 2 m = 200 cm වේ.', 'We measure length in centimetres and metres. One metre equals 100 centimetres. To convert metres to centimetres, multiply by 100. Since 2 × 100 = 200, 2 m = 200 cm.'],
  ['මීටර 3 ක් සෙන්ටිමීටර කීයක්ද?', 'How many centimetres are in 3 metres?'],
  ['මීටරයකට සෙන්ටිමීටර 100 යි. 3 × 100 = 300.', 'There are 100 centimetres in a metre. 3 × 100 = 300.'],
  ['දශම සංඛ්‍යා', 'Decimals'],
  ['දහයෙන් පංගු හා සියයෙන් පංගු දශම ලෙස ලියමු.', 'Write tenths and hundredths as decimals.'],
  ['දශම ලකුණට දකුණින් පළමු ස්ථානය දහයෙන් පංගුයි. දෙවන ස්ථානය සියයෙන් පංගුයි. 0.5 යනු දහයෙන් පංගු පහකි. 0.50 සහ 0.5 එකම අගය පෙන්වයි. 0.2 + 0.3 = 0.5 වේ.', 'The first place to the right of the decimal point is the tenths place. The second is the hundredths place. 0.5 means five tenths. 0.50 and 0.5 have the same value. Adding two tenths and three tenths gives 0.5.'],
  ['0.2 + 0.3 හි අගය කීයද?', 'What is 0.2 + 0.3?'],
  ['දහයෙන් පංගු දෙක සහ තුන එකතු කළ විට දහයෙන් පංගු පහකි.', 'Two tenths plus three tenths equals five tenths.'],
  ['දත්ත', 'Data'],
  ['වගු සහ ප්‍රස්තාර කියවා ප්‍රශ්නවලට පිළිතුරු දෙමු.', 'Read tables and charts to answer questions.'],
  ['දත්ත වගුවක් අගයන් පේළි සහ තීරුවලින් පිළිවෙළට පෙන්වයි. තීරු ප්‍රස්තාරයක තීරුවේ උස එම කාණ්ඩයේ අගය පෙන්වයි. කාණ්ඩ දෙකක් සසඳන විට පරිමාණය කියවා විශාල අගයෙන් කුඩා අගය අඩු කරන්න.', 'A data table arranges values in rows and columns. In a bar chart, the height of each bar shows the value for its category. To compare two categories, read the scale and subtract the smaller value from the larger one.'],
  ['අගයන් 8 සහ 3 අතර වෙනස කීයද?', 'What is the difference between 8 and 3?'],
  ['විශාල අගයෙන් කුඩා අගය අඩු කරන්න: 8 − 3 = 5.', 'Subtract the smaller value from the larger one: 8 − 3 = 5.'],
])

export function demoText(value: string, useEnglishDemo: boolean) {
  return useEnglishDemo ? sampleTranslations.get(value) ?? value : value
}

export function displayWorkspace(data: Workspace, locale: Locale): Workspace {
  if (locale !== 'en') {
    return { ...data, classes: data.classes.map(group => ({ ...group, name: classLabel(locale, group.name) })) }
  }
  const translate = (text: string) => classLabel(locale, demoText(text, Boolean(data.institution.demo)))

  return {
    ...data,
    topics: data.topics.map(topic => ({
      ...topic, title: topic.titleEn || translate(topic.title), description: translate(topic.description),
      chapter: topic.chapterNumber ? `Lesson ${topic.chapterNumber}` : translate(topic.chapter), reading: translate(topic.reading), example: translate(topic.example),
      sourceTitle: topic.sourceTitle ? translate(topic.sourceTitle) : topic.sourceTitle,
    })),
    assignments: data.assignments.map(assignment => ({
      ...assignment, title: translate(assignment.title), description: translate(assignment.description),
      className: translate(assignment.className),
    })),
    attempts: data.attempts.map(attempt => ({ ...attempt, title: translate(attempt.title) })),
    classes: data.classes.map(group => ({ ...group, name: translate(group.name) })),
    children: data.children.map(child => ({
      ...child, topics: child.topics.map(topic => ({ ...topic, title: translate(topic.title) })),
    })),
    questions: data.questions.map(question => ({ ...question, prompt: translate(question.prompt) })),
  }
}
