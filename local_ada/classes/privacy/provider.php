<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

namespace local_ada\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy API: los borradores de ADA son datos del docente dentro de cada curso.
 *
 * @package    local_ada
 * @copyright  2026 Juan Luis Fernandez Abreu (UCV)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describes the stored and transmitted data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_ada_drafts', [
            'userid' => 'privacy:metadata:local_ada_drafts:userid',
            'courseid' => 'privacy:metadata:local_ada_drafts:courseid',
            'content' => 'privacy:metadata:local_ada_drafts:content',
            'timecreated' => 'privacy:metadata:local_ada_drafts:timecreated',
            'timepublished' => 'privacy:metadata:local_ada_drafts:timepublished',
        ], 'privacy:metadata:local_ada_drafts');

        $collection->add_external_location_link('middleware', [
            'text' => 'privacy:metadata:middleware:text',
            'course' => 'privacy:metadata:middleware:course',
        ], 'privacy:metadata:middleware');

        return $collection;
    }

    /**
     * Courses where the user has drafts.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $contextlist->add_from_sql(
            "SELECT ctx.id
               FROM {context} ctx
               JOIN {local_ada_drafts} d ON d.courseid = ctx.instanceid
              WHERE ctx.contextlevel = :level AND d.userid = :userid",
            ['level' => CONTEXT_COURSE, 'userid' => $userid]
        );
        return $contextlist;
    }

    /**
     * Users with drafts in a course.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if ($context instanceof \context_course) {
            $userlist->add_from_sql(
                'userid',
                'SELECT userid FROM {local_ada_drafts} WHERE courseid = :courseid',
                ['courseid' => $context->instanceid]
            );
        }
    }

    /**
     * Exports the drafts of the user.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;

        foreach (self::course_ids($contextlist) as $contextid => $courseid) {
            $drafts = $DB->get_records('local_ada_drafts', [
                'courseid' => $courseid,
                'userid' => $contextlist->get_user()->id,
            ], 'id');
            $data = array_map(static fn($draft) => (object)[
                'type' => $draft->type,
                'content' => $draft->content,
                'timecreated' => transform::datetime($draft->timecreated),
                'timepublished' => $draft->timepublished ? transform::datetime($draft->timepublished) : null,
            ], array_values($drafts));
            if ($data) {
                writer::with_context(\context::instance_by_id($contextid))->export_data(
                    [get_string('pluginname', 'local_ada')],
                    (object)['drafts' => $data]
                );
            }
        }
    }

    /**
     * Deletes every draft in a course.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;

        if ($context instanceof \context_course) {
            $DB->delete_records('local_ada_drafts', ['courseid' => $context->instanceid]);
        }
    }

    /**
     * Deletes the drafts of one user.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;

        foreach (self::course_ids($contextlist) as $courseid) {
            $DB->delete_records('local_ada_drafts', [
                'courseid' => $courseid,
                'userid' => $contextlist->get_user()->id,
            ]);
        }
    }

    /**
     * Deletes the drafts of several users in a course.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;

        $context = $userlist->get_context();
        $userids = $userlist->get_userids();
        if (!$context instanceof \context_course || !$userids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $DB->delete_records_select(
            'local_ada_drafts',
            "courseid = :courseid AND userid $insql",
            $params + ['courseid' => $context->instanceid]
        );
    }

    /**
     * Course ids of the approved course contexts, keyed by context id.
     *
     * @param approved_contextlist $contextlist
     * @return int[]
     */
    private static function course_ids(approved_contextlist $contextlist): array {
        $ids = [];
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_course) {
                $ids[$context->id] = $context->instanceid;
            }
        }
        return $ids;
    }
}
