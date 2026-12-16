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

defined('MOODLE_INTERNAL') || die();

/**
 * External API for generating multiple-choice questions via ADA Middleware.
 *
 * @package    local_ada
 * @copyright  2026 Juan Luis Fernandez Abreu (UCV)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class generate_questions extends external_api {
    /** @var int Longitud máxima del tema; debe coincidir con max_length en el Middleware. */
    public const TOPIC_MAX_LENGTH = 500;

    /** @var string[] Niveles de dificultad aceptados por el Middleware. */
    private const DIFFICULTIES = ['basic', 'intermediate', 'advanced'];

    /** @var string[] Proveedores que el docente puede elegir. */
    public const PROVIDERS = ['auto', 'gemini', 'openrouter'];

    /** @var string[] Formatos de exportación soportados. */
    private const EXPORT_FORMATS = ['moodle_xml', 'gift'];

    /**
     * Parameter definition.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course ID'),
            'topic' => new external_value(PARAM_TEXT, 'Topic or base content'),
            'count' => new external_value(PARAM_INT, 'Number of questions (1-10)', VALUE_DEFAULT, 3),
            'difficulty' => new external_value(PARAM_ALPHA, 'Difficulty level', VALUE_DEFAULT, 'intermediate'),
            'provider' => new external_value(PARAM_ALPHA, 'Provider override (auto, groq, gemini)', VALUE_DEFAULT, 'auto'),
            'exportformat' => new external_value(PARAM_ALPHANUMEXT, 'Export format (moodle_xml, gift)', VALUE_DEFAULT, 'moodle_xml'),
        ]);
    }

    /**
     * Executes question generation through the ADA Middleware.
     *
     * @param int $courseid
     * @param string $topic
     * @param int $count
     * @param string $difficulty
     * @param string $provider
     * @param string $exportformat
     * @return array
     */
    public static function execute(
        int $courseid,
        string $topic,
        int $count = 3,
        string $difficulty = 'intermediate',
        string $provider = 'auto',
        string $exportformat = 'moodle_xml'
    ): array {
        global $CFG, $DB;

        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'topic' => $topic,
            'count' => $count,
            'difficulty' => $difficulty,
            'provider' => $provider,
            'exportformat' => $exportformat,
        ]);

        // Primero se valida el contexto (login, acceso al curso) y luego la capacidad y la categoría.
        $context = \context_course::instance((int)$params['courseid']);
        self::validate_context($context);
        \local_ada\access_helper::require_access_in_course((int)$params['courseid']);

        $topic = trim($params['topic']);
        if ($topic === '' || \core_text::strlen($topic) > self::TOPIC_MAX_LENGTH) {
            throw new \moodle_exception('error_topic_length', 'local_ada', '', self::TOPIC_MAX_LENGTH);
        }
        if (!in_array($params['difficulty'], self::DIFFICULTIES, true)
                || !in_array($params['provider'], self::PROVIDERS, true)
                || !in_array($params['exportformat'], self::EXPORT_FORMATS, true)) {
            throw new \invalid_parameter_exception('Invalid difficulty, provider or export format.');
        }

        $course = $DB->get_record('course', ['id' => $params['courseid']], 'id, shortname', MUST_EXIST);
        // $CFG->branch es '405' en Moodle 4.5 y '500' en Moodle 5.0.
        $moodleversion = ((int)$CFG->branch >= 500) ? '5.0' : '4.5';

        $client = new middleware_client();
        $result = $client->post_json('/v1/questions/generate', [
            'moodle_version' => $moodleversion,
            'course_shortname' => $course->shortname,
            'topic' => $topic,
            'question_type' => 'multichoice',
            'export_format' => $params['exportformat'],
            'count' => max(1, min(10, (int)$params['count'])),
            'difficulty' => $params['difficulty'],
            'language' => current_language(),
            'provider' => $params['provider'],
        ]);

        $questions = $result['questions'] ?? [];
        $draftid = 0;
        if (\local_ada\access_helper::publishing_enabled() && !empty($result['moodle_xml'])) {
            $draftid = draft::create(
                draft::TYPE_QUESTIONS,
                (int)$course->id,
                $result['moodle_xml'],
                count($questions),
                $result
            );
        }

        return [
            'draftid' => $draftid,
            'providerused' => (string)($result['provider_used'] ?? ''),
            'modelused' => (string)($result['model_used'] ?? ''),
            'latencyms' => (int)($result['latency_ms'] ?? 0),
            'filename' => (string)($result['filename'] ?? 'ada_preguntas.xml'),
            'exportedcontent' => (string)($result['exported_content'] ?? ''),
            'questionsjson' => json_encode($questions, JSON_UNESCAPED_UNICODE),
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
            'providerused' => new external_value(PARAM_TEXT, 'LLM provider used'),
            'modelused' => new external_value(PARAM_TEXT, 'Model identifier used'),
            'latencyms' => new external_value(PARAM_INT, 'Inference latency in ms'),
            'filename' => new external_value(PARAM_FILE, 'Suggested XML filename'),
            'exportedcontent' => new external_value(PARAM_RAW, 'Moodle XML content'),
            'questionsjson' => new external_value(PARAM_RAW, 'JSON-encoded questions for preview'),
        ]);
    }
}

