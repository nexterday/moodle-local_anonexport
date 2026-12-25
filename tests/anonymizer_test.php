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
 * PHPUnit tests for local_anonexport anonymizer and exporter.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_anonexport;

use advanced_testcase;
use DOMDocument;
use DOMXPath;
use local_anonexport\task\export_task;

#[\PHPUnit\Framework\Attributes\CoversClass(anonymizer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_anonexport\local\xml_file::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(export_task::class)]
/**
 * Test cases for the XML anonymizer, answer scrambler, and backup exporter.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_anonexport\anonymizer
 * @covers     \local_anonexport\local\xml_file
 * @covers     \local_anonexport\task\export_task
 */
final class anonymizer_test extends advanced_testcase {
    /**
     * Test scrubbing of user PII in users.xml while preserving user IDs.
     *
     * @return void
     */
    public function test_anonymize_users_preserves_ids_and_scrubs_pii(): void {
        $tempdir = make_request_directory();
        $usersxml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<users>
  <user id="42" contextid="100">
    <username>alice.smith</username>
    <idnumber>S1234567</idnumber>
    <email>alice.smith@university.example.org</email>
    <firstname>Alice</firstname>
    <lastname>Smith</lastname>
    <phone1>+41 44 123 45 67</phone1>
    <phone2>0791234567</phone2>
    <institution>ETH Zurich</institution>
    <department>Computer Science</department>
    <address>Raemistrasse 101</address>
    <city>Zurich</city>
    <description>Confidential student bio</description>
    <lastip>129.132.10.5</lastip>
  </user>
</users>
XML;
        file_put_contents($tempdir . '/users.xml', $usersxml);

        $anonymizer = new anonymizer();
        $anonymizer->process_backup_dir($tempdir, 99);

        $dom = new DOMDocument();
        $dom->load($tempdir . '/users.xml');
        $xpath = new DOMXPath($dom);
        $user = $xpath->query('//user')->item(0);

        $this->assertSame('42', $user->getAttribute('id'));
        $this->assertSame('anon42', $xpath->query('username', $user)->item(0)->nodeValue);
        $this->assertSame('anonfirstname42', $xpath->query('firstname', $user)->item(0)->nodeValue);
        $this->assertSame('anonlastname42', $xpath->query('lastname', $user)->item(0)->nodeValue);
        $this->assertSame('anon42@doesntexist.invalid', $xpath->query('email', $user)->item(0)->nodeValue);
        $this->assertSame('', $xpath->query('idnumber', $user)->item(0)->nodeValue);
        $this->assertSame('', $xpath->query('institution', $user)->item(0)->nodeValue);
        $this->assertSame('0.0.0.0', $xpath->query('lastip', $user)->item(0)->nodeValue);
    }

