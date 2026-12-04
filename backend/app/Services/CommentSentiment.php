<?php

namespace App\Services;

/**
 * Lexicon-based sentiment for trainee comments about a Resource Person.
 *
 * Comments are a mix of English, Cebuano and Tagalog, often misspelled, so
 * this deliberately stays simple and explainable: count positive and
 * negative words/phrases, flip a word's polarity when a negator ("dili",
 * "di", "hindi", "not", "wala"…) comes right before it, and recognise the
 * very common "nothing to dislike" answers ("wala", "none so far",
 * "nothing") as a separate *no complaint* label rather than as negative.
 */
class CommentSentiment
{
    public const POSITIVE = 'positive';

    public const NEGATIVE = 'negative';

    public const NEUTRAL = 'neutral';

    public const NO_COMPLAINT = 'no_complaint';

    /** Whole-comment answers meaning "nothing to say / nothing I disliked". */
    private const NO_COMPLAINT_PATTERN = '/^(?:(?:wala|none|nothing|no|non|na|n a|nil|not at all|no comment|no comments|none so far|nothing so far|wala pa|wala man|wala po|wala man sab|wala man po|no complain|no complaints?|no dislikes?)(?:\s+(?:po|man|sab|so far|at all|naman))*)$/';

    /** Phrases anywhere in the comment that mean "I have nothing negative to say". */
    private const NO_COMPLAINT_PHRASES = [
        "nothing that i don t like", "nothing i don t like", "nothing i dislike", "nothing to dislike",
        "don t have a bad", "dont have a bad", "no bad", "no negative", "wala koy dili ganahan", "walay dili ganahan",
    ];

    /** Multi-word phrases, checked before single words. weight > 0 positive, < 0 negative. */
    private const PHRASES = [
        'well done' => 2, 'job well done' => 2, 'keep it up' => 1.5, 'god bless' => 1, 'very good' => 2,
        'easy to understand' => 2, 'easily understand' => 2, 'well explained' => 2, 'well discussed' => 2, 'well discuss' => 2,
        'time management' => 0, // neutral topic on its own; sentiment comes from the words around it
        'not applicable' => 0, 'no comment' => 0, 'no comments' => 0, 'very technical' => -1, 'too technical' => -1.5, 'all goods' => 1, 'really well' => 1, 'lack of' => -1.5, 'too much' => -1, 'to much' => -1,
        'gibasa ra' => -1.5, 'basa ra' => -1, 'more examples' => -0.5,
        'too fast' => -2, 'so fast' => -1.5, 'very fast' => -1.5, 'fast talking' => -1.5, 'too long' => -1.5, 'too lengthy' => -2,
        'hard to understand' => -2, 'difficult to understand' => -2, 'hard to hear' => -2,
        'can t hear' => -2, 'cannot hear' => -2, 'not prepared' => -2, 'not clear' => -2, 'not audible' => -2,
        'dali kaayo' => -1.5, 'pas pas' => -1.5, 'kusog kaayo' => -1, 'taas kaayo' => -1, 'hinay kaayo' => -1, 'gamay kaayo' => -1, 'gagmay kaayo' => -1,
    ];

    /** Single words (exact token match). */
    private const WORDS = [
        // English — positive
        'good' => 1, 'great' => 1.5, 'excellent' => 2, 'outstanding' => 2, 'superb' => 2, 'awesome' => 2, 'amazing' => 2,
        'nice' => 1, 'best' => 1.5, 'clear' => 1, 'clearly' => 1, 'knowledgeable' => 1.5, 'knowledgable' => 1.5, 'kwolegdeable' => 1.5,
        'informative' => 1.5, 'interesting' => 1, 'engaging' => 1.5, 'effective' => 1.5, 'helpful' => 1, 'useful' => 1,
        'relevant' => 1, 'practical' => 1, 'applicable' => 1, 'approachable' => 1.5, 'friendly' => 1, 'kind' => 1,
        'patient' => 1, 'jolly' => 1, 'funny' => 1, 'humble' => 1, 'accommodating' => 1, 'enthusiastic' => 1, 'energetic' => 1,
        'confident' => 1, 'expert' => 1.5, 'expertise' => 1, 'mastery' => 1.5, 'competent' => 1, 'professional' => 1,
        'organized' => 1, 'understandable' => 1.5, 'satisfied' => 1, 'satisfactory' => 1, 'satisfying' => 1, 'love' => 1.5,
        'loved' => 1.5, 'enjoy' => 1, 'enjoyed' => 1, 'thank' => 1, 'thanks' => 1, 'appreciate' => 1, 'appreciated' => 1,
        'inspiring' => 1.5, 'motivating' => 1, 'impressive' => 1.5, 'learned' => 1, 'learnt' => 1, 'ok' => 0.5, 'okay' => 0.5,
        'okey' => 0.5, 'fine' => 0.5, 'perfect' => 2, 'wonderful' => 2, 'fantastic' => 2, 'brilliant' => 2,
        'well' => 0.5, 'goods' => 0.5, 'like' => 0.5, 'liked' => 0.5, 'prepared' => 1, 'explained' => 0.5,
        // Cebuano / Tagalog — positive
        'maayo' => 1.5, 'maayu' => 1.5, 'maajo' => 1.5, 'mayo' => 1.5, 'nindot' => 1.5, 'klaro' => 1.5, 'malinaw' => 1.5, 'masabtan' => 1.5,
        'nasabtan' => 1.5, 'makasabot' => 1.5, 'nakasabot' => 1.5, 'kasabot' => 1, 'musabot' => 1, 'mosabot' => 1,
        'magaling' => 1.5, 'mahusay' => 1.5, 'galing' => 1.5, 'husay' => 1.5, 'maganda' => 1.5, 'salamat' => 1,
        'padayon' => 1, 'bibo' => 1, 'kabalo' => 1, 'lingaw' => 1, 'kalingaw' => 1, 'makalingaw' => 1, 'buotan' => 1,
        'matinabangon' => 1, 'nakat' => 1, 'makat' => 1, 'nahibaloan' => 1, 'nakakatuwa' => 1, 'malipayon' => 1,
        // English — negative
        'boring' => -2, 'bored' => -1.5, 'lengthy' => -1, 'wordy' => -1, 'overtime' => -1, 'late' => -1, 'rushed' => -1.5,
        'rush' => -1, 'unclear' => -2, 'confusing' => -2, 'confused' => -1.5, 'inaudible' => -2, 'unaudible' => -2,
        'jargon' => -1, 'stiff' => -1, 'stif' => -1, 'shy' => -0.5, 'nervous' => -1, 'monotonous' => -1.5, 'monotone' => -1.5,
        'sleepy' => -1.5, 'unprepared' => -2, 'disorganized' => -1.5, 'arrogant' => -2, 'rude' => -2, 'strict' => -0.5,
        'bad' => -1.5, 'poor' => -1.5, 'slow' => -0.5, 'noisy' => -1,
        // Cebuano / Tagalog — negative
        'paspas' => -1.5, 'lisod' => -1.5, 'kapoy' => -1, 'katulgon' => -1.5, 'antok' => -1.5, 'nakakaantok' => -1.5,
        'mabagal' => -1, 'mabilis' => -1, 'sayop' => -1, 'gubot' => -1.5, 'samok' => -1,
        'manglapas' => -1, 'milapas' => -1, 'lapas' => -1, 'lack' => -1, 'lacks' => -1,
    ];

