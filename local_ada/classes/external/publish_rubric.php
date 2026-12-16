<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

namespace local_ada\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_ada\local\draft;
use local_ada\local\rubric_publisher;

/**
 * Crea en la Tarea la rúbrica que el docente revisó y confirmó.
 *
 * @package    local_ada
 * @copyright  2026 Juan Luis Fernandez Abreu (UCV)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class publish_rubric extends external_api {
    /**
     * Parameter definition.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course ID'),
            'draftid' => new external_value(PARAM_INT, 'Draft returned by local_ada_generate_rubric'),
        ]);
    }

    /**
     * Publishes the rubric in the assignment it was generated for.
     *
     * @param int $courseid
     * @param int $draftid
     * @return array
     */
    public static function execute(int $courseid, int $draftid): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'draftid' => $draftid,
        ]);

        self::validate_context(\context_course::instance($params['courseid']));
        \local_ada\access_helper::require_access_in_course($params['courseid']);
        \local_ada\access_helper::require_publishing_enabled();

        $course = get_course($params['courseid']);
        $cm = null;
        draft::publish_once(
            $params['draftid'],
            draft::TYPE_RUBRIC,
            (int)$course->id,
            static function (\stdClass $draft) use ($course, &$cm): array {
                // La Tarea pudo borrarse u ocultarse después de generar la rúbrica.
                $context = \context::instance_by_id((int)$draft->targetcontextid, IGNORE_MISSING);
                $cm = rubric_publisher::require_assignment($course, $context ? (int)$context->instanceid : 0);
                rubric_publisher::publish($cm, json_decode($draft->content, true));
                return [(int)$cm->context->id, (int)$draft->itemcount];
            }
        );

        return [
            'assignmentname' => $cm->get_formatted_name(['escape' => false]),
            'url' => (new \moodle_url('/grade/grading/manage.php', [
                'contextid' => $cm->context->id,
                'component' => 'mod_assign',
                'area' => 'submissions',
            ]))->out(false),
        ];
    }

    /**
     * Return structure definition.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'assignmentname' => new external_value(PARAM_TEXT, 'Assignment name'),
            'url' => new external_value(PARAM_URL, 'Link to the rubric'),
        ]);
    }
}
