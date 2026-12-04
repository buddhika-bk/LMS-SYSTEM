<?php

namespace App\Domain\Tutor;

/**
 * Maths vocabulary in English (as used in the English-medium textbooks), Sinhala (Sinhala-medium textbooks)
 * and common Singlish spellings, so a question in any of the three finds the right textbook pages.
 * [english search terms, sinhala forms, singlish forms]
 */
final class MathGlossary
{
    public const TERMS = [
        [['fraction', 'fractions'], ['භාග', 'භාගය', 'භාගයක්'], ['bhaga', 'baga', 'bhagaya', 'bagaya']],
        [['numerator'], ['ලවය', 'ලව'], ['lawaya', 'lavaya']],
        [['denominator'], ['හරය', 'හර'], ['haraya']],
        [['decimal', 'decimals'], ['දශම'], ['dashama', 'dasama']],
        [['percentage', 'percent'], ['ප්‍රතිශත', 'ප්‍රතිශතය', 'ප්‍රතිශතයක්'], ['prathishatha', 'prathishathaya', 'pratishata', 'percentage eka']],
        [['ratio', 'ratios'], ['අනුපාත', 'අනුපාතය'], ['anupatha', 'anupathaya']],
        [['proportion', 'proportional'], ['සමානුපාත'], ['samanupatha']],
        [['angle', 'angles'], ['කෝණ', 'කෝණය', 'කෝණයක්'], ['kona', 'konaya', 'konaya kiyanne']],
        [['acute angle'], ['සුළු කෝණ'], ['sulu kona']],
        [['obtuse angle'], ['මහා කෝණ'], ['maha kona']],
        [['right angle'], ['සෘජු කෝණ'], ['ruju kona', 'riju kona']],
        [['reflex angle'], ['පරාවර්ත කෝණ'], ['parawartha kona']],
        [['triangle', 'triangles'], ['ත්‍රිකෝණ', 'ත්‍රිකෝණය'], ['thrikona', 'trikona', 'thrikonaya']],
        [['circle', 'circles'], ['වෘත්ත', 'වෘත්තය', 'රවුම'], ['wurththa', 'wruththaya', 'vruththa', 'wurtha', 'rawuma']],
        [['radius'], ['අරය'], ['araya']],
        [['diameter'], ['විෂ්කම්භය', 'විෂ්කම්භ'], ['vishkambaya', 'wishkambaya']],
        [['circumference'], ['පරිධිය', 'පරිධි'], ['paridhiya', 'paridiya']],
        [['chord'], ['ජ්‍යාය'], ['jyaya']],
        [['tangent', 'tangents'], ['ස්පර්ශක'], ['sparshaka']],
        [['area'], ['වර්ගඵලය', 'වර්ගඵල', 'ක්ෂේත්‍රඵලය'], ['wargapalaya', 'wargaphalaya', 'vargapalaya', 'area eka']],
        [['perimeter'], ['පරිමිතිය', 'පරිමිති'], ['parimithiya', 'parimitiya']],
        [['volume'], ['පරිමාව'], ['parimawa', 'parimava']],
        [['capacity', 'liquid'], ['ධාරිතාව', 'ද්‍රව මිනුම්'], ['dharithawa', 'drawa minum']],
        [['length'], ['දිග'], ['diga']],
        [['mass', 'weight'], ['ස්කන්ධය', 'ස්කන්ධ', 'බර'], ['skandaya', 'skandhaya', 'bara']],
        [['time', 'hours', 'minutes'], ['කාලය', 'පැය', 'මිනිත්තු'], ['kalaya', 'paya', 'minithu']],
        [['square', 'squares'], ['සමචතුරස්‍ර', 'සමචතුරශ්‍ර'], ['samachathurasra', 'samachathurashra']],
        [['rectangle'], ['සෘජුකෝණාස්‍ර', 'සෘජුකෝණාශ්‍ර'], ['rujukonasra', 'rijukonashra']],
        [['parallelogram'], ['සමාන්තරාස්‍ර'], ['samantharasra']],
        [['trapezium'], ['ත්‍රපීසියම'], ['thrapisiyama', 'trapezium eka']],
        [['polygon', 'polygons'], ['බහුඅස්‍ර'], ['bahuasra']],
        [['quadrilateral', 'quadrilaterals'], ['චතුරස්‍ර'], ['chathurasra']],
        [['cyclic quadrilateral'], ['වෘත්ත චතුරස්‍ර'], ['wurththa chathurasra']],
        [['parallel lines', 'parallel'], ['සමාන්තර රේඛා', 'සමාන්තර'], ['samanthara rekha', 'samanthara']],
        [['symmetry', 'symmetric'], ['සමමිතිය', 'සමමිති'], ['samamithiya', 'samamiti']],
        [['set', 'sets'], ['කුලක', 'කුලකය'], ['kulaka', 'kulakaya']],
        [['factor', 'factors'], ['සාධක'], ['sadhaka', 'sadaka']],
        [['multiple', 'multiples'], ['ගුණාකාර'], ['gunakara']],
        [['highest common factor', 'hcf'], ['මහා පොදු සාධකය', 'ම.පො.සා'], ['maha podu sadakaya']],
        [['least common multiple', 'lcm'], ['කුඩා පොදු ගුණාකාරය', 'කු.පො.ගු'], ['kuda podu gunakaraya']],
        [['prime number', 'prime'], ['ප්‍රථමක'], ['prathamaka']],
        [['index', 'indices', 'power'], ['දර්ශක', 'බලය'], ['darshaka', 'balaya']],
        [['square root'], ['වර්ගමූලය', 'වර්ගමූල'], ['wargamulaya', 'vargamulaya']],
        [['logarithm', 'logarithms'], ['ලඝුගණක'], ['laghuganaka', 'logarithm eka']],
        [['equation', 'equations'], ['සමීකරණ', 'සමීකරණය'], ['samikarana', 'samikaranaya']],
        [['simultaneous equations'], ['සමගාමී සමීකරණ'], ['samagami samikarana']],
        [['quadratic'], ['වර්ගජ'], ['wargaja']],
        [['formula', 'formulae'], ['සූත්‍ර', 'සූත්‍රය'], ['suthra', 'suthraya']],
        [['algebraic expression', 'algebraic', 'expression'], ['වීජීය ප්‍රකාශන', 'වීජීය'], ['vijiya', 'wijiya prakashana']],
        [['algebraic fractions'], ['වීජීය භාග'], ['vijiya bhaga']],
        [['binomial'], ['ද්විපද'], ['dwipada']],
        [['inequality', 'inequalities'], ['අසමානතා'], ['asamanatha']],
        [['directed numbers', 'integers', 'negative'], ['සදිශ සංඛ්‍යා', 'නිඛිල', 'ඍණ'], ['sadisha sankya', 'nikhila', 'runa']],
        [['number line'], ['සංඛ්‍යා රේඛාව'], ['sankya rekhawa']],
        [['place value'], ['ස්ථානීය අගය'], ['sthaniya agaya']],
        [['rounding', 'round off', 'estimation'], ['වටැයීම', 'නිමානය'], ['watayima', 'nimanaya']],
        [['number pattern', 'patterns', 'sequence'], ['සංඛ්‍යා රටා', 'රටා'], ['sankya rata', 'rata']],
        [['arithmetic progression'], ['සමාන්තර ශ්‍රේඪි'], ['samanthara shreddi', 'samanthara shredhi']],
        [['geometric progression'], ['ගුණෝත්තර ශ්‍රේඪි'], ['gunoththara shreddi']],
        [['binary'], ['ද්වීමය'], ['dwimaya']],
        [['probability', 'chance'], ['සම්භාවිතාව', 'සම්භාවිතා'], ['sambhawithawa', 'sambavithawa']],
        [['data', 'graph', 'chart'], ['දත්ත', 'ප්‍රස්තාර'], ['datha', 'prasthara']],
        [['mean', 'average'], ['මධ්‍යන්‍යය', 'මධ්‍යන්‍ය', 'සාමාන්‍යය'], ['madhyanya', 'samanya']],
        [['median'], ['මධ්‍යස්ථය'], ['madhyasthaya']],
        [['mode'], ['මාතය'], ['mathaya']],
        [['frequency'], ['සංඛ්‍යාත'], ['sankyatha']],
        [['cartesian plane', 'coordinates', 'coordinate'], ['කාටීසීය තලය', 'ඛණ්ඩාංක'], ['kartisiya thalaya', 'khandanka']],
        [['gradient', 'slope'], ['අනුක්‍රමණය'], ['anukramanaya']],
        [['pythagoras', 'pythagorean', 'hypotenuse'], ['පයිතගරස්', 'කර්ණය'], ['pythagoras', 'karnaya']],
        [['trigonometry', 'sine', 'cosine', 'tangent ratio'], ['ත්‍රිකෝණමිතිය'], ['thrikonamithiya']],
        [['matrix', 'matrices'], ['න්‍යාස'], ['nyasa']],
        [['congruence', 'congruent'], ['අංගසම'], ['angasama']],
        [['similar triangles', 'equiangular'], ['සමකෝණී'], ['samakoni']],
        [['locus', 'loci', 'construction', 'constructions'], ['පථ', 'නිර්මාණ'], ['patha', 'nirmana']],
        [['solid', 'solids', 'cube', 'cuboid', 'cylinder', 'cone', 'sphere', 'prism', 'pyramid'], ['ඝන වස්තු', 'ඝනකය', 'සිලින්ඩරය', 'කේතුව', 'ගෝලය'], ['ghana wasthu', 'ghanakaya', 'cylinder eka']],
        [['surface area'], ['පෘෂ්ඨ වර්ගඵලය'], ['prushta wargapalaya']],
        [['scale diagram', 'scale drawing'], ['පරිමාණ රූප'], ['parimana rupa']],
        [['tessellation'], ['ටෙසලාකරණය'], ['tesalakaranaya']],
        [['speed', 'rate'], ['වේගය', 'ශීඝ්‍රතාව'], ['wegaya', 'shighrathawa']],
        [['compound interest', 'interest'], ['වැල් පොලී', 'පොලී'], ['wal poli', 'poli']],
        [['shares', 'dividend', 'share market'], ['කොටස්', 'ලාභාංශ'], ['kotas', 'labhamsha']],
        [['midpoint theorem', 'midpoint'], ['මධ්‍ය ලක්ෂ්‍ය'], ['madhya lakshya']],
        [['bearing', 'directions', 'north'], ['දිගංශය', 'දිශා'], ['digamshaya', 'disha']],
        [['addition', 'add', 'sum'], ['එකතු', 'එකතුව'], ['ekathu', 'ekathuwa', 'ekatu']],
        [['subtraction', 'subtract', 'difference'], ['අඩු', 'වෙනස'], ['adu', 'wenasa']],
        [['multiplication', 'multiply', 'product'], ['ගුණ', 'ගුණිතය', 'ගුණ කිරීම'], ['guna', 'gunakireema', 'gunithaya']],
        [['division', 'divide', 'quotient'], ['බෙදීම', 'බෙදන්න'], ['bedima', 'bedanna']],
        [['simplify', 'simplest form'], ['සුළු කරන්න', 'සරල කරන්න'], ['sulu karanna', 'sarala karanna']],
        [['axiom', 'axioms'], ['ප්‍රත්‍යක්ෂ'], ['prathyaksha']],
        [['calculator'], ['ගණක යන්ත්‍රය'], ['ganaka yanthraya']],
        [['scientific notation'], ['විද්‍යාත්මක අංකනය'], ['widyathmaka ankanaya']],
        [['real numbers', 'irrational', 'surd'], ['තාත්වික සංඛ්‍යා', 'අපරිමේය'], ['thathwika sankya', 'aparimeya']],
    ];

