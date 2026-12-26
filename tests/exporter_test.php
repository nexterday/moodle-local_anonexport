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
 * Tests with real backups.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_anonexport;

use advanced_testcase;
use context_course;
use context_module;
use local_anonexport\event\export_created;
use local_anonexport\local\access;
use local_anonexport\local\export_files;
use local_anonexport\local\xml_file;
use local_anonexport\privacy\provider;
use local_anonexport\task\cleanup_task;
use local_anonexport\task\export_task;
use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;
use question_engine;
use stdClass;

#[\PHPUnit\Framework\Attributes\CoversClass(exporter::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(anonymizer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(access::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(export_files::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(export_created::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(export_task::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(cleanup_task::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
/**
 * Tests of the whole export with real attempts, of the permissions and of the stored files.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_anonexport\anonymizer
 * @covers     \local_anonexport\event\export_created
 * @covers     \local_anonexport\exporter
 * @covers     \local_anonexport\local\access
 * @covers     \local_anonexport\local\export_files
 * @covers     \local_anonexport\privacy\provider
 * @covers     \local_anonexport\task\cleanup_task
 * @covers     \local_anonexport\task\export_task
 */
final class exporter_test extends advanced_testcase {
    /** @var stdClass Course. */
    protected stdClass $course;

    /** @var stdClass Quiz. */
    protected stdClass $quiz;

    /** @var stdClass Student with an attempt. */
    protected stdClass $student;

    /**
     * Load the libraries of the quiz and the restore.
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        require_once($CFG->dirroot . '/local/anonexport/lib.php');
        parent::setUpBeforeClass();
    }

    /**
     * Quiz with an attempt. Everything that must not leave the site starts with "leak".
     */
    protected function setUp(): void {
        global $CFG, $DB, $PAGE;
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->includeuserpasswordsinbackup = 1;

        $generator = $this->getDataGenerator();
        $generator->create_custom_profile_field(['datatype' => 'text', 'shortname' => 'matric', 'name' => 'Number']);
        $this->course = $generator->create_course();
        $this->student = $generator->create_user([
            'username' => 'leakuser', 'firstname' => 'Leakfirst', 'lastname' => 'Leaklast', 'middlename' => 'Leakmiddle',
            'alternatename' => 'Leakalternate', 'imagealt' => 'Leakimage', 'email' => 'leak@example.org',
            'password' => 'Long-Pass-4711', 'profile_field_matric' => 'Leakmatric',
        ]);
        set_user_preference('leakpreference', 'Leakvalue', $this->student);
        $generator->enrol_user($this->student->id, $this->course->id, 'student');
        $group = $generator->create_group([
            'courseid' => $this->course->id, 'name' => 'Leakgroup', 'enrolmentkey' => 'Leakenrol', 'idnumber' => 'leakgid',
        ]);
        groups_add_member($group->id, $this->student->id);

        $this->quiz = $generator->get_plugin_generator('mod_quiz')->create_instance([
            'course' => $this->course->id, 'name' => 'Midterm', 'intro' => 'Leakintro', 'quizpassword' => 'Leakpassword',
            'subnet' => '10.99.88.77', 'grade' => 100, 'sumgrades' => 2, 'cmidnumber' => 'leakcmid',
        ]);
        $override = ['quiz' => $this->quiz->id];
        $DB->insert_record('quiz_overrides', $override + ['userid' => $this->student->id, 'password' => 'Leakone']);
        $DB->insert_record('quiz_overrides', $override + ['groupid' => $group->id, 'password' => 'Leaktwo']);

        $questions = $generator->get_plugin_generator('core_question');
        $category = $questions->create_question_category([
            'name' => 'Leakcategory', 'info' => 'Leakinfo', 'idnumber' => 'leakcatid',
        ]);
        $essay = $questions->create_question('essay', null, [
            'category' => $category->id, 'name' => 'Leakessayname', 'idnumber' => 'leakqid',
            'graderinfo' => ['text' => 'Leakgraderinfo', 'format' => FORMAT_HTML],
        ]);
        $match = $questions->create_question('match', null, ['category' => $category->id, 'idnumber' => 'leakqid2']);
        $DB->set_field('qtype_match_subquestions', 'questiontext', 'Leaksub', ['questionid' => $match->id]);
        $coursecontext = context_course::instance($this->course->id);
        \core_tag_tag::set_item_tags('core_question', 'question', $essay->id, $coursecontext, ['Leaktag']);
        quiz_add_quiz_question($essay->id, $this->quiz);
        quiz_add_quiz_question($match->id, $this->quiz);
        $this->attempt();
        $this->setAdminUser();
        // Rendering the questions has set up the page.
        $PAGE = new \moodle_page();
    }

