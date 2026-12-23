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
 * Editing of one XML file of an extracted backup.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_anonexport\local;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use moodle_exception;

/**
 * Small helper to read and change one XML file of a backup.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class xml_file {
    /** @var string How Moodle writes a database NULL into a backup. */
    public const NULL = '$@NULL@$';

    /** @var string Path of the file. */
    protected string $path;

    /** @var DOMDocument Parsed file. */
    protected DOMDocument $dom;

    /** @var DOMXPath Search in the parsed file. */
    protected DOMXPath $xpath;

    /**
     * Read a file. A file that cannot be read stops the export, so that it never passes unchanged.
     *
     * @param string $path Path of the file.
     */
    public function __construct(string $path) {
        $this->path = $path;
        $this->dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $this->dom->load($path, LIBXML_NONET | LIBXML_PARSEHUGE);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded || !$this->dom->documentElement) {
            throw new moodle_exception('errorxml', 'local_anonexport', '', basename($path));
        }
        $this->xpath = new DOMXPath($this->dom);
    }

    /**
     * Write the changes back.
     *
     * @return void
     */
    public function save(): void {
        if ($this->dom->save($this->path) === false) {
            throw new moodle_exception('errorxml', 'local_anonexport', '', basename($this->path));
        }
    }

    /**
     * Root element.
     *
     * @return DOMElement
     */
    public function root(): DOMElement {
        return $this->dom->documentElement;
    }

    /**
     * Find elements. The result does not change while the document is edited.
     *
     * @param string $query XPath query.
     * @param DOMNode|null $context Start of the search, null for the document.
     * @return DOMElement[]
     */
    public function find(string $query, ?DOMNode $context = null): array {
        return iterator_to_array($this->xpath->query($query, $context), false);
    }

    /**
     * Text of a direct child, or an empty string if there is none.
     *
     * @param DOMNode $parent Parent element.
     * @param string $tag Tag of the child.
     * @return string
     */
    public function get(DOMNode $parent, string $tag): string {
        $nodes = $this->find($tag, $parent);
        return $nodes ? $nodes[0]->textContent : '';
    }

    /**
     * Set the text of a direct child if it exists.
     *
     * @param DOMNode $parent Parent element.
     * @param string $tag Tag of the child.
     * @param string $value New text.
     * @return void
     */
    public function set(DOMNode $parent, string $tag, string $value): void {
        foreach ($this->find($tag, $parent) as $node) {
            $this->write($node, $value);
        }
    }

    /**
     * Set the text of an element. NULL and empty elements stay as they are.
     *
     * @param DOMNode $node Element.
     * @param string $value New text.
     * @return void
     */
    public function write(DOMNode $node, string $value): void {
        if ($node->textContent === self::NULL || $node->textContent === '') {
            return;
        }
        $this->clear($node);
        $node->appendChild($this->dom->createTextNode($value));
    }

    /**
     * Remove everything inside of an element.
     *
     * @param DOMNode $node Element.
     * @return void
     */
    public function clear(DOMNode $node): void {
        while ($node->firstChild) {
            $node->removeChild($node->firstChild);
        }
    }

    /**
     * Remove elements completely.
     *
     * @param string $query XPath query.
     * @param DOMNode|null $context Start of the search, null for the document.
     * @return void
     */
    public function remove(string $query, ?DOMNode $context = null): void {
        foreach ($this->find($query, $context) as $node) {
            $node->parentNode->removeChild($node);
        }
    }

    /**
     * Bring the child elements of an element into a random order.
     *
     * @param DOMNode $parent Parent element.
     * @return void
     */
    public function shuffle(DOMNode $parent): void {
        $children = $this->find('*', $parent);
        shuffle($children);
        foreach ($children as $child) {
            $parent->appendChild($child);
        }
    }
}