    private const NEGATORS = ['not', 'no', 'never', 'dili', 'di', 'dle', 'hindi', 'wala', 'walay', 'dli', 'don', 'didn', 'isn', 'wasn', 'doesn', 'cannot'];

    /**
     * @return array{label: string, score: float}
     */
    public function analyze(?string $text, bool $answersDislikeQuestion = false): array
    {
        $normalized = $this->normalize($text);

        if ($normalized === '') {
            return ['label' => self::NO_COMPLAINT, 'score' => 0.0];
        }

        if (preg_match(self::NO_COMPLAINT_PATTERN, $normalized)) {
            return ['label' => self::NO_COMPLAINT, 'score' => 0.0];
        }

        foreach (self::NO_COMPLAINT_PHRASES as $phrase) {
            if (str_contains($normalized, $phrase)) {
                return ['label' => self::NO_COMPLAINT, 'score' => 0.0];
            }
        }

        $score = 0.0;
        // Negation only reaches within a clause: "Wala man sab, okey man siya"
        // is "nothing [to dislike], he's okay" — not "not okay".
        foreach (preg_split('/[,.;:!?\n\/]+|\s(?:pero|but|however|kaso)\s/u', mb_strtolower((string) $text)) as $clause) {
            $score += $this->scoreClause($this->normalize($clause));
        }

        // Anything written under "What did you dislike?" that is neither
        // "nothing" nor praise is, by definition, a (mild) complaint.
        if ($answersDislikeQuestion && $score == 0.0) {
            $score = -0.5;
        }

        $label = $score > 0 ? self::POSITIVE : ($score < 0 ? self::NEGATIVE : self::NEUTRAL);

        return ['label' => $label, 'score' => round($score, 2)];
    }

    private function scoreClause(string $clause): float
    {
        if ($clause === '') {
            return 0.0;
        }

        $score = 0.0;
        $padded = " {$clause} ";
        foreach (self::PHRASES as $phrase => $weight) {
            $count = substr_count($padded, " {$phrase} ");
            if ($count > 0) {
                $score += $count * $weight;
                $padded = str_replace(" {$phrase} ", ' ', $padded);
            }
        }

        $tokens = preg_split('/\s+/', trim($padded), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($tokens as $i => $token) {
            $weight = self::WORDS[$token] ?? null;
            if ($weight === null) {
                continue;
            }
            // A negator up to three words earlier flips it: "dili klaro",
            // "not very clear", "dili ra pud paspas" (not fast → mildly positive).
            $window = array_slice($tokens, max(0, $i - 3), min(3, $i));
            if (array_intersect($window, self::NEGATORS) !== []) {
                $weight = $weight > 0 ? -$weight : abs($weight) * 0.5;
            }
            $score += $weight;
        }

        return $score;
    }

    private function normalize(?string $text): string
    {
        $text = mb_strtolower(trim((string) $text));
        $text = str_replace(['’', '‘', '`'], "'", $text);
        // "don't" → "don t" so the negator survives as a token; keep letters/digits only.
        $text = preg_replace("/[^\p{L}\p{N}]+/u", ' ', $text);

        return trim(preg_replace('/\s+/', ' ', $text));
    }
}
