<?php
// This file is part of Moodle - http://moodle.org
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
// along with Moodle.  If not, see <http://gnu.org>.

/**
 * XML anonymizer and answer scrambler for extracted Moodle backups.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday (https://github.com)
 * @license    http://gnu.org GNU GPL v3 or later
 */

namespace local_anonexport;

use DOMDocument;
use DOMNode;
use DOMXPath;

/**
 * Anonymizes users, questions, and quiz attempts in extracted backup XMLs.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday (https://github.com)
 * @license    http://gnu.org GNU GPL v3 or later
 */
class anonymizer {
    /** @var array Question types excluded from answer scrambling. */
    protected array $excludedqtypes;

    /** @var array Question IDs resolved from excluded scrambling slot numbers. */
    protected array $excludedquestionids;

    /** @var bool Whether to mask question and answer text globally. */
    protected bool $maskquestions;

    /** @var array Question types excluded from text masking. */
    protected array $excludedmaskqtypes;

    /** @var array Question IDs resolved from excluded text-masking slot numbers. */
    protected array $excludedmaskquestionids;

    /** @var array Question IDs that were left unmasked. */
    protected array $unmaskedquestionids = [];

    /**
     * Constructor.
     *
     * @param array $excludedqtypes Question type names to skip scrambling.
     * @param array $excludedquestionids Question IDs to skip scrambling.
     * @param bool $maskquestions Whether to mask readable text globally.
     * @param array $excludedmaskqtypes Question type names to skip text masking.
     * @param array $excludedmaskquestionids Question IDs to skip text masking.
     */
    public function __construct(
        array $excludedqtypes = [],
        array $excludedquestionids = [],
        bool $maskquestions = true,
        array $excludedmaskqtypes = [],
        array $excludedmaskquestionids = []
    ) {
        $this->excludedqtypes = $excludedqtypes;
        $this->excludedquestionids = $excludedquestionids;
        $this->maskquestions = $maskquestions;
        $this->excludedmaskqtypes = $excludedmaskqtypes;
        $this->excludedmaskquestionids = $excludedmaskquestionids;
    }

    /**
     * Process an extracted backup directory in-place before zipping to .mbz.
     *
     * @param string $tempdir Path to the extracted backup directory.
     * @param int $cmid Course module ID of the quiz.
     * @return void
     */
    public function process_backup_dir(string $tempdir, int $cmid): void {
        if (file_exists($tempdir . '/users.xml')) {
            $this->anonymize_users($tempdir . '/users.xml');
        }
        if (file_exists($tempdir . '/questions.xml')) {
            $this->anonymize_questions($tempdir . '/questions.xml');
        }
        $quizxml = $tempdir . '/activities/quiz_' . $cmid . '/quiz.xml';
        if (file_exists($quizxml)) {
            $this->anonymize_quiz_attempts($quizxml);
        }
        $this->strip_files($tempdir);
    }

    /**
     * Scrub user PII in users.xml while keeping user IDs intact.
     *
     * @param string $filepath Path to users.xml.
     * @return void
     */
    protected function anonymize_users(string $filepath): void {
        $dom = new DOMDocument();
        $dom->load($filepath);
        $xpath = new DOMXPath($dom);

        $emptyfields = ['idnumber', 'phone1', 'phone2', 'institution', 'department', 'address', 'city', 'description'];

        foreach ($xpath->query('//user') as $user) {
            $id = $user->getAttribute('id');
            $this->set_node_value($xpath, $user, 'username', 'anon_user_' . $id);
            $this->set_node_value($xpath, $user, 'firstname', 'Student');
            $this->set_node_value($xpath, $user, 'lastname', '#' . $id);
            $this->set_node_value($xpath, $user, 'email', 'anon_' . $id . '@example.invalid');
            foreach ($emptyfields as $field) {
                $this->set_node_value($xpath, $user, $field, '');
            }
            $this->set_node_value($xpath, $user, 'lastip', '0.0.0.0');
        }

        $dom->save($filepath);
    }