    /**
     * Test masking of prose while preserving HTML tags, LaTeX, Cloze, and STACK Maxima CAS syntax.
     *
     * @return void
     */
    public function test_anonymize_questions_preserves_tokens_and_stack_cas(): void {
        $tempdir = make_request_directory();
        $questionsxml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<question_categories>
  <question_category id="1">
    <question_bank_entries>
      <question_bank_entry id="10">
        <question_version id="20">
          <questions>
            <question id="501">
              <name>Secret Exam Derivative Question</name>
              <questiontext>&lt;p&gt;Differentiate {@ta1@} with respect to \(x\)
                and enter [[input:ans1]] [[validation:ans1]].&lt;/p&gt;</questiontext>
              <generalfeedback>Confidential solution explanation</generalfeedback>
              <qtype>stack</qtype>
              <plugin_qtype_stack_question>
                <questionvariables>ta1: diff(x^3, x);</questionvariables>
                <specificfeedback>Secret feedback [[feedback:prt1]]</specificfeedback>
                <questionnote>{@ta1@}</questionnote>
                <prtcorrect>Well done student!</prtcorrect>
                <prtpartiallycorrect>Almost right</prtpartiallycorrect>
                <prtincorrect>Incorrect attempt</prtincorrect>
                <prts>
                  <prt id="1">
                    <prt_nodes>
                      <prt_node id="77">
                        <sans>ans1</sans>
                        <tans>ta1</tans>
                        <truefeedback>Secret node true feedback</truefeedback>
                        <falsefeedback>Secret node false feedback</falsefeedback>
                      </prt_node>
                    </prt_nodes>
                  </prt>
                </prts>
              </plugin_qtype_stack_question>
            </question>
          </questions>
        </question_version>
      </question_bank_entry>
    </question_bank_entries>
  </question_category>
</question_categories>
XML;
        file_put_contents($tempdir . '/questions.xml', $questionsxml);

        $anonymizer = new anonymizer(['stack'], [], true);
        $anonymizer->process_backup_dir($tempdir, 99);

        $dom = new DOMDocument();
        $dom->load($tempdir . '/questions.xml');
        $xpath = new DOMXPath($dom);

        $qtext = $xpath->query('//question[@id="501"]/questiontext')->item(0)->nodeValue;
        $this->assertStringNotContainsString('Differentiate', $qtext);
        $this->assertStringContainsString('<p>', $qtext);
        $this->assertStringContainsString('{@ta1@}', $qtext);
        $this->assertStringContainsString('\(x\)', $qtext);
        $this->assertStringContainsString('[[input:ans1]]', $qtext);
        $this->assertStringContainsString('[[validation:ans1]]', $qtext);

        $qvars = $xpath->query('//questionvariables')->item(0)->nodeValue;
        $this->assertSame('ta1: diff(x^3, x);', $qvars);
        $this->assertSame('ans1', $xpath->query('//prt_node[@id="77"]/sans')->item(0)->nodeValue);
        $this->assertSame('ta1', $xpath->query('//prt_node[@id="77"]/tans')->item(0)->nodeValue);

        $truefb = $xpath->query('//prt_node[@id="77"]/truefeedback')->item(0)->nodeValue;
        $this->assertStringNotContainsString('Secret', $truefb);
    }

    /**
     * Test ETH Zurich kprime/mtf row masking, answer scrambling, and slot exclusion.
     *
     * @return void
     */
    public function test_eth_kprime_and_slot_exclusion(): void {
        $tempdir = make_request_directory();
        $questionsxml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<question_categories>
  <question_category id="1">
    <question_bank_entries>
      <question_bank_entry id="11">
        <question_version id="21">
          <questions>
            <question id="601">
              <name>Kprime Secret Question</name>
              <questiontext>Evaluate the following four statements:</questiontext>
              <generalfeedback>Hidden feedback</generalfeedback>
              <qtype>kprime</qtype>
              <plugin_qtype_kprime_question>
                <columns>
                  <column id="1"><number>1</number><responsetext>True</responsetext></column>
                  <column id="2"><number>2</number><responsetext>False</responsetext></column>
                </columns>
                <rows>
                  <row id="101">
                    <number>1</number><optiontext>First confidential statement</optiontext>
                    <optionfeedback>fb1</optionfeedback>
                  </row>
                  <row id="102">
                    <number>2</number><optiontext>Second confidential statement</optiontext>
                    <optionfeedback>fb2</optionfeedback>
                  </row>
                  <row id="103">
                    <number>3</number><optiontext>Third confidential statement</optiontext>
                    <optionfeedback>fb3</optionfeedback>
                  </row>
                  <row id="104">
                    <number>4</number><optiontext>Fourth confidential statement</optiontext>
                    <optionfeedback>fb4</optionfeedback>
                  </row>
                </rows>
              </plugin_qtype_kprime_question>
            </question>
            <question id="602">
              <name>Excluded Multichoice Question</name>
              <questiontext>Keep my option order intact</questiontext>
              <generalfeedback></generalfeedback>
              <qtype>multichoice</qtype>
              <plugin_qtype_multichoice_question>
                <answers>
                  <answer id="201"><answertext>Alpha</answertext><fraction>1.0</fraction><feedback></feedback></answer>
                  <answer id="202"><answertext>Beta</answertext><fraction>0.0</fraction><feedback></feedback></answer>
                  <answer id="203"><answertext>Gamma</answertext><fraction>0.0</fraction><feedback></feedback></answer>
                </answers>
              </plugin_qtype_multichoice_question>
            </question>
          </questions>
        </question_version>
      </question_bank_entry>
    </question_bank_entries>
  </question_category>
</question_categories>
XML;
        file_put_contents($tempdir . '/questions.xml', $questionsxml);

        $anonymizer = new anonymizer([], [602], true);
        $anonymizer->process_backup_dir($tempdir, 99);

        $dom = new DOMDocument();
        $dom->load($tempdir . '/questions.xml');
        $xpath = new DOMXPath($dom);

        $rows = $xpath->query('//question[@id="601"]//rows/row');
        $this->assertSame(4, $rows->length);
        $rowids = [];
        foreach ($rows as $row) {
            $rowids[] = $row->getAttribute('id');
            $text = $xpath->query('optiontext', $row)->item(0)->nodeValue;
            $this->assertStringNotContainsString('confidential', $text);
        }
        sort($rowids);
        $this->assertSame(['101', '102', '103', '104'], $rowids);

        $answers = $xpath->query('//question[@id="602"]//answers/answer');
        $ansids = [];
        foreach ($answers as $ans) {
            $ansids[] = $ans->getAttribute('id');
        }
        $this->assertSame(['201', '202', '203'], $ansids);
    }

