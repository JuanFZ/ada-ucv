<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

namespace local_ada\hook\output;

defined('MOODLE_INTERNAL') || die();

/**
 * Injects the floating ADA interactive chat drawer in authorized course pages.
 *
 * @package    local_ada
 * @copyright  2026 Juan Luis Fernandez Abreu (UCV)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class before_footer_html_generation {
    /**
     * Hook callback executed before footer HTML is rendered.
     *
     * @param \core\hook\output\before_footer_html_generation $hook
     */
    public static function callback(\core\hook\output\before_footer_html_generation $hook): void {
        global $OUTPUT, $PAGE;

        if (!isloggedin() || isguestuser()) {
            return;
        }

        if ($PAGE->pagelayout === 'embedded' || $PAGE->pagelayout === 'maintenance') {
            return;
        }

        $coursecontext = $PAGE->context->get_course_context(false);
        if (!$coursecontext || $coursecontext->instanceid == SITEID) {
            return;
        }

        $courseid = (int)$coursecontext->instanceid;
        if (!\local_ada\access_helper::can_use_in_course($courseid)) {
            return;
        }

        if (strpos($PAGE->url->get_path(), '/local/ada/index.php') !== false) {
            return;
        }

        // El tipo de página permite orientar según dónde está el docente (p. ej. 'mod-quiz-edit').
        $PAGE->requires->js_call_amd('local_ada/chat_drawer', 'init', [
            $courseid,
            (string)$PAGE->pagetype,
            $PAGE->cm ? (int)$PAGE->cm->id : 0,
        ]);

        $html = $OUTPUT->render_from_template('local_ada/chat_drawer', [
            'courseid' => $courseid,
            'fullworkspaceurl' => (new \moodle_url('/local/ada/index.php', ['courseid' => $courseid]))->out(false),
            'avatarurl' => $OUTPUT->image_url('ada_avatar', 'local_ada')->out(false),
            'canpublish' => \local_ada\access_helper::publishing_enabled(),
        ]);
        $hook->add_html($html);
    }
}

