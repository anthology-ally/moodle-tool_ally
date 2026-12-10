<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Testcase class for the tool_ally\componentsupport\component_base class.
 *
 * @package   tool_ally
 * @author    Guy Thomas
 * @copyright Copyright (c) 2018 Open LMS (https://www.openlms.net) / 2023 Anthology Inc. and its affiliates
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
namespace tool_ally;

use tool_ally\local_content;
use tool_ally\componentsupport\glossary_component; // Note this could be any component that extends component_base.
use tool_ally\testing\traits\component_assertions;

/**
 * Testcase class for the tool_ally\componentsupport\component_base class.
 *
 * @package   tool_ally
 * @author    Guy Thomas
 * @copyright Copyright (c) 2018 Open LMS (https://www.openlms.net) / 2023 Anthology Inc. and its affiliates
 * @group     tool_ally
 * @group     ally
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class components_component_base_test extends \advanced_testcase {
    use component_assertions;

    /**
     * @var stdClass
     */
    private $student;

    /**
     * @var stdClass
     */
    private $teacher;

    /**
     * @var stdClass
     */
    private $admin;

    /**
     * @var stdClass
     */
    private $course;

    /**
     * @var context_course
     */
    private $coursecontext;

    /**
     * @var glossary_component
     */
    private $component;

    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        $this->student = $gen->create_user();
        $this->teacher = $gen->create_user();
        $this->admin = get_admin();
        $this->course = $gen->create_course();
        $this->coursecontext = \context_course::instance($this->course->id);
        $gen->enrol_user($this->student->id, $this->course->id, 'student');
        $gen->enrol_user($this->teacher->id, $this->course->id, 'editingteacher');

        $this->component = local_content::component_instance('glossary');
    }

    /**
     * Test get approved author IDs for context.
     *
     * @covers \tool_ally\componentsupport\component_base::get_approved_author_ids_for_context
     */
    public function test_get_approved_author_ids_for_context(): void {
        $authorids = $this->component->get_approved_author_ids_for_context($this->coursecontext);
        $this->assertTrue(
            in_array($this->teacher->id, $authorids),
            'Teacher id ' . $this->teacher->id . ' should be in list of author ids.'
        );
        $this->assertTrue(
            in_array($this->admin->id, $authorids),
            'Admin id ' . $this->admin->id . ' should be in list of author ids.'
        );
        $this->assertFalse(
            in_array($this->student->id, $authorids),
            'Student id ' . $this->student->id . ' should NOT be in list of author ids.'
        );
    }

    /**
     * Test user is approved author type.
     *
     * @covers \tool_ally\componentsupport\component_base::user_is_approved_author_type
     */
    public function test_user_is_approved_author_type(): void {
        $this->assertFalse(
            $this->component->user_is_approved_author_type($this->student->id, $this->coursecontext),
            'Student should not be approved author type'
        );
        $this->assertTrue(
            $this->component->user_is_approved_author_type($this->teacher->id, $this->coursecontext),
            'Teacher should be approved author type'
        );
        $this->assertTrue(
            $this->component->user_is_approved_author_type($this->admin->id, $this->coursecontext),
            'Admin should be approved author type'
        );
    }

    /**
     * Call the protected map_content_items_to_cmids method on the component.
     *
     * @param mixed $table
     * @param array $contentitems
     * @return array
     */
    private function call_map_content_items_to_cmids($table, array $contentitems): array {
        $method = new \ReflectionMethod($this->component, 'map_content_items_to_cmids');
        return $method->invoke($this->component, $table, $contentitems);
    }

    /**
     * Test map content items to cmids maps a module instance to its course module.
     *
     * @covers \tool_ally\componentsupport\component_base::map_content_items_to_cmids
     */
    public function test_map_content_items_to_cmids(): void {
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);

        $mappings = $this->call_map_content_items_to_cmids('page', [['id' => $page->id]]);

        $this->assertEquals([$page->id => $page->cmid], $mappings);
    }

    /**
     * Invalid table names for map_content_items_to_cmids.
     *
     * @return array
     */
    public static function invalid_table_name_provider(): array {
        return [
            'Trailing newline' => ["page\n"],
            'Leading newline' => ["\npage"],
            'Uppercase' => ['Page'],
            'Leading digit' => ['1page'],
            'Empty string' => [''],
            'Closing brace' => ['page} x JOIN {user'],
            'Space' => ['page x'],
            'Not a string' => [123],
        ];
    }

    /**
     * Test map content items to cmids rejects invalid table names before building SQL.
     *
     * @dataProvider invalid_table_name_provider
     * @covers \tool_ally\componentsupport\component_base::map_content_items_to_cmids
     * @param mixed $table
     */
    public function test_map_content_items_to_cmids_invalid_table($table): void {
        $this->expectException(\coding_exception::class);
        $this->call_map_content_items_to_cmids($table, [['id' => 1]]);
    }
}
