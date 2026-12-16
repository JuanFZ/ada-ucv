<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

namespace local_ada\local;

/**
 * Guarda en el Banco de preguntas las preguntas que el docente aceptó.
 *
 * Usa el importador Moodle XML del propio Moodle: se guarda exactamente lo mismo que se obtendría al
 * descargar el archivo e importarlo a mano.
 *
 * @package    local_ada
 * @copyright  2026 Juan Luis Fernandez Abreu (UCV)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class question_publisher {
    /**
     * Importa las preguntas elegidas. Se guardan todas o ninguna.
     *
     * @param \stdClass $course Registro completo del curso.
     * @param string $xml Moodle XML del borrador.
     * @param int[] $indexes Posiciones (desde 0) de las preguntas aceptadas.
     * @return \stdClass Con 'category' y 'questionids'.
     * @throws \moodle_exception Si Moodle rechaza alguna pregunta.
     */
    public static function publish(\stdClass $course, string $xml, array $indexes): \stdClass {
        global $CFG, $DB;

        require_once($CFG->libdir . '/questionlib.php');
        require_once($CFG->dirroot . '/question/format.php');
        require_once($CFG->dirroot . '/question/format/xml/format.php');

        $category = question_bank_locator::get_or_create_category($course);

        $file = make_request_directory() . '/ada.xml';
        file_put_contents($file, self::select_questions($xml, $indexes));

        $format = new \qformat_xml();
        $format->setCategory($category);
        $format->setCourse($course);
        $format->setContexts([\context::instance_by_id($category->contextid)]);
        $format->setFilename($file);
        $format->setRealfilename('ada.xml');
        $format->setMatchgrades('error');
        $format->setCatfromfile(false);
        $format->setContextfromfile(false);
        $format->setStoponerror(true);
        $format->set_display_progress(false);

        $transaction = $DB->start_delegated_transaction();
        try {
            // El importador imprime sus avisos: se capturan para no romper la respuesta AJAX.
            ob_start();
            try {
                $ok = $format->importpreprocess() && $format->importprocess() && $format->importpostprocess();
            } finally {
                $output = ob_get_clean();
            }
            if (!$ok || count($format->questionids) !== count($indexes)) {
                debugging('ADA: Moodle rechazó la importación: ' . html_to_text($output), DEBUG_DEVELOPER);
                throw new \moodle_exception('error_publish_failed', 'local_ada');
            }
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            // Ante algunos errores el importador ya revirtió la transacción por su cuenta.
            if (!$transaction->is_disposed() && $DB->is_transaction_started()) {
                $transaction->rollback($e);
            }
            throw $e;
        }

        return (object)['category' => $category, 'questionids' => $format->questionids];
    }

    /**
     * Deja en el XML solo las preguntas elegidas.
     *
     * @param string $xml
     * @param int[] $indexes
     * @return string
     */
    private static function select_questions(string $xml, array $indexes): string {
        $dom = new \DOMDocument();
        if (!@$dom->loadXML($xml, LIBXML_NONET)) {
            throw new \moodle_exception('error_publish_failed', 'local_ada');
        }
        foreach (iterator_to_array($dom->getElementsByTagName('question')) as $position => $node) {
            if (!in_array($position, $indexes, true)) {
                $node->parentNode->removeChild($node);
            }
        }
        return $dom->saveXML();
    }
}
