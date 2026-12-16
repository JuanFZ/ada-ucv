<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

namespace local_ada;

use local_ada\external\list_assignments;
use local_ada\external\publish_questions;
use local_ada\external\publish_rubric;
use local_ada\local\draft;

/**
 * Publicación en Moodle de lo generado por ADA, tras la confirmación del docente.
 *
 * @package    local_ada
 * @copyright  2026 Juan Luis Fernandez Abreu (UCV)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_ada\local\draft
 * @covers     \local_ada\local\question_publisher
 * @covers     \local_ada\local\question_bank_locator
 * @covers     \local_ada\local\rubric_publisher
 */
final class publish_test extends \advanced_testcase {
    /** @var \stdClass Curso en una categoría autorizada. */
    private \stdClass $course;

    /** @var \stdClass Docente con permiso de edición. */
    private \stdClass $teacher;

    /**
     * Curso autorizado, publicación habilitada y sesión del docente.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $this->course = $this->getDataGenerator()->create_course(['fullname' => 'Estructuras de Datos']);
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        set_config('allowedcategories', $this->course->category, 'local_ada');
        set_config('enablepublish', 1, 'local_ada');
        $this->setUser($this->teacher);
    }

    /**
     * Moodle XML con la misma estructura que produce el Middleware.
     *
     * @param int $count
     * @param int|null $broken Posición de una pregunta con una sola opción, que Moodle rechaza al guardarla.
     * @return string
     */
    private static function questions_xml(int $count, ?int $broken = null): string {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><quiz>';
        for ($i = 0; $i < $count; $i++) {
            $second = '<answer fraction="0" format="html"><text>Opción B</text><feedback format="html"><text>No</text></feedback></answer>';
            $xml .= "<question type=\"multichoice\"><name><text>Pregunta {$i}</text></name>" .
                "<questiontext format=\"html\"><text><![CDATA[<p>¿Cuánto vale x&lt;5 en el caso {$i}?</p>]]></text></questiontext>" .
                '<generalfeedback format="html"><text>Retroalimentación general</text></generalfeedback>' .
                '<defaultgrade>1.0</defaultgrade><penalty>0.3333333</penalty><hidden>0</hidden>' .
                '<single>true</single><shuffleanswers>true</shuffleanswers><answernumbering>abc</answernumbering>' .
                '<answer fraction="100" format="html"><text>Opción A</text><feedback format="html"><text>Sí</text></feedback></answer>' .
                ($i === $broken ? '' : $second) .
                '<tags><tag><text>ADA</text></tag></tags></question>';
        }
        return $xml . '</quiz>';
    }

    /**
     * Guarda un borrador de preguntas del usuario actual.
     *
     * @param int $count
     * @param int|null $broken
     * @return int
     */
    private function questions_draft(int $count, ?int $broken = null): int {
        return draft::create(draft::TYPE_QUESTIONS, (int)$this->course->id, self::questions_xml($count, $broken), $count, []);
    }

