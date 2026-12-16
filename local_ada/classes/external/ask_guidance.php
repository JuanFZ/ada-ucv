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
use local_ada\client\middleware_client;

defined('MOODLE_INTERNAL') || die();

/**
 * External API: contextual guidance (orientación contextualizada) through the ADA Middleware.
 *
 * Sends only the question, Moodle branch, page type, capability flags and the
 * recent text of the chat. No personal data is sent.
 *
 * @package    local_ada
 * @copyright  2026 Juan Luis Fernandez Abreu (UCV)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ask_guidance extends external_api {
    /** @var int Max question length; must match the Middleware schema. */
    public const QUESTION_MAX_LENGTH = 500;

    /** @var int Max previous turns sent as context. */
    private const HISTORY_MAX_TURNS = 6;

    /** @var int Max characters per previous turn. */
    private const HISTORY_TURN_MAX_LENGTH = 1500;

    /** @var string[] Capabilities referenced by the orientation catalog. */
    private const CAPABILITIES = [
        'local/ada:use',
        'moodle/question:add',
        'moodle/course:manageactivities',
        'mod/quiz:addinstance',
        'mod/quiz:manage',
    ];

    /**
     * Parameter definition.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course ID'),
            'question' => new external_value(PARAM_TEXT, 'Teacher question'),
            'pagetype' => new external_value(PARAM_ALPHANUMEXT, 'Moodle page type', VALUE_DEFAULT, ''),
            'history' => new external_multiple_structure(
                new external_single_structure([
                    'role' => new external_value(PARAM_ALPHA, 'user or assistant'),
                    'text' => new external_value(PARAM_TEXT, 'Turn text'),
                ]),
                'Recent chat turns (text only)',
                VALUE_DEFAULT,
                []
            ),
        ]);
    }

    /**
     * Asks the Middleware for guidance.
     *
     * @param int $courseid
     * @param string $question
     * @param string $pagetype
     * @param array $history
     * @return array
     */
    public static function execute(int $courseid, string $question, string $pagetype = '', array $history = []): array {
        global $CFG;

        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'question' => $question,
            'pagetype' => $pagetype,
            'history' => $history,
        ]);

        $context = \context_course::instance((int)$params['courseid']);
        self::validate_context($context);
        \local_ada\access_helper::require_access_in_course((int)$params['courseid']);

        $question = trim($params['question']);
        if (\core_text::strlen($question) < 3 || \core_text::strlen($question) > self::QUESTION_MAX_LENGTH) {
            throw new \moodle_exception('error_question_length', 'local_ada', '', self::QUESTION_MAX_LENGTH);
        }

        $turns = [];
        foreach (array_slice($params['history'], -self::HISTORY_MAX_TURNS) as $turn) {
            $text = trim(\core_text::substr((string)$turn['text'], 0, self::HISTORY_TURN_MAX_LENGTH));
            if ($text !== '' && in_array($turn['role'], ['user', 'assistant'], true)) {
                $turns[] = ['role' => $turn['role'], 'text' => $text];
            }
        }

        $capabilities = [];
        foreach (self::CAPABILITIES as $cap) {
            $capabilities[$cap] = has_capability($cap, $context);
        }

        $client = new middleware_client();
        $result = $client->post_json('/v1/guidance/ask', [
            'moodle_version' => ((int)$CFG->branch >= 500) ? '5.0' : '4.5',
            'question' => $question,
            'page_type' => \core_text::strtolower(\core_text::substr($params['pagetype'], 0, 100)),
            'capabilities' => $capabilities,
            'publishing_enabled' => \local_ada\access_helper::publishing_enabled(),
            'history' => $turns,
            'language' => current_language(),
        ]);

        return [
            'answer' => (string)($result['answer'] ?? ''),
            'inscope' => !empty($result['in_scope']),
            'verified' => !empty($result['verified_for_version']),
            'tasktitles' => array_map('strval', (array)($result['task_titles'] ?? [])),
            'missingcapabilities' => array_map('strval', (array)($result['missing_capabilities'] ?? [])),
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
            'answer' => new external_value(PARAM_RAW, 'Guidance text (plain text, escaped by the client)'),
            'inscope' => new external_value(PARAM_BOOL, 'Whether the question is covered by the catalog'),
            'verified' => new external_value(PARAM_BOOL, 'Whether the cited steps are verified for this Moodle version'),
            'tasktitles' => new external_multiple_structure(new external_value(PARAM_TEXT, 'Task title')),
            'missingcapabilities' => new external_multiple_structure(new external_value(PARAM_TEXT, 'Capability')),
            'providerused' => new external_value(PARAM_TEXT, 'LLM provider used'),
            'latencyms' => new external_value(PARAM_INT, 'Latency in ms'),
        ]);
    }
}
