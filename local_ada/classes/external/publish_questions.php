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
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_ada\local\draft;
use local_ada\local\question_bank_locator;
use local_ada\local\question_publisher;

/**
 * Guarda en el Banco de preguntas las preguntas que el docente revisó y confirmó.
 *
 * @package    local_ada
 * @copyright  2026 Juan Luis Fernandez Abreu (UCV)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class publish_questions extends external_api {
    /**
     * Parameter definition.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course ID'),
            'draftid' => new external_value(PARAM_INT, 'Draft returned by local_ada_generate_questions'),
            'indexes' => new external_multiple_structure(
                new external_value(PARAM_INT, 'Zero-based position of an accepted question')
            ),
        ]);
    }

    /**
     * Publishes the accepted questions of a draft.
     *
     * @param int $courseid
     * @param int $draftid
     * @param int[] $indexes
     * @return array
     */
    public static function execute(int $courseid, int $draftid, array $indexes): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'draftid' => $draftid,
            'indexes' => $indexes,
        ]);

        self::validate_context(\context_course::instance($params['courseid']));
        \local_ada\access_helper::require_access_in_course($params['courseid']);
        \local_ada\access_helper::require_publishing_enabled();

        $indexes = array_values(array_unique($params['indexes']));
        if (!$indexes) {
            throw new \moodle_exception('error_nothing_selected', 'local_ada');
        }

        $course = get_course($params['courseid']);
        $published = null;
        draft::publish_once(
            $params['draftid'],
            draft::TYPE_QUESTIONS,
            (int)$course->id,
            static function (\stdClass $draft) use ($course, $indexes, &$published): array {
                if (min($indexes) < 0 || max($indexes) >= $draft->itemcount) {
                    throw new \invalid_parameter_exception('Question position out of range.');
                }
                $published = question_publisher::publish($course, $draft->content, $indexes);
                return [(int)$published->category->contextid, count($published->questionids)];
            }
        );

        return [
            'count' => count($published->questionids),
            'categoryname' => format_string($published->category->name, true, ['escape' => false]),
            'url' => question_bank_locator::get_category_url($published->category, (int)$course->id)->out(false),
        ];
    }

    /**
     * Return structure definition.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'count' => new external_value(PARAM_INT, 'Questions saved'),
            'categoryname' => new external_value(PARAM_TEXT, 'Question bank category'),
            'url' => new external_value(PARAM_URL, 'Link to the category in the question bank'),
        ]);
    }
}
