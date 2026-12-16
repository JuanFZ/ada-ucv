<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

namespace local_ada\local;

/**
 * Crea en una Tarea la rúbrica que el docente aceptó.
 *
 * @package    local_ada
 * @copyright  2026 Juan Luis Fernandez Abreu (UCV)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rubric_publisher {
    /** @var int Puntaje total cuando la Tarea no tiene una calificación numérica utilizable. */
    private const DEFAULT_MAX_SCORE = 20;

    /** @var int[] Puntajes totales que acepta el Middleware. */
    private const MAX_SCORE_RANGE = [6, 1000];

    /**
     * Comprueba que la actividad sea una Tarea del curso donde el docente puede gestionar rúbricas.
     *
     * @param \stdClass $course
     * @param int $cmid
     * @return \cm_info
     */
    public static function require_assignment(\stdClass $course, int $cmid): \cm_info {
        $cms = get_fast_modinfo($course)->get_instances_of('assign');
        foreach ($cms as $cm) {
            if ((int)$cm->id === $cmid && $cm->uservisible) {
                require_capability('moodle/grade:managegradingforms', $cm->context);
                return $cm;
            }
        }
        throw new \moodle_exception('error_assignment_notfound', 'local_ada');
    }

    /**
     * Tareas del curso en las que el docente puede poner una rúbrica.
     *
     * @param \stdClass $course
     * @return array[] Cada una con cmid, name y hasform.
     */
    public static function list_assignments(\stdClass $course): array {
        $cms = array_filter(
            get_fast_modinfo($course)->get_instances_of('assign'),
            static fn($cm) => $cm->uservisible && has_capability('moodle/grade:managegradingforms', $cm->context)
        );
        $withform = self::contexts_with_form(array_map(static fn($cm) => (int)$cm->context->id, $cms));

        return array_values(array_map(static fn($cm) => [
            'cmid' => (int)$cm->id,
            'name' => $cm->get_formatted_name(['escape' => false]),
            'hasform' => in_array((int)$cm->context->id, $withform, true),
        ], $cms));
    }

    /**
     * Impide sobrescribir una rúbrica o guía de evaluación existente: podría tener calificaciones.
     *
     * @param \context_module $context
     */
    public static function require_no_form(\context_module $context): void {
        if (self::contexts_with_form([(int)$context->id])) {
            throw new \moodle_exception('error_rubric_exists', 'local_ada');
        }
    }

    /**
     * Puntaje total de la rúbrica: la calificación máxima de la Tarea o, si no sirve, 20 puntos.
     *
     * @param \cm_info $cm
     * @return int
     */
    public static function get_max_score(\cm_info $cm): int {
        global $DB;

        $grade = (int)$DB->get_field('assign', 'grade', ['id' => $cm->instance], MUST_EXIST);
        [$min, $max] = self::MAX_SCORE_RANGE;
        return ($grade >= $min && $grade <= $max) ? $grade : self::DEFAULT_MAX_SCORE;
    }

    /**
     * Activa la calificación por rúbrica en la Tarea y guarda la definición, lista para usar.
     *
     * @param \cm_info $cm
     * @param array $rubric Rúbrica devuelta por el Middleware.
     */
    public static function publish(\cm_info $cm, array $rubric): void {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/grade/grading/lib.php');

        self::require_no_form($cm->context);

        $transaction = $DB->start_delegated_transaction();
        try {
            $manager = get_grading_manager($cm->context, 'mod_assign', 'submissions');
            $manager->set_active_method('rubric');
            $manager->get_controller('rubric')->update_definition(self::to_definition($rubric));
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }
    }

    /**
     * Contextos que ya tienen un formulario de calificación avanzada, esté activo o no.
     *
     * @param int[] $contextids
     * @return int[]
     */
    private static function contexts_with_form(array $contextids): array {
        global $DB;

        if (!$contextids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($contextids, SQL_PARAMS_NAMED);
        $ids = $DB->get_fieldset_sql(
            "SELECT DISTINCT a.contextid
               FROM {grading_areas} a
               JOIN {grading_definitions} d ON d.areaid = a.id
              WHERE a.component = :component AND a.areaname = :area AND a.contextid $insql",
            $params + ['component' => 'mod_assign', 'area' => 'submissions']
        );
        return array_map('intval', $ids);
    }

    /**
     * Traduce la rúbrica al formato que espera gradingform_rubric.
     *
     * @param array $rubric
     * @return \stdClass
     */
    private static function to_definition(array $rubric): \stdClass {
        $criteria = [];
        foreach (array_values($rubric['criteria']) as $i => $criterion) {
            $levels = [];
            foreach (array_values($criterion['levels']) as $j => $level) {
                $levels['NEWID' . ($j + 1)] = [
                    'score' => $level['score'],
                    'definition' => self::plain_text($level['label'] . ': ' . $level['definition']),
                ];
            }
            $criteria['NEWID' . ($i + 1)] = [
                'sortorder' => $i + 1,
                'description' => self::plain_text($criterion['description']),
                'levels' => $levels,
            ];
        }

        return (object)[
            'name' => self::plain_text($rubric['title']),
            'description_editor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => file_get_unused_draft_itemid()],
            'rubric' => [
                'criteria' => $criteria,
                'options' => \gradingform_rubric_controller::get_default_options(),
            ],
            'status' => \gradingform_controller::DEFINITION_STATUS_READY,
        ];
    }

    /**
     * Neutraliza etiquetas HTML del modelo sin perder texto como "x<5" y sin mostrar entidades al editar.
     *
     * Moodle guarda estos textos como HTML; un "<" seguido de espacio siempre se interpreta como texto.
     *
     * @param string $text
     * @return string
     */
    private static function plain_text(string $text): string {
        return preg_replace('/<(?=\S)/u', '< ', trim($text));
    }
}
