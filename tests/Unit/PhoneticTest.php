<?php

namespace Tests\Unit;

use App\Support\Phonetic;
use PHPUnit\Framework\TestCase;

class PhoneticTest extends TestCase
{
    public function test_it_encodes_phonetically_close_words_to_the_same_code(): void
    {
        $this->assertSame(Phonetic::code('Pérès'), Phonetic::code('Perrez'));
        $this->assertSame(Phonetic::code('Dupont'), Phonetic::code('Dupond'));
        $this->assertSame(Phonetic::code('Martin'), Phonetic::code('Martins'));
        $this->assertSame(Phonetic::code('Fillon'), Phonetic::code('Filon'));
        $this->assertSame(Phonetic::code('Philippe'), Phonetic::code('Filipe'));
        $this->assertSame(Phonetic::code('Hébert'), Phonetic::code('Ébert'));
    }

    public function test_it_ignores_accents_and_case(): void
    {
        $this->assertSame('P600', Phonetic::code('Pérès'));
        $this->assertSame('P600', Phonetic::code('PERES'));
        $this->assertSame('P600', Phonetic::code('peret'));
        $this->assertSame('E300', Phonetic::code('Élodie'));
    }

    public function test_it_returns_stable_four_character_codes(): void
    {
        $this->assertSame('N500', Phonetic::code('Némo'));
        $this->assertSame('J500', Phonetic::code('Jean'));
        $this->assertSame('M635', Phonetic::code('Martin'));
        $this->assertSame('D150', Phonetic::code('DUPONT'));
        $this->assertSame('C656', Phonetic::code('Crèmerie'));
        $this->assertSame('L000', Phonetic::code('Louis'));
    }

    public function test_it_returns_an_empty_code_for_empty_input(): void
    {
        $this->assertSame('', Phonetic::code(''));
        $this->assertSame('', Phonetic::code(null));
        $this->assertSame('', Phonetic::code('   '));
        $this->assertSame('', Phonetic::code('123'));
        $this->assertSame('', Phonetic::code('!?'));
    }
}
