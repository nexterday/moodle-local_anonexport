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
 * Replacement of readable text by dummy words.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_anonexport\local;

/**
 * Masks words and keeps the markup and code that a question needs to work.
 *
 * The dummy words come from a random key that exists only during one export. Without the key nobody can test guesses
 * against a masked word.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class text_masker {
    /** @var string Parts that stay: comments and tags (cleaned later), Cloze, STACK and TeX code, frequent entities. */
    protected const TOKENS = '~(<!--.*?-->|</?[a-z][a-z0-9]*(?:\s[^<>]*)?/?>|\{[0-9]*:[A-Z_]+:(?:[^}\\\\]|\\\\.)+\}|\{@.*?@\}'
        . '|\[\[[^\]]+\]\]|\$\$.*?\$\$|\\\\\(.*?\\\\\)|&(?:nbsp|lt|gt|amp|quot);)~isu';

    /** @var string[] HTML attributes that hold no readable text. */
    protected const ATTRIBUTES = [
        'align', 'border', 'class', 'cellpadding', 'cellspacing', 'colspan', 'dir', 'height', 'lang', 'role', 'rowspan',
        'scope', 'style', 'type', 'valign', 'width',
    ];

    /** @var string Random key of this export. */
    protected string $key;

    /**
     * Create a masker with a new key.
     */
    public function __construct() {
        $this->key = random_bytes(32);
    }

    /**
     * Mask all readable text.
     *
     * @param string $text Text, with or without HTML.
     * @param int $seed ID of the question or other item; the same word gets different dummies in different items.
     * @return string
     */
    public function mask(string $text, int $seed): string {
        if (trim($text) === '' || $text === xml_file::NULL) {
            return $text;
        }
        $parts = preg_split(self::TOKENS, $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            // Broken or extreme input: keep nothing.
            return 'x';
        }
        $masked = '';
        foreach ($parts as $i => $part) {
            $masked .= $i % 2 ? $this->token($part, $seed) : $this->words($part, $seed);
        }
        return $masked;
    }

    /**
     * Clean one part that has a technical meaning.
     *
     * @param string $token Tag, comment or code.
     * @param int $seed Seed.
     * @return string
     */
    protected function token(string $token, int $seed): string {
        if (str_starts_with($token, '<!--')) {
            return '';
        }
        if ($token[0] === '<') {
            return $this->tag($token, $seed);
        }
        if (preg_match('~^(\{[0-9]*:[A-Z_]+:)(.+)\}$~is', $token, $match)) {
            return $match[1] . $this->words($match[2], $seed) . '}';
        }
        if ($token[0] === '$' || $token[0] === '\\') {
            $command = '~(\\\\(?:text[a-z]*|mbox|hbox)\s*\{)([^{}]*)~';
            return preg_replace_callback($command, fn($match) => $match[1] . $this->words($match[2], $seed), $token) ?? 'x';
        }
        return $token;
    }

    /**
     * Rebuild a tag with harmless attributes; the values of all others (alt, title, src, href) are masked.
     *
     * @param string $tag HTML tag.
     * @param int $seed Seed.
     * @return string
     */
    protected function tag(string $tag, int $seed): string {
        preg_match('~^</?[a-z][a-z0-9]*~i', $tag, $name);
        preg_match_all('~\s([a-z][a-z0-9:_-]*)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s"\'>]+)~i', $tag, $attributes, PREG_SET_ORDER);
        $clean = $name[0];
        foreach ($attributes as [, $attribute, $value]) {
            $value = trim($value, '"\'');
            if (!in_array(strtolower($attribute), self::ATTRIBUTES, true)) {
                $attribute = str_starts_with(strtolower($attribute), 'data-') ? 'data-x' : $attribute;
                $value = implode('@@PLUGINFILE@@', array_map(
                    fn($part) => $this->words($part, $seed),
                    explode('@@PLUGINFILE@@', $value)
                ));
            }
            $clean .= ' ' . $attribute . '="' . str_replace('"', '&quot;', $value) . '"';
        }
        return $clean . (str_ends_with($tag, '/>') ? ' />' : '>');
    }

    /**
     * Replace every word of two or more letters.
     *
     * @param string $text Text without markup.
     * @param int $seed Seed.
     * @return string
     */
    protected function words(string $text, int $seed): string {
        return preg_replace_callback('~\p{L}[\p{L}\p{M}]+~u', function (array $match) use ($seed): string {
            $hash = hash_hmac('sha256', $seed . ':' . $match[0], $this->key);
            return 'x' . substr($hash, 0, \core_text::strlen($match[0]) - 1);
        }, $text) ?? 'x';
    }
}