    /**
     * Crea una Tarea y un borrador de rúbrica para ella.
     *
     * @return array [registro de la Tarea, id del borrador]
     */
    private function rubric_draft(): array {
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id, 'grade' => 20]);
        $levels = static fn(float $max) => [
            ['label' => 'Insuficiente', 'score' => 0, 'definition' => 'Sin evidencia <b>alguna</b>'],
            ['label' => 'Aceptable', 'score' => $max / 2, 'definition' => 'Cumple si n<5'],
            ['label' => 'Excelente', 'score' => $max, 'definition' => 'Completo'],
        ];
        $rubric = ['title' => 'Trabajo de investigación', 'max_score' => 20, 'criteria' => [
            ['description' => 'Claridad del problema', 'max_score' => 7.5, 'levels' => $levels(7.5)],
            ['description' => 'Método', 'max_score' => 7.5, 'levels' => $levels(7.5)],
            ['description' => 'Fuentes', 'max_score' => 5, 'levels' => $levels(5)],
        ]];
        $draftid = draft::create(
            draft::TYPE_RUBRIC,
            (int)$this->course->id,
            json_encode($rubric, JSON_UNESCAPED_UNICODE),
            3,
            [],
            (int)\context_module::instance($assign->cmid)->id
        );
        return [$assign, $draftid];
    }

    /**
     * Total de preguntas guardadas en el sitio.
     *
     * @return int
     */
    private static function count_questions(): int {
        global $DB;
        return $DB->count_records('question');
    }

    /**
     * Solo se guardan las preguntas aceptadas, completas, en la categoría de ADA.
     */
    public function test_publishes_only_accepted_questions(): void {
        global $DB;

        $draftid = $this->questions_draft(3);
        $this->assertSame(0, self::count_questions(), 'Generar no guarda nada en el banco.');

        $sink = $this->redirectEvents();
        $result = publish_questions::execute((int)$this->course->id, $draftid, [0, 2]);
        $events = array_filter($sink->get_events(), static fn($e) => $e instanceof event\draft_published);

        $this->assertSame(2, $result['count']);
        $this->assertSame(['Pregunta 0', 'Pregunta 2'], $DB->get_fieldset_select('question', 'name', '1 = 1 ORDER BY name'));
        $question = $DB->get_record('question', ['name' => 'Pregunta 2']);
        $this->assertStringContainsString('x&lt;5', $question->questiontext);
        $this->assertEquals($this->teacher->id, $question->createdby);
        $this->assertSame([1.0, 0.0], array_map(
            'floatval',
            $DB->get_fieldset_select('question_answers', 'fraction', 'question = ? ORDER BY id', [$question->id])
        ));
        $this->assertSame(['ADA'], array_values(\core_tag_tag::get_item_tags_array('core_question', 'question', $question->id)));

        $category = $DB->get_record('question_categories', ['idnumber' => 'local_ada'], '*', MUST_EXIST);
        $this->assertSame($category->name, $result['categoryname']);
        $this->assertTrue(\context_course::instance($this->course->id)->is_parent_of(
            \context::instance_by_id($category->contextid),
            true
        ));
        $this->assertStringContainsString('/question/edit.php', $result['url']);
        $this->assertCount(1, $events);

        $draft = $DB->get_record('local_ada_drafts', ['id' => $draftid]);
        $this->assertEquals([draft::STATUS_PUBLISHED, 2, $category->contextid], [
            $draft->status, $draft->publishedcount, $draft->targetcontextid,
        ]);
    }

    /**
     * Publicar varias veces en el mismo curso reutiliza el banco y la categoría.
     */
    public function test_reuses_bank_and_category(): void {
        global $DB;

        publish_questions::execute((int)$this->course->id, $this->questions_draft(1), [0]);
        $modules = $DB->count_records('course_modules');
        publish_questions::execute((int)$this->course->id, $this->questions_draft(1), [0]);

        $this->assertSame(2, self::count_questions());
        $this->assertSame(1, $DB->count_records('question_categories', ['idnumber' => 'local_ada']));
        $this->assertSame($modules, $DB->count_records('course_modules'));
    }

    /**
     * Un segundo clic no duplica las preguntas.
     */
    public function test_same_draft_is_published_once(): void {
        $draftid = $this->questions_draft(2);
        publish_questions::execute((int)$this->course->id, $draftid, [0, 1]);

        try {
            publish_questions::execute((int)$this->course->id, $draftid, [0, 1]);
            $this->fail('Se esperaba un error.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_draft_published', $e->errorcode);
        }
        $this->assertSame(2, self::count_questions());
    }

    /**
     * Si Moodle rechaza una pregunta no se guarda ninguna y se puede reintentar sin ella.
     */
    public function test_rejected_question_saves_nothing(): void {
        // La prueba revierte una transacción real.
        $this->preventResetByRollback();
        $draftid = $this->questions_draft(3, 1);
        try {
            publish_questions::execute((int)$this->course->id, $draftid, [0, 1, 2]);
            $this->fail('Se esperaba un error.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_publish_failed', $e->errorcode);
        }
        $this->assertDebuggingCalled();
        $this->assertSame(0, self::count_questions());

        $this->assertSame(2, publish_questions::execute((int)$this->course->id, $draftid, [0, 2])['count']);
    }

    /**
     * Solo quien generó el borrador puede publicarlo.
     */
    public function test_other_teacher_cannot_publish(): void {
        $draftid = $this->questions_draft(1);
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));

        try {
            publish_questions::execute((int)$this->course->id, $draftid, [0]);
            $this->fail('Se esperaba un error.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_draft_notfound', $e->errorcode);
        }
        $this->assertSame(0, self::count_questions());
    }

    /**
     * Situaciones en las que ADA no debe guardar nada.
     *
     * @return array
     */
    public static function blocked_provider(): array {
        return [
            'publicación deshabilitada' => ['disabled', 'error_publish_disabled'],
            'curso fuera de las categorías autorizadas' => ['category', 'error_category_restricted'],
            'docente sin permiso para agregar preguntas' => ['capability', 'nopermissions'],
            'ninguna pregunta elegida' => ['empty', 'error_nothing_selected'],
            'posición inexistente' => ['range', 'invalidparameter'],
        ];
    }

    /**
     * ADA no guarda nada si falta cualquiera de las condiciones.
     *
     * @dataProvider blocked_provider
     * @param string $case
     * @param string $errorcode
     */
    public function test_blocked(string $case, string $errorcode): void {
        global $DB;

        $draftid = $this->questions_draft(1);
        $indexes = ['empty' => [], 'range' => [5]][$case] ?? [0];
        if ($case === 'disabled') {
            set_config('enablepublish', 0, 'local_ada');
        } else if ($case === 'category') {
            set_config('allowedcategories', '', 'local_ada');
        } else if ($case === 'capability') {
            $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
            assign_capability('moodle/question:add', CAP_PROHIBIT, $role, \context_system::instance(), true);
        }

        try {
            publish_questions::execute((int)$this->course->id, $draftid, $indexes);
            $this->fail('Se esperaba un error.');
        } catch (\moodle_exception $e) {
            $this->assertSame($errorcode, $e->errorcode);
        }
        $this->assertSame(0, self::count_questions());
        $this->assertEquals(draft::STATUS_PENDING, $DB->get_field('local_ada_drafts', 'status', ['id' => $draftid]));
    }

    /**
     * La rúbrica queda activa en la Tarea, con sus criterios, niveles y puntajes.
     */
    public function test_publishes_rubric(): void {
        global $CFG;
        require_once($CFG->dirroot . '/grade/grading/lib.php');

        [$assign, $draftid] = $this->rubric_draft();
        $context = \context_module::instance($assign->cmid);
        $result = publish_rubric::execute((int)$this->course->id, $draftid);

        $manager = get_grading_manager($context, 'mod_assign', 'submissions');
        $this->assertSame('rubric', $manager->get_active_method());
        $controller = $manager->get_controller('rubric');
        $this->assertTrue($controller->is_form_available());
        $this->assertEquals(['minscore' => 0, 'maxscore' => 20], $controller->get_min_max_score());

        $criteria = array_values($controller->get_definition()->rubric_criteria);
        $this->assertSame(
            ['Claridad del problema', 'Método', 'Fuentes'],
            array_column($criteria, 'description')
        );
        $levels = array_values($criteria[0]['levels']);
        $this->assertEquals([0, 3.75, 7.5], array_column($levels, 'score'));
        $this->assertSame('Aceptable: Cumple si n< 5', $levels[1]['definition']);
        $this->assertStringNotContainsString('<b>', $levels[0]['definition']);
        $this->assertStringContainsString('/grade/grading/manage.php', $result['url']);
    }

    /**
     * ADA nunca reemplaza una rúbrica existente.
     */
    public function test_existing_rubric_is_kept(): void {
        global $DB;

        [$assign, $first] = $this->rubric_draft();
        $second = draft::create(
            draft::TYPE_RUBRIC,
            (int)$this->course->id,
            $DB->get_field('local_ada_drafts', 'content', ['id' => $first]),
            3,
            [],
            (int)\context_module::instance($assign->cmid)->id
        );
        $this->assertFalse(list_assignments::execute((int)$this->course->id)[0]['hasform']);
        publish_rubric::execute((int)$this->course->id, $first);
        $this->assertTrue(list_assignments::execute((int)$this->course->id)[0]['hasform']);

        try {
            publish_rubric::execute((int)$this->course->id, $second);
            $this->fail('Se esperaba un error.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_rubric_exists', $e->errorcode);
        }
        $this->assertSame(1, $DB->count_records('grading_definitions'));
    }

    /**
     * Si la Tarea se borró después de generar la rúbrica, se avisa sin error técnico.
     */
    public function test_rubric_for_deleted_assignment(): void {
        [$assign, $draftid] = $this->rubric_draft();
        course_delete_module($assign->cmid);

        try {
            publish_rubric::execute((int)$this->course->id, $draftid);
            $this->fail('Se esperaba un error.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_assignment_notfound', $e->errorcode);
        }
    }

    /**
     * Los borradores se borran con los datos personales del docente.
     */
    public function test_privacy(): void {
        global $DB;

        $this->questions_draft(1);
        $contexts = privacy\provider::get_contexts_for_userid((int)$this->teacher->id);
        $this->assertEquals([\context_course::instance($this->course->id)->id], $contexts->get_contextids());

        privacy\provider::delete_data_for_user(new \core_privacy\local\request\approved_contextlist(
            $this->teacher,
            'local_ada',
            $contexts->get_contextids()
        ));
        $this->assertSame(0, $DB->count_records('local_ada_drafts'));
    }
}
