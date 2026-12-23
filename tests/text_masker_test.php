<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Tests of the text masker.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_anonexport;

use local_anonexport\local\text_masker;

#[\PHPUnit\Framework\Attributes\CoversClass(text_masker::class)]
/**
 * Tests of the text masker.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_anonexport\local\text_masker
 */
final class text_masker_test extends \basic_testcase {
    /**
     * Readable text disappears from every place where it can hide.
     *
     * @dataProvider hidden_text_provider
     * @param string $text Text that holds the word "secret".
     * @param string $kept Part that has to stay.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('hidden_text_provider')]
    public function test_hidden_text(string $text, string $kept): void {
        $masked = (new text_masker())->mask($text, 7);
        $this->assertStringNotContainsStringIgnoringCase('secret', $masked);
        if ($kept !== '') {
            $this->assertStringContainsString($kept, $masked);
        }
    }

    /**
     * Texts with a hidden word.
     *
     * @return array[]
     */
    public static function hidden_text_provider(): array {
        return [
            'plain'            => ['A secret word', ' '],
            'next to a digit'  => ['secret2 and 2secret', '2'],
            'with underscore'  => ['anna_secret', '_'],
            'alt text'         => ['<img src="@@PLUGINFILE@@/secret.png" alt="The secret" width="5">', 'src="@@PLUGINFILE@@/'],
            'unquoted title'   => ['<a title=secret href=\'https://secret.example\'>x</a>', '</a>'],
            'data attribute'   => ['<p data-secret="secret">x</p>', '<p '],
            'words in a tag'   => ['<p secret words>x</p>', '<p>'],
            'comment'          => ['a<!-- secret > secret -->b', 'ab'],
            'no tag'           => ['1 < 2 secret > 1', '1 < 2 '],
            'cloze answer'     => ['{1:SHORTANSWER:=secret~%50%secret#secret}', '{1:SHORTANSWER:='],
            'cloze escaped'    => ['{1:SA:=a\}secret}', '{1:SA:=a\}'],
            'text in TeX'      => ['\(x = \text{secret} + 1\)', '\(x = \text{'],
            'invalid encoding' => ["secret \xC3\x28", ''],
        ];
    }

    /**
     * Code and layout that a question needs stay.
     */
    public function test_technical_parts_stay(): void {
        $text = '<p class="a">{@ta1@} [[input:ans1]] $$\frac{1}{2}$$ &nbsp; 3.5</p><br/>';
        $this->assertSame(str_replace('<br/>', '<br />', $text), (new text_masker())->mask($text, 7));
        $this->assertSame('$@NULL@$', (new text_masker())->mask('$@NULL@$', 7));
    }

    /**
     * Nobody can test guesses: the dummy words differ in every export, but are stable inside of one.
     */
    public function test_words_cannot_be_guessed(): void {
        $masker = new text_masker();
        $this->assertSame($masker->mask('confidential', 7), $masker->mask('confidential', 7));
        $this->assertNotSame($masker->mask('confidential', 7), $masker->mask('confidential', 8));
        $this->assertNotSame($masker->mask('confidential', 7), (new text_masker())->mask('confidential', 7));
    }
}
