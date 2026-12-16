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
use local_ada\client\middleware_client;
use local_ada\local\draft;
use local_ada\local\rubric_publisher;

/**
 * Genera una rúbrica para una Tarea del curso mediante el Middleware de ADA.
 *
 * @package    local_ada
 * @copyright  2026 Juan Luis Fernandez Abreu (UCV)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class generate_rubric extends external_api {
    /** @var int Longitud máxima de las indicaciones; debe coincidir con max_length en el Middleware. */
    public const INSTRUCTIONS_MAX_LENGTH = 500;

    /**
     * Parameter definition.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course ID'),
            'cmid' => new external_value(PARAM_INT, 'Assignment that the rubric is for'),
            'instructions' => new external_value(PARAM_TEXT, 'What the rubric must assess'),
            'criteria' => new external_value(PARAM_INT, 'Number of criteria (3-6)', VALUE_DEFAULT, 4),
            'levels' => new external_value(PARAM_INT, 'Number of levels (3-5)', VALUE_DEFAULT, 4),
            'provider' => new external_value(PARAM_ALPHA, 'Provider override (auto, gemini, openrouter)', VALUE_DEFAULT, 'auto'),
        ]);
    }

    /**
     * Generates the rubric and stores it as a draft for review.
     *
     * @param int $courseid
     * @param int $cmid
     * @param string $instructions
     * @param int $criteria
     * @param int $levels
     * @param string $provider
     * @return array
     */
    public static function execute(
        int $courseid,
        int $cmid,
        string $instructions,
        int $criteria = 4,
        int $levels = 4,
        string $provider = 'auto'
    ): array {
        global $CFG;

        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'cmid' => $cmid,
            'instructions' => $instructions,
            'criteria' => $criteria,
            'levels' => $levels,
            'provider' => $provider,
        ]);

        self::validate_context(\context_course::instance($params['courseid']));
        \local_ada\access_helper::require_access_in_course($params['courseid']);

        $instructions = trim($params['instructions']);
        $length = \core_text::strlen($instructions);
        if ($length < 3 || $length > self::INSTRUCTIONS_MAX_LENGTH) {
            throw new \moodle_exception('error_question_length', 'local_ada', '', self::INSTRUCTIONS_MAX_LENGTH);
        }
        if (!in_array($params['provider'], generate_questions::PROVIDERS, true)) {
            throw new \invalid_parameter_exception('Invalid provider.');
        }

        $course = get_course($params['courseid']);
        $cm = rubric_publisher::require_assignment($course, $params['cmid']);
        // Se comprueba antes de generar para no gastar cuota en algo que no se podrá publicar.
        rubric_publisher::require_no_form($cm->context);

        $result = (new middleware_client())->post_json('/v1/rubrics/generate', [
            'moodle_version' => ((int)$CFG->branch >= 500) ? '5.0' : '4.5',
            'course_shortname' => $course->shortname,
            'activity_name' => \core_text::substr($cm->name, 0, 255),
            'instructions' => $instructions,
            'criteria_count' => max(3, min(6, $params['criteria'])),
            'level_count' => max(3, min(5, $params['levels'])),
            'max_score' => rubric_publisher::get_max_score($cm),
            'language' => current_language(),
            'provider' => $params['provider'],
        ]);

        $rubric = $result['rubric'] ?? null;
        if (empty($rubric['criteria'])) {
            throw new \moodle_exception('error_middleware_unavailable', 'local_ada');
        }
        $json = json_encode($rubric, JSON_UNESCAPED_UNICODE);

        $draftid = 0;
        if (\local_ada\access_helper::publishing_enabled()) {
            $draftid = draft::create(
                draft::TYPE_RUBRIC,
                (int)$course->id,
                $json,
                count($rubric['criteria']),
                $result,
                (int)$cm->context->id
            );
        }

        return [
            'draftid' => $draftid,
            'assignmentname' => $cm->get_formatted_name(['escape' => false]),
            'rubricjson' => $json,
            'providerused' => (string)($result['provider_used'] ?? ''),
            'latencyms' => (int)($result['latency_ms'] ?? 0),
        ];
    }

    /**
     * Return structure definition.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'draftid' => new external_value(PARAM_INT, 'Draft to publish, or 0 if publishing is disabled'),
            'assignmentname' => new external_value(PARAM_TEXT, 'Assignment name'),
            'rubricjson' => new external_value(PARAM_RAW, 'JSON-encoded rubric for preview'),
            'providerused' => new external_value(PARAM_TEXT, 'LLM provider used'),
            'latencyms' => new external_value(PARAM_INT, 'Inference latency in ms'),
        ]);
    }
}