    /**
     * Test custom text-masking exceptions by question type and question slot ID.
     *
     * @return void
     */
    public function test_text_masking_exceptions_by_qtype_and_slot(): void {
        $tempdir = make_request_directory();
        mkdir($tempdir . '/activities/quiz_99', 0777, true);

        $questionsxml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<question_categories>
  <question_category id="1">
    <question_bank_entries>
      <question_bank_entry id="12">
        <question_version id="22">
          <questions>
            <question id="701">
              <name>Normal Masked Question</name>
              <questiontext>This prose should be masked</questiontext>
              <generalfeedback></generalfeedback>
              <qtype>shortanswer</qtype>
              <plugin_qtype_shortanswer_question>
                <answers>
                  <answer id="301"><answertext>MaskedAnswer</answertext><fraction>1.0</fraction><feedback></feedback></answer>
                </answers>
              </plugin_qtype_shortanswer_question>
            </question>
            <question id="702">
              <name>Slot Unmasked Question</name>
              <questiontext>Keep this exact slot wording visible</questiontext>
              <generalfeedback></generalfeedback>
              <qtype>shortanswer</qtype>
              <plugin_qtype_shortanswer_question>
                <answers>
                  <answer id="302"><answertext>VisibleSlotAnswer</answertext><fraction>1.0</fraction><feedback></feedback></answer>
                </answers>
              </plugin_qtype_shortanswer_question>
            </question>
            <question id="703">
              <name>Qtype Unmasked Question</name>
              <questiontext>Keep this custom qtype wording visible</questiontext>
              <generalfeedback></generalfeedback>
              <qtype>coderunner</qtype>
            </question>
          </questions>
        </question_version>
      </question_bank_entry>
    </question_bank_entries>
  </question_category>
</question_categories>
XML;
        file_put_contents($tempdir . '/questions.xml', $questionsxml);

        $quizxml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<activity id="10" moduleid="99" modulename="quiz">
  <quiz id="10">
    <attempts>
      <attempt id="400">
        <userid>42</userid>
        <question_usage id="500">
          <question_attempts>
            <question_attempt id="801">
              <questionid>701</questionid>
              <questionsummary>This prose should be masked</questionsummary>
              <rightanswer>MaskedAnswer</rightanswer>
              <responsesummary>Secret user reply</responsesummary>
            </question_attempt>
            <question_attempt id="802">
              <questionid>702</questionid>
              <questionsummary>Keep this exact slot wording visible</questionsummary>
              <rightanswer>VisibleSlotAnswer</rightanswer>
              <responsesummary>VisibleSlotAnswer</responsesummary>
            </question_attempt>
          </question_attempts>
        </question_usage>
      </attempt>
    </attempts>
  </quiz>
</activity>
XML;
        file_put_contents($tempdir . '/activities/quiz_99/quiz.xml', $quizxml);

        $anonymizer = new anonymizer([], [], true, ['coderunner'], [702]);
        $anonymizer->process_backup_dir($tempdir, 99);

        $qdom = new DOMDocument();
        $qdom->load($tempdir . '/questions.xml');
        $qxpath = new DOMXPath($qdom);

        $this->assertStringNotContainsString(
            'masked',
            $qxpath->query('//question[@id="701"]/questiontext')->item(0)->nodeValue
        );
        $this->assertSame(
            'Keep this exact slot wording visible',
            $qxpath->query('//question[@id="702"]/questiontext')->item(0)->nodeValue
        );
        $this->assertSame(
            'VisibleSlotAnswer',
            $qxpath->query('//answer[@id="302"]/answertext')->item(0)->nodeValue
        );
        $this->assertSame(
            'Keep this custom qtype wording visible',
            $qxpath->query('//question[@id="703"]/questiontext')->item(0)->nodeValue
        );

        $azdom = new DOMDocument();
        $azdom->load($tempdir . '/activities/quiz_99/quiz.xml');
        $azxpath = new DOMXPath($azdom);

        $this->assertSame(
            'Masked summary Q-701',
            $azxpath->query('//question_attempt[@id="801"]/questionsummary')->item(0)->nodeValue
        );
        $this->assertSame(
            'Keep this exact slot wording visible',
            $azxpath->query('//question_attempt[@id="802"]/questionsummary')->item(0)->nodeValue
        );
    }

