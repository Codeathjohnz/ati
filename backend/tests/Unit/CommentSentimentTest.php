<?php

namespace Tests\Unit;

use App\Services\CommentSentiment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CommentSentimentTest extends TestCase
{
    public static function comments(): array
    {
        return [
            // positive — English, Cebuano, Tagalog
            ['Very knowledgeable and approachable', false, 'positive'],
            ['Maayo kaayo si maam, klaro mopasabot', false, 'positive'],
            ['Magaling at malinaw magpaliwanag', false, 'positive'],
            // negative, incl. negated praise
            ['Too fast', true, 'negative'],
            ['Paspas kaayo mo storya', true, 'negative'],
            ['Medyo pas-pas ang pag discuss', true, 'negative'],
            ['dili klaro iyang pag lecture', false, 'negative'],
            ['wala masabtan', false, 'negative'],
            ['Not totally prepared', true, 'negative'],
            // negated complaints read as praise
            ['Klaro ang iyang pagpasabot unya dili pod siya boring', false, 'positive'],
            ['Ganahan me, dili ra pud Paspas mo explain', false, 'positive'],
            // "nothing to dislike" answers
            ['Wala', true, 'no_complaint'],
            ['none so far', true, 'no_complaint'],
            ["There's nothing that I don't like", true, 'no_complaint'],
            ['wala koy dili ganahan', true, 'no_complaint'],
            // a clause boundary stops "wala" from negating the praise after it
            ['Wala man sab, okey man siya', true, 'positive'],
            // anything else written under "disliked" is a mild complaint
            ['I hope the RP provided more examples about the topic.', true, 'negative'],
        ];
    }

    #[DataProvider('comments')]
    public function test_it_labels_real_trainee_comments(string $text, bool $dislikeField, string $expected): void
    {
        $this->assertSame($expected, (new CommentSentiment())->analyze($text, $dislikeField)['label'], $text);
    }
}
