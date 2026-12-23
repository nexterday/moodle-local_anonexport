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
 * Form definition for anonymized quiz export configuration.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_anonexport\form;

use moodleform;
use question_bank;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');
require_once($CFG->libdir . '/questionlib.php');

/**
 * Export configuration form.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class export_form extends moodleform {
    /**
     * Define form fields.
     *
     * @return void
     */
    public function definition(): void {
        $mform = $this->_form;

        $mform->addElement('hidden', 'cmid', $this->_customdata['cmid']);
        $mform->setType('cmid', PARAM_INT);

        $qtypes = [];
        foreach (question_bank::get_all_qtypes() as $qtype) {
            $qtypes[$qtype->name()] = $qtype->local_name() . ' (' . $qtype->name() . ')';
        }

        // Section 1: Text Masking & Custom Exceptions.
        $mform->addElement('header', 'maskingheader', get_string('maskingsection', 'local_anonexport'));

        $mform->addElement('advcheckbox', 'maskquestions', get_string('maskquestions', 'local_anonexport'));
        $mform->setDefault('maskquestions', 1);
        $mform->addHelpButton('maskquestions', 'maskquestions', 'local_anonexport');

        $maskselect = $mform->addElement(
            'select',
            'excludemaskqtypes',
            get_string('excludemaskqtypes', 'local_anonexport'),
            $qtypes
        );
        $maskselect->setMultiple(true);
        $maskselect->setSize(8);
        $mform->addHelpButton('excludemaskqtypes', 'excludemaskqtypes', 'local_anonexport');
        $mform->disabledIf('excludemaskqtypes', 'maskquestions', 'notchecked');

        $mform->addElement('text', 'excludemaskslots', get_string('excludemaskslots', 'local_anonexport'), ['size' => 30]);
        $mform->setType('excludemaskslots', PARAM_TEXT);
        $mform->addHelpButton('excludemaskslots', 'excludemaskslots', 'local_anonexport');
        $mform->disabledIf('excludemaskslots', 'maskquestions', 'notchecked');

        // Section 2: Answer Scrambling & Custom Exceptions.
        $mform->addElement('header', 'scramblingheader', get_string('scramblingsection', 'local_anonexport'));

        $select = $mform->addElement('select', 'excludeqtypes', get_string('excludeqtypes', 'local_anonexport'), $qtypes);
        $select->setMultiple(true);
        $select->setSize(8);
        $mform->addHelpButton('excludeqtypes', 'excludeqtypes', 'local_anonexport');

        $defaults = ['stack', 'multianswer', 'ddwtos', 'ddimageortext', 'gapselect', 'coderunner', 'formulas'];
        $mform->setDefault('excludeqtypes', $defaults);

        $mform->addElement('text', 'excludeslots', get_string('excludeslots', 'local_anonexport'), ['size' => 30]);
        $mform->setType('excludeslots', PARAM_TEXT);
        $mform->addHelpButton('excludeslots', 'excludeslots', 'local_anonexport');

        $this->add_action_buttons(true, get_string('queuebtn', 'local_anonexport'));
    }
}