    /**
     * Mask question text and scramble answer orders in questions.xml.
     *
     * @param string $filepath Path to questions.xml.
     * @return void
     */
    protected function anonymize_questions(string $filepath): void {
        $dom = new DOMDocument();
        $dom->load($filepath);
        $xpath = new DOMXPath($dom);

        foreach ($xpath->query('//question') as $question) {
            $qid = (int)$question->getAttribute('id');
            $qtype = $this->get_node_value($xpath, $question, 'qtype');

            $canscramble = !in_array($qtype, $this->excludedqtypes, true)
                && !in_array($qid, $this->excludedquestionids, true);

            $canmask = $this->maskquestions
                && !in_array($qtype, $this->excludedmaskqtypes, true)
                && !in_array($qid, $this->excludedmaskquestionids, true);

            if (!$canmask) {
                $this->unmaskedquestionids[] = $qid;
            }

            if ($canmask) {
                $this->set_node_value($xpath, $question, 'name', 'Anon [' . $qtype . '] Q-' . $qid);
                $qtext = $this->get_node_value($xpath, $question, 'questiontext');
                $this->set_node_value($xpath, $question, 'questiontext', $this->mask_html_preserve_tokens($qtext, $qid));
                $this->set_node_value($xpath, $question, 'generalfeedback', '');
            }

            if (in_array($qtype, ['kprime', 'sc', 'mtf'], true)) {
                $this->process_eth_choice_qtype($xpath, $question, $qtype, $canscramble, $canmask);
                continue;
            }

            if ($qtype === 'stack') {
                $this->process_stack_qtype($xpath, $question, $qid, $canmask);
                continue;
            }

            $query = 'plugin_qtype_' . $qtype . '_question/answers | answers';
            $answerscontainer = $xpath->query($query, $question)->item(0);
            if ($answerscontainer) {
                $answernodes = [];
                foreach ($xpath->query('answer', $answerscontainer) as $ans) {
                    $aid = (int)$ans->getAttribute('id');
                    if ($canmask) {
                        $atext = $this->get_node_value($xpath, $ans, 'answertext');
                        $this->set_node_value($xpath, $ans, 'answertext', $this->mask_html_preserve_tokens($atext, $aid));
                        $this->set_node_value($xpath, $ans, 'feedback', '');
                    }
                    $answernodes[] = $ans;
                }

                if ($canscramble && count($answernodes) > 1) {
                    foreach ($answernodes as $node) {
                        $answerscontainer->removeChild($node);
                    }
                    shuffle($answernodes);
                    foreach ($answernodes as $node) {
                        $answerscontainer->appendChild($node);
                    }
                }
            }
        }

        $dom->save($filepath);
    }

    /**
     * Handle ETH Zurich matrix/choice question types (kprime, sc, mtf).
     *
     * @param DOMXPath $xpath XPath instance.
     * @param DOMNode $question Question DOM node.
     * @param string $qtype Question type name.
     * @param bool $canscramble Whether row order should be scrambled.
     * @param bool $canmask Whether question prose should be masked.
     * @return void
     */
    protected function process_eth_choice_qtype(
        DOMXPath $xpath,
        DOMNode $question,
        string $qtype,
        bool $canscramble,
        bool $canmask
    ): void {
        $plugindata = $xpath->query('plugin_qtype_' . $qtype . '_question', $question)->item(0);
        if (!$plugindata) {
            return;
        }

        foreach ($xpath->query('columns/column', $plugindata) as $col) {
            $cid = (int)$col->getAttribute('id');
            if ($canmask) {
                $ctext = $this->get_node_value($xpath, $col, 'responsetext');
                $this->set_node_value($xpath, $col, 'responsetext', $this->mask_html_preserve_tokens($ctext, $cid));
            }
        }

        $rowscontainer = $xpath->query('rows', $plugindata)->item(0);
        if ($rowscontainer) {
            $rownodes = [];
            foreach ($xpath->query('row', $rowscontainer) as $row) {
                $rid = (int)$row->getAttribute('id');
                if ($canmask) {
                    $rtext = $this->get_node_value($xpath, $row, 'optiontext');
                    $this->set_node_value($xpath, $row, 'optiontext', $this->mask_html_preserve_tokens($rtext, $rid));
                    $this->set_node_value($xpath, $row, 'optionfeedback', '');
                }
                $rownodes[] = $row;
            }

            if ($canscramble && count($rownodes) > 1) {
                foreach ($rownodes as $node) {
                    $rowscontainer->removeChild($node);
                }
                shuffle($rownodes);
                foreach ($rownodes as $node) {
                    $rowscontainer->appendChild($node);
                }
            }
        }
    }

    /**
     * Handle STACK questions while preserving Maxima CAS logic, inputs, and PRTs.
     *
     * @param DOMXPath $xpath XPath instance.
     * @param DOMNode $question Question DOM node.
     * @param int $qid Question ID.
     * @param bool $canmask Whether question prose should be masked.
     * @return void
     */
    protected function process_stack_qtype(DOMXPath $xpath, DOMNode $question, int $qid, bool $canmask): void {
        $stackdata = $xpath->query('plugin_qtype_stack_question', $question)->item(0);
        if (!$stackdata || !$canmask) {
            return;
        }

        $fields = ['specificfeedback', 'questionnote', 'prtcorrect', 'prtpartiallycorrect', 'prtincorrect'];
        foreach ($fields as $field) {
            $val = $this->get_node_value($xpath, $stackdata, $field);
            if ($val !== '') {
                $this->set_node_value($xpath, $stackdata, $field, $this->mask_html_preserve_tokens($val, $qid));
            }
        }

        foreach ($xpath->query('.//prt_node', $stackdata) as $prtnode) {
            $nid = (int)$prtnode->getAttribute('id');
            foreach (['truefeedback', 'falsefeedback'] as $fb) {
                $val = $this->get_node_value($xpath, $prtnode, $fb);
                if ($val !== '') {
                    $this->set_node_value($xpath, $prtnode, $fb, $this->mask_html_preserve_tokens($val, $nid));
                }
            }
        }
    }