    /**
     * Let the student answer the essay and a teacher comment on it.
     */
    protected function attempt(): void {
        $this->setUser($this->student);
        $settings = quiz_settings::create($this->quiz->id, $this->student->id);
        $quba = question_engine::make_questions_usage_by_activity('mod_quiz', $settings->get_context());
        $quba->set_preferred_behaviour('deferredfeedback');
        $attempt = quiz_create_attempt($settings, 1, false, time(), false, $this->student->id);
        quiz_start_new_attempt($settings, $quba, $attempt, 1, time());
        quiz_attempt_save_started($settings, $quba, $attempt);
        $answer = [1 => ['answer' => 'I am Leakfirst and this is my leakanswer', 'answerformat' => FORMAT_HTML]];
        quiz_attempt::create($attempt->id)->process_submitted_actions(time(), false, $answer);
        $quba = question_engine::load_questions_usage_by_activity($attempt->uniqueid);
        $quba->finish_all_questions();
        $quba->manual_grade(1, 'Leakcomment', 1, FORMAT_HTML);
        question_engine::save_questions_usage_by_activity($quba);
    }

    /**
     * Create an export and extract it.
     *
     * @param array $options Further parameters of the exporter.
     * @return string Folder.
     */
    protected function export(array $options = []): string {
        $path = exporter::create_anonymized_mbz((int)$this->quiz->cmid, (int)get_admin()->id, ...$options);
        $folder = make_request_directory();
        get_file_packer('application/vnd.moodle.backup')->extract_to_pathname($path, $folder);
        return $folder;
    }

