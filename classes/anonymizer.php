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
 * Anonymization of an extracted quiz backup.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_anonexport;

use DOMElement;
use FilesystemIterator;
use local_anonexport\local\text_masker;
use local_anonexport\local\xml_file;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Anonymizes users, questions, and quiz attempts in the XML files of an extracted backup.
 *
 * Files and fields that are not known to be harmless are emptied, so that new data of Moodle or of other plugins does
 * not slip through.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class anonymizer {
    /** @var string[] Files without personal data or free text of users. */
    protected const HARMLESSFILES = [
        'moodle_backup.xml', 'roles.xml', 'inforef.xml', 'scales.xml', 'outcomes.xml', 'completion.xml',
    ];

    /** @var string[] User fields that are kept; the names are replaced and everything else is emptied. */
    protected const HARMLESSUSERFIELDS = [
        'auth', 'autosubscribe', 'confirmed', 'currentlogin', 'deleted', 'descriptionformat', 'firstaccess', 'lang',
        'lastaccess', 'lastlogin', 'maildigest', 'maildisplay', 'mailformat', 'mnethosturl', 'policyagreed', 'theme',
        'timecreated', 'timemodified', 'timezone', 'trackforums', 'trustbitmask',
    ];

    /** @var string Tags of readable text inside of a question. */
    protected const TEXTTAGS = '~(text|feedback|hint|label|title|description|caption|instructions?|graderinfo|solution'
        . '|responsetemplate|questionnote|prtcorrect|prtpartiallycorrect|prtincorrect'
        . '|answerpreload|testcode|expected|stdin|extra)$~';

    /** @var string[] Feedback that is emptied instead of masked. */
    protected const EMPTIEDTAGS = ['generalfeedback', 'feedback', 'optionfeedback'];

    /** @var string[] Technical settings whose tag looks like readable text. */
    protected const TECHNICALTAGS = ['syntaxhint', 'context'];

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

    /** @var text_masker Masker with the key of this export. */
    protected text_masker $masker;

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
        $this->masker = new text_masker();
    }

    /**
     * Process an extracted backup directory in-place before zipping to .mbz.
     *
     * @param string $tempdir Path to the extracted backup directory.
     * @param int $cmid Course module ID of the quiz.
     * @return void
     */
    public function process_backup_dir(string $tempdir, int $cmid): void {
        // The questions come first: the attempts depend on which questions stay readable.
        $activity = 'activities/quiz_' . $cmid . '/';
        $handlers = [
            'questions.xml'              => 'anonymize_questions',
            'users.xml'                  => 'anonymize_users',
            'groups.xml'                 => 'anonymize_groups',
            'gradebook.xml'              => 'anonymize_grades',
            $activity . 'grades.xml'     => 'anonymize_grades',
            $activity . 'module.xml'     => 'anonymize_module',
            $activity . 'quiz.xml'       => 'anonymize_quiz',
        ];
        remove_dir($tempdir . '/files');
        remove_dir($tempdir . '/' . $activity . 'blocks');
        foreach ($handlers as $name => $handler) {
            if (file_exists($tempdir . '/' . $name)) {
                $xml = new xml_file($tempdir . '/' . $name);
                $this->$handler($xml);
                $xml->save();
            }
        }
        $this->empty_other_files($tempdir, array_keys($handlers));
    }

    /**
     * Empty every XML file that has no handler and is not known to be harmless, and delete all other files.
     *
     * This covers logs, comments, grade history, calendar, blocks and the list of stored files.
     *
     * @param string $tempdir Path to the extracted backup directory.
     * @param string[] $handled Files that were processed already.
     * @return void
     */
    protected function empty_other_files(string $tempdir, array $handled): void {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tempdir, FilesystemIterator::SKIP_DOTS));
        foreach (iterator_to_array($files, false) as $file) {
            $path = $file->getPathname();
            $name = substr($path, strlen($tempdir) + 1);
            if (in_array($name, $handled, true) || in_array(basename($name), self::HARMLESSFILES, true)) {
                continue;
            }
            if (strtolower($file->getExtension()) !== 'xml') {
                unlink($path);
                continue;
            }
            $xml = new xml_file($path);
            $xml->clear($xml->root());
            $xml->save();
        }
    }

    /**
     * Replace the names of the users, keep their IDs and technical fields, and empty everything else.
     *
     * @param xml_file $xml File users.xml.
     * @return void
     */
    protected function anonymize_users(xml_file $xml): void {
        foreach ($xml->find('//user') as $user) {
            $id = (int)$user->getAttribute('id');
            // The names of Moodle's own anonymous backups. The restore recognises them and uses existing accounts again.
            $values = [
                'username'  => 'anon' . $id,
                'firstname' => 'anonfirstname' . $id,
                'lastname'  => 'anonlastname' . $id,
                'email'     => 'anon' . $id . '@doesntexist.invalid',
                'lastip'    => '0.0.0.0',
                'picture'   => '0',
            ];
            // The restore cannot read these lists when they are empty, so they go completely.
            $xml->remove('password | custom_fields | tags | preferences | roles | *[*]', $user);
            foreach ($xml->find('*', $user) as $field) {
                if (isset($values[$field->nodeName])) {
                    $xml->write($field, $values[$field->nodeName]);
                } else if (!in_array($field->nodeName, self::HARMLESSUSERFIELDS, true)) {
                    $xml->write($field, '');
                }
            }
        }
    }

    /**
     * Replace the names of groups and groupings, and empty their descriptions, enrolment keys and custom fields.
     *
     * @param xml_file $xml File groups.xml.
     * @return void
     */
    protected function anonymize_groups(xml_file $xml): void {
        foreach (['group' => 'Group ', 'grouping' => 'Grouping '] as $tag => $prefix) {
            foreach ($xml->find('//' . $tag) as $group) {
                $xml->set($group, 'name', $prefix . (int)$group->getAttribute('id'));
                foreach (['idnumber', 'description', 'enrolmentkey', 'configdata'] as $field) {
                    $xml->set($group, $field, '');
                }
                $xml->set($group, 'picture', '0');
            }
        }
        $xml->remove('//groupcustomfields/*');
        $xml->remove('//groupingcustomfields/*');
    }

    /**
     * Empty the free text that teachers write next to grades.
     *
     * @param xml_file $xml File grades.xml or gradebook.xml.
     * @return void
     */
    protected function anonymize_grades(xml_file $xml): void {
        foreach ($xml->find('//feedback | //information | //iteminfo | //idnumber') as $field) {
            $xml->write($field, '');
        }
    }

    /**
     * Remove access conditions (they can hold profile values), tags, the ID number and data of other plugins.
     *
     * @param xml_file $xml File module.xml.
     * @return void
     */
    protected function anonymize_module(xml_file $xml): void {
        $xml->set($xml->root(), 'idnumber', '');
        $xml->set($xml->root(), 'availability', xml_file::NULL);
        $xml->remove('/*/tags/*');
        $xml->remove('/*/*[starts-with(name(), "plugin_")]');
    }

    /**
     * Mask question text and scramble answer orders.
     *
     * @param xml_file $xml File questions.xml.
     * @return void
     */
    protected function anonymize_questions(xml_file $xml): void {
        if ($this->maskquestions) {
            $this->anonymize_question_categories($xml);
        }
        // Comments on questions, custom fields and data of local plugins.
        $xml->remove('//question/*[starts-with(name(), "plugin_qbank_") or starts-with(name(), "plugin_local_")]');

        foreach ($xml->find('//question') as $question) {
            $id = (int)$question->getAttribute('id');
            $qtype = $xml->get($question, 'qtype');
            $isexcluded = $this->is_excluded($id, $qtype, $this->excludedmaskquestionids, $this->excludedmaskqtypes);
            if ($this->maskquestions && !$isexcluded) {
                $this->mask_question($xml, $question, $id, $qtype);
            } else {
                $this->unmaskedquestionids[] = $id;
            }
            if ($qtype !== 'stack' && !$this->is_excluded($id, $qtype, $this->excludedquestionids, $this->excludedqtypes)) {
                $plugin = 'plugin_qtype_' . $qtype . '_question';
                foreach ($xml->find("$plugin/answers | $plugin/rows | answers", $question) as $container) {
                    $xml->shuffle($container);
                }
            }
        }
    }

    /**
     * Whether a question is excluded by its ID or its type.
     *
     * @param int $id Question ID.
     * @param string $qtype Question type name.
     * @param array $ids Excluded question IDs.
     * @param array $qtypes Excluded question types.
     * @return bool
     */
    protected function is_excluded(int $id, string $qtype, array $ids, array $qtypes): bool {
        return in_array($id, $ids, true) || in_array($qtype, $qtypes, true);
    }

    /**
     * Replace the names of question categories and remove ID numbers.
     *
     * @param xml_file $xml File questions.xml.
     * @return void
     */
    protected function anonymize_question_categories(xml_file $xml): void {
        foreach ($xml->find('//question_category') as $category) {
            // The name of the top category has a meaning for the restore.
            if ((int)$xml->get($category, 'parent')) {
                $xml->set($category, 'name', 'Category ' . (int)$category->getAttribute('id'));
            }
            $xml->set($category, 'info', '');
            // ID numbers are unique in the database: NULL, not empty.
            $xml->set($category, 'idnumber', xml_file::NULL);
        }
        foreach ($xml->find('//question_bank_entry') as $entry) {
            $xml->set($entry, 'idnumber', xml_file::NULL);
        }
    }

    /**
     * Mask the readable text of one question at any depth.
     *
     * @param xml_file $xml File questions.xml.
     * @param DOMElement $question Question element.
     * @param int $id Question ID.
     * @param string $qtype Question type name.
     * @return void
     */
    protected function mask_question(xml_file $xml, DOMElement $question, int $id, string $qtype): void {
        $xml->set($question, 'name', 'Anon [' . $qtype . '] Q-' . $id);
        $xml->remove('tags/*', $question);
        foreach ($xml->find('.//*[not(*)]', $question) as $field) {
            $tag = $field->nodeName;
            $text = $field->textContent;
            if (in_array($tag, self::EMPTIEDTAGS, true)) {
                // Drag and drop types keep the number of the choice group in the feedback field.
                $isgroup = is_numeric($text) || preg_match('~^O:8:"stdClass":\d+:\{s:9:"draggroup";~', $text);
                $xml->write($field, $isgroup ? $text : '');
            } else if ($this->is_text_field($tag, $qtype)) {
                $xml->write($field, $this->masker->mask($text, $id));
            }
        }
    }

    /**
     * Whether a field of a question holds readable text.
     *
     * @param string $tag Tag of the field.
     * @param string $qtype Question type name.
     * @return bool
     */
    protected function is_text_field(string $tag, string $qtype): bool {
        if ($tag === 'answer') {
            // The model solution of CodeRunner. Other types keep numbers or formulas here.
            return $qtype === 'coderunner';
        }
        return preg_match(self::TEXTTAGS, $tag) && !in_array($tag, self::TECHNICALTAGS, true);
    }

    /**
     * Remove secrets of the quiz, mask its texts and scrub the attempts.
     *
     * @param xml_file $xml File quiz.xml.
     * @return void
     */
    protected function anonymize_quiz(xml_file $xml): void {
        // Data of access rules can hold passwords, keys or recordings of attempts.
        $xml->remove('//*[starts-with(name(), "subplugin_") or starts-with(name(), "plugin_")]');
        foreach ($xml->find('//password | //subnet | //override/reason') as $field) {
            $xml->write($field, '');
        }
        if ($this->maskquestions) {
            $texts = '//quiz/intro | //feedback/feedbacktext | //section/heading | //quiz_grade_item/name';
            foreach ($xml->find($texts) as $field) {
                $xml->write($field, $this->masker->mask($field->textContent, 0));
            }
        }
        foreach ($xml->find('//question_attempt') as $attempt) {
            $this->anonymize_question_attempt($xml, $attempt);
        }
    }

    /**
     * Scrub the summaries and all typed input of one question attempt.
     *
     * @param xml_file $xml File quiz.xml.
     * @param DOMElement $attempt Question attempt element.
     * @return void
     */
    protected function anonymize_question_attempt(xml_file $xml, DOMElement $attempt): void {
        $id = (int)$xml->get($attempt, 'questionid');
        $readable = !$this->maskquestions || in_array($id, $this->unmaskedquestionids, true);
        if (!$readable) {
            $xml->set($attempt, 'questionsummary', 'Masked summary Q-' . $id);
            $xml->set($attempt, 'rightanswer', 'Masked right answer');
        }
        // What the student wrote is personal data, whether or not the question stays readable.
        $xml->set($attempt, 'responsesummary', 'Masked user response');
        foreach ($xml->find('steps/step/response/variable', $attempt) as $variable) {
            $value = $xml->get($variable, 'value');
            $xml->set($variable, 'value', $this->clean_step_value($xml->get($variable, 'name'), $value, $readable));
        }
    }

    /**
     * Clean one stored value of an attempt step.
     *
     * Numbers, positions and simple formulas stay, because they carry the state of the attempt.
     *
     * @param string $name Name of the value.
     * @param string $value Stored value.
     * @param bool $readable Whether the question itself stays readable.
     * @return string
     */
    protected function clean_step_value(string $name, string $value, bool $readable): string {
        $issimple = (bool)preg_match('~^[0-9,\-.+*/^()xXyYzZ=\s]*$~', $value);
        if (str_starts_with($name, '_')) {
            // Written by the question type when the attempt starts. CodeRunner stores the student here.
            if (preg_match('~_separators$~', $name) && preg_match('~^[^\w$]{0,8}\$[^\w$]{0,8}$~u', $value)) {
                // Decimal and thousands separator of a numerical question. Moodle cannot read the answer without them.
                return $value;
            }
            $isvariables = (bool)preg_match('~^(\s*\w{1,20}\s*=[0-9,\-.+*/^(){}\[\]\s]*;?)*$~', $value);
            $keep = !preg_match('~student|user~i', $name) && ($readable || $issimple || $isvariables);
            return $keep ? $value : '';
        }
        if ($name === 'attachments' || str_ends_with($name, 'comment')) {
            return '';
        }
        if (preg_match('~(^|_)lang(uage)?$~', $name) && preg_match('~^[a-zA-Z0-9+#]{1,12}$~', $value)) {
            return $value;
        }
        // Eight or more digits can be a matriculation or phone number.
        $digits = preg_replace('~[\s\-()+]~', '', $value);
        return $issimple && !preg_match('~\d{8}~', $digits) ? $value : 'Anonymized student input';
    }
}