    /**
     * Scrub cached attempt summaries and free-text student inputs in quiz.xml.
     *
     * @param string $filepath Path to quiz.xml.
     * @return void
     */
    protected function anonymize_quiz_attempts(string $filepath): void {
        $dom = new DOMDocument();
        $dom->load($filepath);
        $xpath = new DOMXPath($dom);

        foreach ($xpath->query('//question_attempt') as $qa) {
            $qid = (int)$this->get_node_value($xpath, $qa, 'questionid');
            $canmaskqa = $this->maskquestions
                && !in_array($qid, $this->excludedmaskquestionids, true)
                && !in_array($qid, $this->unmaskedquestionids, true);

            if ($canmaskqa) {
                $this->set_node_value($xpath, $qa, 'questionsummary', 'Masked summary Q-' . $qid);
                $this->set_node_value($xpath, $qa, 'rightanswer', 'Masked right answer');
                $this->set_node_value($xpath, $qa, 'responsesummary', 'Masked user response');
            }
        }

        foreach ($xpath->query('//step_data') as $stepdata) {
            $name = $this->get_node_value($xpath, $stepdata, 'name');
            $value = trim($this->get_node_value($xpath, $stepdata, 'value'));

            if (str_starts_with($name, '_')) {
                continue;
            }
            $isanswer = ($name === 'answer' || str_starts_with($name, 'ans'));
            $ismathorindex = (bool)preg_match('/^[0-9,\-\.\+\*\/\^\(\)xXyYzZ=\s]+$/', $value);
            if ($isanswer && !$ismathorindex) {
                $this->set_node_value($xpath, $stepdata, 'value', 'Anonymized student input');
            }
        }

        $dom->save($filepath);
    }

    /**
     * Mask readable prose while preserving HTML tags, Cloze syntax, LaTeX, and STACK CAS tokens.
     *
     * @param string $html Input HTML string.
     * @param int $seed Deterministic seed for dummy token generation.
     * @return string
     */
    protected function mask_html_preserve_tokens(string $html, int $seed): string {
        if (trim($html) === '') {
            return '';
        }

        $pattern = '/(<[^>]+>|\{[0-9]+:[A-Z_]+:[^}]+\}|\{@[\s\S]*?@\}|\[\[[^\]]+\]\]|\$\$[\s\S]*?\$\$|\\\\\([\s\S]*?\\\\\))/';
        $parts = preg_split($pattern, $html, -1, PREG_SPLIT_DELIM_CAPTURE);

        $out = '';
        foreach ($parts as $i => $part) {
            if ($i % 2 === 1) {
                $out .= $part;
            } else {
                $out .= preg_replace_callback('/\b[a-zA-Z\p{L}]{2,}\b/u', function (array $m) use ($seed): string {
                    $len = mb_strlen($m[0]);
                    return 'x' . substr(md5($m[0] . $seed), 0, max(1, $len - 1));
                }, $part);
            }
        }

        return $out;
    }

    /**
     * Strip binary attachments and reset files.xml to prevent leaked student uploads or media.
     *
     * @param string $tempdir Extracted backup directory path.
     * @return void
     */
    protected function strip_files(string $tempdir): void {
        $filesxml = $tempdir . '/files.xml';
        if (file_exists($filesxml)) {
            $emptyxml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<files>\n</files>\n";
            file_put_contents($filesxml, $emptyxml);
        }
        $filesdir = $tempdir . '/files';
        if (is_dir($filesdir)) {
            remove_dir($filesdir, true);
        }
    }

    /**
     * Set text content of a child XML tag safely.
     *
     * @param DOMXPath $xpath XPath instance.
     * @param DOMNode $context Context DOM node.
     * @param string $tag Child tag name.
     * @param string $value Value to assign.
     * @return void
     */
    protected function set_node_value(DOMXPath $xpath, DOMNode $context, string $tag, string $value): void {
        $node = $xpath->query($tag, $context)->item(0);
        if ($node) {
            $node->nodeValue = '';
            $node->appendChild($node->ownerDocument->createTextNode($value));
        }
    }

    /**
     * Retrieve text content of a child XML tag.
     *
     * @param DOMXPath $xpath XPath instance.
     * @param DOMNode $context Context DOM node.
     * @param string $tag Child tag name.
     * @return string
     */
    protected function get_node_value(DOMXPath $xpath, DOMNode $context, string $tag): string {
        $node = $xpath->query($tag, $context)->item(0);
        return $node ? (string)$node->nodeValue : '';
    }
}
