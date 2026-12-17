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
     * Call a protected method on a component.
     *
     * @param object $component
     * @param string $method
     * @param mixed ...$args
     * @return mixed
     */
    private function call_protected(object $component, string $method, ...$args) {
        return (new \ReflectionMethod($component, $method))->invoke($component, ...$args);
    }

    /**
     * Test map content items to cmids maps page content items to the page's course module only.
     *
     * @covers \tool_ally\componentsupport\component_base::map_content_items_to_cmids
     */
    public function test_map_content_items_to_cmids(): void {
        global $DB;

        $page = $this->getDataGenerator()->create_module('page', [
            'course' => $this->course->id,
            'intro' => '<p>Intro</p>',
            'introformat' => FORMAT_HTML,
            'content' => '<p>Content</p>',
            'contentformat' => FORMAT_HTML,
        ]);

        // A label course module with the same instance id as the page. Only the module name tells them apart.
        $DB->insert_record('course_modules', [
            'course' => $this->course->id,
            'module' => $DB->get_field('modules', 'id', ['name' => 'label']),
            'instance' => $page->id,
            'section' => 0,
            'added' => time(),
        ]);

        // Build the content items the same way page_component::get_annotation_maps() does,
        // so the page id appears twice: once for the intro and once for the content.
        $pagecomponent = local_content::component_instance('page');
        $introcis = $this->call_protected($pagecomponent, 'get_intro_html_content_items', $this->course->id);
        $contentcis = $this->call_protected(
            $pagecomponent,
            'get_selected_html_content_items',
            $this->course->id,
            'content'
        );
        $this->assertCount(1, $introcis);
        $this->assertCount(1, $contentcis);

        $mappings = $this->call_protected(
            $pagecomponent,
            'map_content_items_to_cmids',
            'page',
            array_merge($introcis, $contentcis)
        );

        $this->assertEquals([$page->id => $page->cmid], $mappings);
    }
}
