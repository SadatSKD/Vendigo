<?php

namespace App\Assistant;

class AnswerLanguage
{
    /** Banglish is romanized Bengali, so its reply should use Bengali script. */
    public static function isBangla(string $question): bool
    {
        if (preg_match('/[\x{0980}-\x{09FF}]/u', $question) === 1) {
            return true;
        }

        return preg_match('/\b(?:ami|amake|amar|amader|apni|apnar|tumi|tomar|ki|kivabe|kibhabe|koto|khoroch|dam|daam|hobe|hoy|hoyna|ache|ase|kore|korte|korbo|korben|chai|lagbe|pete|pabo|parbo|kothay|koi|ekhane|boshate|dorkar|keno|kobe|kemon|jodi|tahole|bolo|bolte|bolen|bolun|dekhao|bujhi|bujhte)\b/iu', $question) === 1;
    }
}
