<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

namespace local_ada\local;

/**
 * Borrador generado por ADA que el docente revisa antes de publicarlo.
 *
 * El contenido se guarda en el servidor al generarlo: al publicar, el navegador solo envía el
 * identificador, de modo que nadie puede hacer pasar por ADA un contenido distinto del validado.
 *
 * @package    local_ada
 * @copyright  2026 Juan Luis Fernandez Abreu (UCV)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class draft {
    /** @var string Preguntas en Moodle XML. */
    public const TYPE_QUESTIONS = 'questions';

    /** @var string Rúbrica en JSON. */
    public const TYPE_RUBRIC = 'rubric';

    /** @var int El docente todavía no lo ha publicado. */
    public const STATUS_PENDING = 0;

    /** @var int Ya está guardado en Moodle. */
    public const STATUS_PUBLISHED = 1;

    /** @var string Tabla de borradores. */
    private const TABLE = 'local_ada_drafts';

    /**
     * Guarda un resultado del Middleware como borrador del usuario actual.
     *
     * @param string $type Una de las constantes TYPE_*.
     * @param int $courseid
     * @param string $content Contenido ya validado por el Middleware.
     * @param int $itemcount Preguntas o criterios que contiene.
     * @param array $result Respuesta del Middleware (proveedor, modelo y latencia).
     * @param int|null $targetcontextid Destino, si ya se conoce (la Tarea de una rúbrica).
     * @return int Id del borrador.
     */
    public static function create(
        string $type,
        int $courseid,
        string $content,
        int $itemcount,
        array $result,
        ?int $targetcontextid = null
    ): int {
        global $DB, $USER;

        return $DB->insert_record(self::TABLE, (object)[
            'courseid' => $courseid,
            'userid' => $USER->id,
            'type' => $type,
            'content' => $content,
            'itemcount' => $itemcount,
            'provider' => \core_text::substr((string)($result['provider_used'] ?? ''), 0, 50),
            'model' => \core_text::substr((string)($result['model_used'] ?? ''), 0, 100),
            'latencyms' => (int)($result['latency_ms'] ?? 0),
            'status' => self::STATUS_PENDING,
            'publishedcount' => 0,
            'targetcontextid' => $targetcontextid,
            'timecreated' => time(),
        ]);
    }

    /**
     * Publica una sola vez un borrador pendiente del usuario actual.
     *
     * El bloqueo evita duplicados si el docente pulsa dos veces o tiene dos pestañas abiertas.
     *
     * @param int $id
     * @param string $type
     * @param int $courseid
     * @param callable $publish Recibe el borrador, lo guarda en Moodle y devuelve [id del contexto de destino, elementos guardados].
     * @throws \moodle_exception Si no existe, no es suyo, ya se publicó o se está publicando.
     */
    public static function publish_once(int $id, string $type, int $courseid, callable $publish): void {
        global $DB, $USER;

        $lock = \core\lock\lock_config::get_lock_factory('local_ada_publish')->get_lock((string)$id, 0);
        if (!$lock) {
            throw new \moodle_exception('error_publish_inprogress', 'local_ada');
        }

        try {
            $draft = $DB->get_record(self::TABLE, [
                'id' => $id,
                'type' => $type,
                'courseid' => $courseid,
                'userid' => $USER->id,
            ]);
            if (!$draft) {
                throw new \moodle_exception('error_draft_notfound', 'local_ada');
            }
            if ((int)$draft->status === self::STATUS_PUBLISHED) {
                throw new \moodle_exception('error_draft_published', 'local_ada');
            }

            [$contextid, $count] = $publish($draft);

            $DB->update_record(self::TABLE, (object)[
                'id' => $draft->id,
                'status' => self::STATUS_PUBLISHED,
                'publishedcount' => $count,
                'targetcontextid' => $contextid,
                'timepublished' => time(),
            ]);

            \local_ada\event\draft_published::create([
                'context' => \context_course::instance($courseid),
                'objectid' => $draft->id,
                'other' => ['type' => $type, 'count' => $count, 'targetcontextid' => $contextid],
            ])->trigger();
        } finally {
            $lock->release();
        }
    }
}