    /**
     * End-to-end test of exporter::create_anonymized_mbz() and ad-hoc background task notification.
     *
     * @return void
     */
    public function test_end_to_end_export_and_adhoc_task(): void {
        $this->resetAfterTest(true);
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user([
            'username'  => 'realstudent01',
            'firstname' => 'RealFirst',
            'lastname'  => 'RealLast',
            'email'     => 'realstudent01@example.org',
        ]);
        $generator->enrol_user($student->id, $course->id, 'student');

        $quizgenerator = $generator->get_plugin_generator('mod_quiz');
        $quiz = $quizgenerator->create_instance(['course' => $course->id, 'name' => 'Midterm Exam']);

        $questiongenerator = $generator->get_plugin_generator('core_question');
        $cat = $questiongenerator->create_question_category();
        $q = $questiongenerator->create_question('truefalse', null, [
            'category'     => $cat->id,
            'name'         => 'Confidential TrueFalse',
            'questiontext' => ['text' => 'Is Zurich in Switzerland?', 'format' => FORMAT_HTML],
        ]);
        quiz_add_quiz_question($q->id, $quiz);

        $sink = $this->redirectMessages();
        $admin = get_admin();

        $task = new export_task();
        $task->set_userid($admin->id);
        $task->set_custom_data([
            'cmid'               => $quiz->cmid,
            'userid'             => $admin->id,
            'excludedqtypes'     => ['stack'],
            'excludedslots'      => [],
            'maskquestions'      => true,
            'excludedmaskqtypes' => [],
            'excludedmaskslots'  => [],
        ]);
        $task->execute();

        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame('local_anonexport', $messages[0]->component);
        $this->assertSame('exportready', $messages[0]->eventtype);
        $this->assertStringContainsString('Midterm Exam', $messages[0]->subject);
        $this->assertStringContainsString('pluginfile.php', $messages[0]->fullmessage);
    }
}
