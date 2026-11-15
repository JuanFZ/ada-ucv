<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * English language strings for local_ada.
 *
 * @package    local_ada
 * @copyright  2026 Juan Luis Fernandez Abreu (UCV)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['pluginname'] = 'ADA Assistant';
$string['ada:use'] = 'Use ADA teaching assistant';
$string['settings_middlewareurl'] = 'Middleware URL';
$string['settings_middlewareurl_desc'] = 'Base URL of the external ADA Middleware (e.g. http://host.docker.internal:8000).';
$string['settings_servicetoken'] = 'Service token';
$string['settings_servicetoken_desc'] = 'Shared secret token (X-ADA-Token) configured in the Middleware .env file.';
$string['settings_timeout'] = 'Timeout (seconds)';
$string['settings_timeout_desc'] = 'Maximum wait time for Middleware responses. Must be greater than the Middleware ADA_TOTAL_BUDGET_SECONDS (recommended: 45 with a budget of 40).';
$string['settings_allowedcategories'] = 'Allowed categories (IDs)';
$string['settings_allowedcategories_desc'] = 'Comma-separated list of course category IDs where ADA is enabled (includes subcategories). If empty, ADA is disabled in every course.';
$string['error_category_restricted'] = 'ADA is only enabled in authorized course categories.';
$string['workspace_title'] = 'ADA — Teaching Assistant';
$string['workspace_subtitle'] = 'Generate multiple-choice questions in Moodle XML format for manual review and import.';
$string['field_topic'] = 'Topic or base content';
$string['field_topic_placeholder'] = 'E.g.: Time complexity (Big-O) and binary search trees...';
$string['field_count'] = 'Number of questions';
$string['field_difficulty'] = 'Difficulty';
$string['difficulty_basic'] = 'Basic';
$string['difficulty_intermediate'] = 'Intermediate';
$string['difficulty_advanced'] = 'Advanced';
$string['field_provider'] = 'AI Provider';
$string['field_format'] = 'Export format';
$string['provider_auto'] = 'Automatic (Primary + Fallback)';
$string['btn_generate'] = 'Generate questions';
$string['btn_download_xml'] = 'Download Moodle XML';
$string['generating'] = 'Generating and validating questions...';
$string['preview_title'] = 'Preview before importing';
$string['error_middleware_unconfigured'] = 'ADA Middleware URL or token is not configured in site administration.';
$string['error_middleware_http'] = 'Error communicating with ADA Middleware (HTTP {$a}).';
$string['error_middleware_auth'] = 'The assistant is not authorized. Please contact the Campus administrator.';
$string['error_middleware_validation'] = 'Could not generate a valid set of questions for that topic. Please try being more specific.';
$string['error_middleware_unavailable'] = 'The assistant is temporarily unavailable. Please try again in a few moments.';
$string['error_question_length'] = 'Your question must be between 3 and {$a} characters long.';
$string['error_topic_length'] = 'The topic cannot be empty or longer than {$a} characters.';

