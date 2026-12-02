<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Code phonétique « soundex français » : adaptation du SOUNDEX classique aux
 * graphies du français (h initial muet, lettres doublées, digrammes usuels,
 * terminaisons muettes). Deux mots prononcés pareillement obtiennent le même
 * code : Pérès ≈ Perrez, Dupont ≈ Dupond, Martin ≈ Martins, Fillon ≈ Filon.
 */
class Phonetic
{
    /**
     * Groupes de consonances du SOUNDEX classique (b/f/p/v, c/g/j/k/q/s/x/z,
     * d/t, m/n…). Les voyelles séparent deux consonnes de même code.
     */
    private const MAP = [
        'b' => '1', 'f' => '1', 'p' => '1', 'v' => '1',
        'c' => '2', 'g' => '2', 'j' => '2', 'k' => '2', 'q' => '2', 's' => '2', 'x' => '2', 'z' => '2',
        'd' => '3', 't' => '3',
        'l' => '4',
        'm' => '5', 'n' => '5',
        'r' => '6',
    ];

    /**
     * Digrammes / trigrammes français ramenés à leur son (ordre important :
     * les plus longs d'abord pour ne pas être devorés par un digramme inclus).
     */
    private const DIGRAPHS = [
        'gn' => 'n',
        'ph' => 'f',
        'oeu' => 'u',
        'eau' => 'o',
        'ou' => 'u',
        'au' => 'o',
        'ai' => 'e',
        'ei' => 'e',
        'eu' => 'u',
    ];

    /** Code phonétique (4 caractères) d'un mot, ou chaîne vide si vide. */
    public static function code(?string $word): string
    {
        $word = Str::ascii(mb_strtolower(trim((string) $word)));
        $word = preg_replace('/[^a-z]/', '', $word) ?? '';

        if ($word === '') {
            return '';
        }

        $word = ltrim($word, 'h');                      // h initial muet (Hébert ≈ Ébert)
        $word = preg_replace('/(.)\1+/', '$1', $word);  // lettres doublées (ll, ss, tt…)
        $word = strtr($word, self::DIGRAPHS);           // graphies courantes (ph → f, gn → n…)
        $word = str_replace('h', '', $word);            // h muet interne
        $word = preg_replace('/[dstxz]+$/', '', $word); // terminaisons muettes (Perrez ≈ Pérès)

        if ($word === '') {
            return '';
        }

        $code = strtoupper($word[0]);
        $last = self::MAP[$word[0]] ?? null;

        foreach (str_split(substr($word, 1)) as $letter) {
            $value = self::MAP[$letter] ?? null;

            if ($value === null) {
                $last = null; // une voyelle sépare deux consonnes de même code

                continue;
            }

            if ($value !== $last && strlen($code) < 4) {
                $code .= $value;
            }

            $last = $value;
        }

        return str_pad($code, 4, '0');
    }
}
