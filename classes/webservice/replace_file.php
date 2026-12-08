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
 * Replace a file.
 *
 * @package   tool_ally
 * @copyright Copyright (c) 2017 Open LMS (https://www.openlms.net) / 2023 Anthology Inc. and its affiliates
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_ally\webservice;

use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use tool_ally\local_file;
use tool_ally\logging\logger;

/**
 * Replace a file.
 *
 * @package   tool_ally
 * @copyright Copyright (c) 2017 Open LMS (https://www.openlms.net) / 2023 Anthology Inc. and its affiliates
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class replace_file extends loggable_external_api {
    /**
     * {@inheritdoc}
     */
    public static function service_parameters(): external_function_parameters {
        return new external_function_parameters([
            'id' => new external_value(PARAM_ALPHANUM, 'File path name SHA1 hash'),
            'userid' => new external_value(PARAM_INT, 'User id with access to file'),
            'draftitemid' => new external_value(PARAM_INT, 'itemid of new file uploaded'),
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public static function service_returns(): external_single_structure | external_multiple_structure {
        return new external_single_structure([
            'success'    => new external_value(PARAM_BOOL, 'File replaced succesfully?'),
            'newid'      => new external_value(PARAM_ALPHANUM, 'New file path name hash'),
        ]);
    }

    /**
     * Execute service.
     *
     * @param $id
     * @param $userid
     * @param $draftitemid
     * @return array
     * @throws \WebserviceInvalidParameterException
     * @throws \WebserviceParameterException
     * @throws \coding_exception
     * @throws \dml_exception
     * @throws \file_exception
     * @throws \invalid_parameter_exception
     * @throws \moodle_exception
     * @throws \required_capability_exception
     * @throws \restricted_context_exception
     * @throws \stored_file_creation_exception
     */
    public static function execute_service($id, $userid, $draftitemid) {
        global $DB, $USER;

        $params = [
            'id' => $id,
            'userid' => $userid,
            'draftitemid' => $draftitemid,
        ];
        $params = self::validate_parameters(self::service_parameters(), $params);

        $fs = get_file_storage();
        $oldfile = $fs->get_file_by_hash($params['id']);
        if (!$oldfile instanceof \stored_file) {
            throw new \moodle_exception('filenotfound', 'error');
        }
        $oldfilename = $oldfile->get_filename();

        $user = $DB->get_record('user', ['id' => $userid], '*', MUST_EXIST);

        $context = \context::instance_by_id($oldfile->get_contextid());

        self::validate_context($context);
        require_capability('moodle/course:view', $context);
        require_capability('moodle/course:viewhiddencourses', $context);
        require_capability('moodle/course:managefiles', $context);

        $replaced = false;
        $capabilities = [
            'moodle/course:update',
            'moodle/course:managefiles',
        ];

        if (!has_all_capabilities($capabilities, $context, $user)) {
            throw new \moodle_exception('usercapabilitymissing', 'tool_ally');
        }

        $filerecord = new \stdClass();
        $filerecord->contextid = $oldfile->get_contextid();
        $filerecord->component = $oldfile->get_component();
        $filerecord->filearea  = $oldfile->get_filearea();
        $filerecord->filepath  = $oldfile->get_filepath();
        $filerecord->itemid    = $oldfile->get_itemid();
        $filerecord->userid    = $oldfile->get_userid();
        $filerecord->license   = $oldfile->get_license();
        $filerecord->author    = $oldfile->get_author();
        $filerecord->source    = $oldfile->get_source();
        // Keep the sort order so that the replacement stays the main file of modules such as mod_resource.
        $filerecord->sortorder = $oldfile->get_sortorder();

        $usercontext = \context_user::instance($USER->id);

        $uploadedfiles = $fs->get_area_files(
            $usercontext->id,
            'user',
            'draft',
            $draftitemid,
            '',
            false
        );
        $newfile = reset($uploadedfiles);

        $filerecord->filename = $newfile->get_filename();

        $oldfile->delete();

        $filename = $fs->get_unused_filename(
            $filerecord->contextid,
            $filerecord->component,
            $filerecord->filearea,
            $filerecord->itemid,
            $filerecord->filepath,
            $filerecord->filename
        );
        $filerecord->filename = $filename;

        $file = $fs->create_file_from_storedfile($filerecord, $newfile);
        $replaced = true;

        if ($oldfilename != $file->get_filename()) {
            local_file::replace_html_links($oldfilename, $file);

            // We have to do this so that it will regen module text with the new file path.
            rebuild_course_cache($context->get_course_context()->instanceid, true);

            try {
                self::rename_default_named_resource($oldfilename, $file);
            } catch (\Exception $e) {
                logger::get()->error('logger:renameresourcefailed', [
                    '_explanation' => get_string('logger:renameresourcefailed_exp', 'tool_ally', $file->get_filename()),
                    '_exception' => $e,
                ]);
            }
        }

        return [
            'success' => $replaced,
            'newid' => $file->get_pathnamehash(),
        ];
    }

    /**
     * Renames a File resource whose name still comes from its old main file. Custom names are kept.
     *
     * @param string $oldfilename
     * @param \stored_file $file
     * @return bool True if renamed
     */
    private static function rename_default_named_resource(string $oldfilename, \stored_file $file): bool {
        if ($file->get_component() !== 'mod_resource' || $file->get_filearea() !== 'content') {
            return false;
        }

        $files = get_file_storage()->get_area_files(
            $file->get_contextid(),
            'mod_resource',
            'content',
            0,
            'sortorder DESC, id ASC',
            false
        );
        $mainfile = reset($files);
        if (!$mainfile || $mainfile->get_pathnamehash() !== $file->get_pathnamehash()) {
            return false;
        }

        $context = \context::instance_by_id($file->get_contextid());
        $cm = get_coursemodule_from_id('resource', $context->instanceid, 0, false, MUST_EXIST);

        $newname = self::default_name_for_replacement(trim($cm->name), $oldfilename, $file->get_filename());
        if ($newname === null) {
            return false;
        }

        return \core_courseformat\formatactions::cm($cm->course)->rename($cm->id, $newname);
    }

    /**
     * New name in the same form as the old one (file name, no extension, or drag and drop name), or null if custom.
     *
     * @param string $name
     * @param string $oldfilename
     * @param string $newfilename
     * @return string|null
     */
    public static function default_name_for_replacement(string $name, string $oldfilename, string $newfilename): ?string {
        $forms = [
            fn(string $filename): string => str_replace('_', ' ', self::strip_extension($filename)),
            fn(string $filename): string => $filename,
            fn(string $filename): string => self::strip_extension($filename),
        ];
        foreach ($forms as $form) {
            if (trim($name) === trim($form($oldfilename))) {
                $newname = trim($form($newfilename));
                return $newname === '' ? null : $newname;
            }
        }
        return null;
    }

    /**
     * Removes the extension like Moodle's drag and drop upload.
     *
     * @param string $filename
     * @return string
     */
    private static function strip_extension(string $filename): string {
        $pos = \core_text::strrpos($filename, '.');
        return $pos ? \core_text::substr($filename, 0, $pos) : $filename;
    }
}