    /**
     * Words that start with "leak" and other secrets in all files of an export.
     *
     * @param string $folder Folder.
     * @return string[]
     */
    protected function find_leaks(string $folder): array {
        global $DB;
        $hash = $DB->get_field('user', 'password', ['id' => $this->student->id]);
        $this->assertNotEmpty($hash);
        $leaks = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $content = file_get_contents($file->getPathname());
            preg_match_all('~leak\w*|10\.99\.88\.77|' . preg_quote($hash, '~') . '~i', $content, $matches);
            $leaks = array_merge($leaks, array_map('strtolower', $matches[0]));
        }
        $leaks = array_values(array_unique($leaks));
        sort($leaks);
        return $leaks;
    }

    /**
     * Nothing readable is left, and the raw backup is gone.
     */
    public function test_no_leaks(): void {
        global $DB;
        $sink = $this->redirectEvents();
        $folder = $this->export();
        $this->assertSame([], $this->find_leaks($folder));

        $context = context_module::instance($this->quiz->cmid);
        $this->assertFalse($DB->record_exists_select('files', "component = 'backup' AND filename <> '.'"));
        $events = array_filter($sink->get_events(), fn($event) => $event instanceof export_created);
        $this->assertCount(1, $events);
        $event = reset($events);
        $this->assertSame($context->id, $event->contextid);
        $this->assertStringContainsString('with masked question text', $event->get_description());
        $this->assertStringContainsString('/mod/quiz/view.php', $event->get_url()->out(false));

        // The structure of the attempt is still there.
        $xml = new xml_file($folder . '/activities/quiz_' . $this->quiz->cmid . '/quiz.xml');
        $this->assertSame((string)$this->student->id, $xml->find('//attempt/userid')[0]->textContent);
        $this->assertCount(2, $xml->find('//question_attempt'));
        $values = array_map(fn($node) => $node->textContent, $xml->find('//variable[name="answer"]/value'));
        $this->assertSame(['Anonymized student input'], array_values(array_unique($values)));
        $this->assertNotEmpty($xml->find('//variable[name="_stemorder"]/value')[0]->textContent);
    }

    /**
     * Without masking, the question text stays, but nothing about people and no secrets of the quiz.
     */
    public function test_people_are_anonymous_without_masking(): void {
        $expected = [
            'leakcategory', 'leakcatid', 'leakessayname', 'leakgraderinfo', 'leakinfo', 'leakintro', 'leakqid', 'leakqid2',
            'leaksub', 'leaktag',
        ];
        $this->assertSame($expected, $this->find_leaks($this->export([[], [], false])));
    }

    /**
     * A slot that is excluded from masking stays readable, the answer of the student does not.
     */
    public function test_excluded_slot(): void {
        $leaks = $this->find_leaks($this->export([[], [], true, [], [1]]));
        $this->assertSame(['leakessayname', 'leakgraderinfo', 'leaktag'], $leaks);
    }

    /**
     * The export can be restored with its attempt.
     */
    public function test_restore(): void {
        global $DB;
        $courseid = $this->restore($this->export());

        $quiz = $DB->get_record('quiz', ['course' => $courseid], '*', MUST_EXIST);
        $attempt = $DB->get_record('quiz_attempts', ['quiz' => $quiz->id], '*', MUST_EXIST);
        $user = $DB->get_record('user', ['id' => $attempt->userid], '*', MUST_EXIST);
        $this->assertSame('anon' . $this->student->id, $user->username);
        $this->assertSame('', $quiz->password);
        $quba = question_engine::load_questions_usage_by_activity($attempt->uniqueid);
        $answer = $quba->get_question_attempt(1)->get_last_qt_var('answer');
        $this->assertSame('Anonymized student input', (string)$answer);
        $this->assertSame([1, 2], array_values($quba->get_slots()));
    }

    /**
     * The restore accepts an export although the accounts of an earlier one exist already on this site.
     */
    public function test_restore_with_existing_accounts(): void {
        $folder = $this->export();
        // Only the check runs here: Moodle cannot restore attempts twice in one process.
        foreach (simplexml_load_file($folder . '/users.xml')->user as $user) {
            $this->getDataGenerator()->create_user([
                'username' => (string)$user->username, 'email' => (string)$user->email,
                'firstname' => (string)$user->firstname, 'lastname' => (string)$user->lastname,
            ]);
        }
        $controller = $this->restore_controller($folder);
        $isaccepted = $controller->execute_precheck(true);
        $this->assertSame([], $controller->get_precheck_results());
        $this->assertTrue($isaccepted);
        $controller->destroy();
    }

    /**
     * Restore an extracted export into a new course.
     *
     * @param string $folder Folder of the export.
     * @return int ID of the course.
     */
    protected function restore(string $folder): int {
        $controller = $this->restore_controller($folder);
        $this->assertTrue($controller->execute_precheck());
        $controller->execute_plan();
        $courseid = (int)$controller->get_courseid();
        $controller->destroy();
        return $courseid;
    }

    /**
     * Prepare the restore of an extracted export into a new course.
     *
     * @param string $folder Folder of the export.
     * @return \restore_controller
     */
    protected function restore_controller(string $folder): \restore_controller {
        global $USER;
        $name = 'anonexport' . random_string(6);
        rename($folder, make_backup_temp_directory('') . '/' . $name);
        return new \restore_controller(
            $name,
            $this->getDataGenerator()->create_course()->id,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_EXISTING_ADDING
        );
    }

    /**
     * Data of question types and typed numbers.
     *
     * @dataProvider step_value_provider
     * @param string $name Name of the value.
     * @param string $value Value.
     * @param string $masked Expected value in a masked question.
     * @param string $readable Expected value in a readable question.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('step_value_provider')]
    public function test_step_values(string $name, string $value, string $masked, string $readable): void {
        $method = new \ReflectionMethod(anonymizer::class, 'clean_step_value');
        $this->assertSame($masked, $method->invoke(new anonymizer(), $name, $value, false));
        $this->assertSame($readable, $method->invoke(new anonymizer(), $name, $value, true));
    }

    /**
     * Values of attempt steps.
     *
     * @return array[]
     */
    public static function step_value_provider(): array {
        $input = 'Anonymized student input';
        return [
            'choice'          => ['answer', '2', '2', '2'],
            'decimal'         => ['answer', '-3.14', '-3.14', '-3.14'],
            'order'           => ['_order', '12345678,12345679', '12345678,12345679', '12345678,12345679'],
            'separators'      => ['_separators', '.$,', '.$,', '.$,'],
            'separators part' => ['_sub2_separators', ",$\u{a0}", ",$\u{a0}", ",$\u{a0}"],
            'no separators'   => ['_separators', 'Ann$Lee', '', 'Ann$Lee'],
            'variables'       => ['_randomsvars_text', 'a=3;rad=2.5;', 'a=3;rad=2.5;', 'a=3;rad=2.5;'],
            'question state'  => ['_template', 'Capital of France', '', 'Capital of France'],
            'coderunner user' => ['_STUDENT', '{"firstname":"Anna"}', '', ''],
            'cloze part'      => ['sub1_answer', 'Anna Meier', $input, $input],
            'other field'     => ['p1', 'Anna', $input, $input],
            'matriculation'   => ['answer', '12-345-678', $input, $input],
            'phone'           => ['answer', '+41 79 123 45 67', $input, $input],
            'comment'         => ['-comment', 'Well done Anna', '', ''],
            'mark'            => ['-mark', '1.5', '1.5', '1.5'],
            'language'        => ['language', 'python3', 'python3', 'python3'],
        ];
    }

    /**
     * A file that cannot be read stops the export.
     */
    public function test_broken_file(): void {
        $folder = make_request_directory();
        file_put_contents($folder . '/users.xml', '<users><user>Anna');
        $this->expectException(\moodle_exception::class);
        (new anonymizer())->process_backup_dir($folder, 1);
    }

    /**
     * Unknown files are emptied or deleted.
     */
    public function test_unknown_files(): void {
        $folder = make_request_directory();
        file_put_contents($folder . '/new.xml', '<things><thing>Anna</thing></things>');
        file_put_contents($folder . '/moodle_backup.log', 'Anna');
        (new anonymizer())->process_backup_dir($folder, 1);
        $this->assertStringNotContainsString('Anna', file_get_contents($folder . '/new.xml'));
        $this->assertFileDoesNotExist($folder . '/moodle_backup.log');
    }

    /**
     * Only people who may back up user data can export: managers, but not teachers or students.
     */
    public function test_permissions(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $context = context_module::instance($this->quiz->cmid);
        $teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $manager = $generator->create_and_enrol($this->course, 'manager');

        $this->assertTrue(access::can_export($context, (int)$manager->id));
        $this->assertFalse(access::can_export($context, (int)$teacher->id));
        $this->assertFalse(access::can_export($context, (int)$this->student->id));

        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability('moodle/backup:userinfo', CAP_ALLOW, $role, context_course::instance($this->course->id));
        $this->assertTrue(access::can_export($context, (int)$teacher->id));

        assign_capability('moodle/backup:backupactivity', CAP_PROHIBIT, $role, $context);
        $this->assertFalse(access::can_export($context, (int)$teacher->id));
        $this->setUser($teacher);
        $this->expectException(\required_capability_exception::class);
        access::require_export($context);
    }

    /**
     * Run the background task for a user.
     *
     * @param stdClass $user User.
     * @param int $cmid Course module ID.
     * @return int Number of messages.
     */
    protected function run_task(stdClass $user, int $cmid): int {
        $sink = $this->redirectMessages();
        $task = new export_task();
        $task->set_userid($user->id);
        $task->set_custom_data(['cmid' => $cmid, 'userid' => $user->id]);
        $task->execute();
        $count = $sink->count();
        $sink->close();
        return $count;
    }

    /**
     * A permission that was removed after the request, a suspended user and a deleted quiz end the task without a file.
     */
    public function test_task_checks_again(): void {
        global $DB;
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $manager = $this->getDataGenerator()->create_and_enrol($this->course, 'manager');
        $this->expectOutputRegex('~no permission.*no longer available.*no longer available~s');
        $this->assertSame(0, $this->run_task($teacher, (int)$this->quiz->cmid));
        $this->assertSame(0, $this->run_task($manager, 0));
        $DB->set_field('user', 'suspended', 1, ['id' => $manager->id]);
        $this->assertSame(0, $this->run_task($manager, (int)$this->quiz->cmid));
        $this->assertFalse($DB->record_exists('files', ['component' => 'local_anonexport']));
    }

    /**
     * Exports are served to their owner only, for 24 hours, and then deleted without a new export.
     */
    public function test_download_and_cleanup(): void {
        global $DB;
        $context = context_module::instance($this->quiz->cmid);
        $manager = $this->getDataGenerator()->create_and_enrol($this->course, 'manager');
        $this->assertSame(1, $this->run_task(get_admin(), (int)$this->quiz->cmid));
        $files = get_file_storage()->get_area_files($context->id, 'local_anonexport', 'exports', false, 'id', false);
        $this->assertCount(1, $files);
        $file = reset($files);
        $args = [(string)$file->get_itemid(), $file->get_filename()];
        $cm = get_coursemodule_from_id('quiz', $this->quiz->cmid);
        $serve = fn(array $args) => local_anonexport_pluginfile($this->course, $cm, $context, 'exports', $args, true);

        $this->assertFalse($serve([]));
        $this->setUser($manager);
        $this->assertFalse($serve($args));

        $this->setAdminUser();
        $DB->set_field('files', 'timecreated', time() - DAYSECS - 60, ['component' => 'local_anonexport']);
        $this->assertFalse($serve($args));

        $this->expectOutputRegex('~Deleted exports: 1~');
        $task = new cleanup_task();
        $this->assertNotEmpty($task->get_name());
        $task->execute();
        $this->assertFalse($DB->record_exists('files', ['component' => 'local_anonexport']));
    }

    /**
     * The privacy API finds, exports and deletes the stored files.
     */
    public function test_privacy(): void {
        global $DB;
        $context = context_module::instance($this->quiz->cmid);
        $admin = get_admin();
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'manager');
        foreach ([$admin, $other] as $user) {
            $path = make_request_directory() . '/export' . $user->id . '.mbz';
            file_put_contents($path, 'content');
            export_files::store($context, (int)$user->id, $path);
        }
        $count = fn($user) => $DB->count_records_select(
            'files',
            "component = 'local_anonexport' AND filename <> '.' AND userid = ?",
            [$user->id]
        );

        $collection = provider::get_metadata(new \core_privacy\local\metadata\collection('local_anonexport'));
        $this->assertCount(1, $collection->get_collection());
        $this->assertEquals([$context->id], provider::get_contexts_for_userid((int)$admin->id)->get_contextids());
        $userlist = new \core_privacy\local\request\userlist($context, 'local_anonexport');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$admin->id, $other->id], $userlist->get_userids());

        $approved = new \core_privacy\local\request\approved_contextlist($admin, 'local_anonexport', [$context->id]);
        provider::export_user_data($approved);
        $files = \core_privacy\local\request\writer::with_context($context)->get_files(['Anonymized Quiz Export']);
        $this->assertCount(1, $files);

        provider::delete_data_for_user($approved);
        $this->assertSame([0, 1], [$count($admin), $count($other)]);
        $users = new \core_privacy\local\request\approved_userlist($context, 'local_anonexport', [$other->id]);
        provider::delete_data_for_users($users);
        $this->assertSame(0, $count($other));
        export_files::store($context, (int)$other->id, $path);
        provider::delete_data_for_all_users_in_context($context);
        $this->assertFalse($DB->record_exists('files', ['component' => 'local_anonexport']));
    }
}