    /**
     * The glossary as prompt lines, "English = Sinhala-medium term (Singlish spelling)", so the tutor writes the
     * exact terms of the Sinhala-medium textbooks and the spellings students use.
     */
    public static function promptLines(bool $singlish): string
    {
        return collect(self::TERMS)->map(fn ($term) => sprintf('%s = %s%s', $term[0][0], $term[1][0],
            $singlish && isset($term[2][0]) ? ' ('.$term[2][0].')' : ''))->implode("\n");
    }

    /** English search terms implied by a question written in Sinhala, Singlish or English. */
    public static function englishTerms(string $question): array
    {
        $lower = mb_strtolower($question);
        $words = preg_split('/[^\p{L}\p{M}\p{N}]+/u', $lower, -1, PREG_SPLIT_NO_EMPTY);
        $found = [];
        // Longest Sinhala matches win: ත්‍රිකෝණ (triangle) must not also count as කෝණ (angle).
        $sinhalaHits = [];
        foreach (self::TERMS as $index => [, $sinhala]) {
            foreach ($sinhala as $term) {
                if (str_contains($lower, $term)) {
                    $sinhalaHits[$index][] = $term;
                }
            }
        }
        $all = array_merge(...array_values($sinhalaHits ?: [[]]));
        foreach (self::TERMS as $index => [$english, $sinhala, $singlish]) {
            $hit = false;
            foreach ($sinhalaHits[$index] ?? [] as $term) {
                $inside = false;
                foreach ($all as $other) {
                    if ($other !== $term && mb_strlen($other) > mb_strlen($term) && str_contains($other, $term)
                        && mb_substr_count($lower, $other) >= mb_substr_count($lower, $term)) {
                        $inside = true;
                    }
                }
                if (! $inside) {
                    $hit = true;
                    break;
                }
            }
            if (! $hit) {
                foreach ([...$singlish, ...$english] as $term) {
                    $term = mb_strtolower($term);
                    if (str_contains($term, ' ') ? str_contains($lower, $term) : in_array($term, $words, true)) {
                        $hit = true;
                        break;
                    }
                }
            }
            if ($hit) {
                array_push($found, ...$english);
            }
        }

        return array_values(array_unique($found));
    }

    /** Sinhala-medium textbook terms (shortest form, which matches the inflected ones) for a question in any language. */
    public static function sinhalaTerms(string $question): array
    {
        $english = array_map('mb_strtolower', self::englishTerms($question));

        return collect(self::TERMS)->filter(fn ($term) => array_intersect(array_map('mb_strtolower', $term[0]), $english))
            ->map(fn ($term) => collect($term[1])->sortBy(fn ($form) => mb_strlen($form))->first())
            ->filter()->unique()->values()->all();
    }
}
