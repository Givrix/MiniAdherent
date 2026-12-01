<?php

namespace App\Models;

use App\Support\Phonetic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Member extends Model
{
    protected $fillable = [
        'morphy',
        'firstname',
        'lastname',
        'pseudo',
        'company',
        'email',
        'subscription_date',
        'subscription_end',
        'created_at',
    ];

    // Empreintes internes : jamais exposées dans les réponses JSON (vue publique notamment).
    protected $hidden = ['search', 'phonetic'];

    protected static function booted(): void
    {
        // Empreinte de recherche normalisée (minuscules, accents retirés) pour une recherche
        // insensible à la casse et aux accents, y compris sous SQLite.
        static::saving(function (self $member) {
            $member->search = $member->buildSearchIndex();
            $member->phonetic = $member->buildPhoneticIndex();
        });
    }

    /** Concatène les champs d'identité sous forme normalisée, séparés par des espaces. */
    public function buildSearchIndex(): string
    {
        return static::normalize(implode(' ', array_filter(
            [$this->firstname, $this->lastname, $this->pseudo, $this->company],
            fn ($value) => $value !== null && trim((string) $value) !== '',
        )));
    }

    /** Minuscules + translittération des accents (Élodie -> elodie, Pérès -> peres). */
    public static function normalize(?string $value): string
    {
        return Str::ascii(mb_strtolower(trim((string) $value)));
    }

    /** Codes phonétiques des mots des champs d'identité, séparés par des espaces. */
    public function buildPhoneticIndex(): string
    {
        $codes = [];

        foreach (['firstname', 'lastname', 'pseudo', 'company'] as $field) {
            foreach (preg_split('/[^\\p{L}]+/u', (string) $this->$field, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
                $code = Phonetic::code($word);

                if ($code !== '') {
                    $codes[] = $code;
                }
            }
        }

        return implode(' ', array_unique($codes));
    }

    protected function casts(): array
    {
        return [
            'subscription_date' => 'date:Y-m-d',
            'subscription_end' => 'date:Y-m-d',
        ];
    }
}
