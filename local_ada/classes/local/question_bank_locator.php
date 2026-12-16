<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

namespace local_ada\local;

/**
 * Resuelve en qué banco y categoría se guardan las preguntas, según la versión de Moodle.
 *
 * En Moodle 4.5 el banco de preguntas pertenece al curso. Desde 5.0 las categorías solo pueden estar
 * en una actividad (normalmente mod_qbank): se usa un banco compartido del curso y, si no hay ninguno,
 * se crea el predeterminado igual que hace Moodle en question/banks.php.
 *
 * @package    local_ada
 * @copyright  2026 Juan Luis Fernandez Abreu (UCV)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class question_bank_locator {
    /** @var string Identifica la categoría de ADA aunque el docente le cambie el nombre. */
    public const CATEGORY_IDNUMBER = 'local_ada';

    /**
     * Devuelve la categoría de ADA en el banco del curso; la crea la primera vez.
     *
     * @param \stdClass $course Registro completo del curso.
     * @return \stdClass Registro de question_categories.
     */
    public static function get_or_create_category(\stdClass $course): \stdClass {
        global $CFG, $DB;

        require_once($CFG->libdir . '/questionlib.php');

        $context = self::get_or_create_bank_context($course);
        require_capability('moodle/question:add', $context);

        $category = self::find_category($context->id);
        if (!$category) {
            $top = question_get_top_category($context->id, true);
            $manager = new \core_question\category_manager();
            $id = $manager->add_category(
                "{$top->id},{$context->id}",
                get_string('questioncategory', 'local_ada'),
                get_string('questioncategory_desc', 'local_ada'),
                FORMAT_HTML,
                self::CATEGORY_IDNUMBER
            );
            $category = $DB->get_record('question_categories', ['id' => $id], '*', MUST_EXIST);
        }

        return $category;
    }

    /**
     * Enlace al banco de preguntas, abierto en la categoría indicada.
     *
     * @param \stdClass $category
     * @param int $courseid
     * @return \moodle_url
     */
    public static function get_category_url(\stdClass $category, int $courseid): \moodle_url {
        $context = \context::instance_by_id($category->contextid);
        $params = $context->contextlevel == CONTEXT_MODULE ? ['cmid' => $context->instanceid] : ['courseid' => $courseid];
        return new \moodle_url('/question/edit.php', $params + ['cat' => "{$category->id},{$category->contextid}"]);
    }

    /**
     * Contexto del banco donde el docente puede agregar preguntas.
     *
     * @param \stdClass $course
     * @return \context
     */
    private static function get_or_create_bank_context(\stdClass $course): \context {
        $helper = '\core_question\local\bank\question_bank_helper';
        if (!class_exists($helper)) {
            return \context_course::instance($course->id);
        }

        $banks = $helper::get_activity_instances_with_shareable_questions([$course->id], [], ['moodle/question:add']);
        foreach ($banks as $bank) {
            if (self::find_category((int)$bank->contextid)) {
                return \context::instance_by_id($bank->contextid);
            }
        }
        if ($banks) {
            return \context::instance_by_id(reset($banks)->contextid);
        }

        $cm = $helper::create_default_open_instance(
            $course,
            $helper::get_bank_name_string('defaultbank', 'core_question', ['coursename' => $course->fullname])
        );
        return \context_module::instance($cm->id);
    }

    /**
     * Busca la categoría de ADA en un contexto.
     *
     * @param int $contextid
     * @return \stdClass|null
     */
    private static function find_category(int $contextid): ?\stdClass {
        global $DB;

        return $DB->get_record('question_categories', [
            'contextid' => $contextid,
            'idnumber' => self::CATEGORY_IDNUMBER,
        ]) ?: null;
    }
}
