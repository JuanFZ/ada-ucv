<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Spanish language strings for local_ada.
 *
 * @package    local_ada
 * @copyright  2026 Juan Luis Fernandez Abreu (UCV)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['pluginname'] = 'Asistente ADA';
$string['ada:use'] = 'Usar el asistente docente ADA';
$string['settings_middlewareurl'] = 'URL del Middleware';
$string['settings_middlewareurl_desc'] = 'URL base del Middleware externo de ADA (ej. http://host.docker.internal:8000).';
$string['settings_servicetoken'] = 'Token de servicio';
$string['settings_servicetoken_desc'] = 'Secreto compartido (X-ADA-Token) configurado en el archivo .env del Middleware.';
$string['settings_timeout'] = 'Tiempo de espera (segundos)';
$string['settings_timeout_desc'] = 'Tiempo máximo de espera para las respuestas del Middleware. Debe ser mayor que ADA_TOTAL_BUDGET_SECONDS del Middleware (recomendado: 45 con un presupuesto de 40).';
$string['settings_allowedcategories'] = 'Categorías autorizadas (IDs)';
$string['settings_allowedcategories_desc'] = 'Lista de IDs de categorías separadas por coma donde ADA está habilitado (incluye subcategorías). Si se deja vacío, ADA queda deshabilitado en todos los cursos.';
$string['error_category_restricted'] = 'ADA solo está habilitado en categorías autorizadas (ej. Facultad de Ciencias).';
$string['workspace_title'] = 'ADA — Asistente Docente';
$string['workspace_subtitle'] = 'Genera preguntas de opción múltiple, revísalas y llévalas al Banco de preguntas.';
$string['field_topic'] = 'Tema o contenido base';
$string['field_topic_placeholder'] = 'Ej.: Complejidad algorítmica (notación Big-O) y árboles binarios de búsqueda...';
$string['field_count'] = 'Cantidad de preguntas';
$string['field_difficulty'] = 'Nivel de dificultad';
$string['difficulty_basic'] = 'Básico';
$string['difficulty_intermediate'] = 'Intermedio';
$string['difficulty_advanced'] = 'Avanzado';
$string['field_provider'] = 'Proveedor de IA';
$string['field_format'] = 'Formato de exportación';
$string['provider_auto'] = 'Automático (Primario + Fallback)';
$string['btn_generate'] = 'Generar preguntas';
$string['btn_download_xml'] = 'Descargar Moodle XML';
$string['generating'] = 'Generando y validando preguntas...';
$string['preview_title'] = 'Revisa el resultado';
$string['error_middleware_unconfigured'] = 'La URL o el token del Middleware de ADA no están configurados en la administración del sitio.';
$string['error_middleware_http'] = 'Error al comunicarse con el Middleware de ADA (HTTP {$a}).';
$string['error_middleware_auth'] = 'El asistente no tiene autorización válida. Contacta al administrador del Campus.';
$string['error_middleware_validation'] = 'No se pudo generar un conjunto válido de preguntas con ese tema. Intenta ser más específico.';
$string['error_middleware_unavailable'] = 'El asistente no está disponible en este momento. Inténtalo nuevamente en unos segundos.';
$string['error_question_length'] = 'La consulta debe tener entre 3 y {$a} caracteres.';
$string['error_topic_length'] = 'El tema no puede estar vacío ni superar {$a} caracteres.';
$string['settings_enablepublish'] = 'Permitir publicar en Moodle';
$string['settings_enablepublish_desc'] = 'Si se activa, el docente puede guardar en Moodle, con un botón y una confirmación, las preguntas y rúbricas que genera ADA. ADA usa siempre los permisos del propio docente. Si se desactiva, ADA solo genera archivos y orientación.';
$string['questioncategory'] = 'Preguntas de ADA';
$string['questioncategory_desc'] = 'Preguntas generadas con IA por el Asistente ADA, revisadas y publicadas por el docente.';
$string['event_draft_published'] = 'Resultado de ADA publicado en Moodle';
$string['error_publish_disabled'] = 'La administración no ha habilitado que ADA publique en Moodle. Puedes descargar el archivo e importarlo.';
$string['error_publish_failed'] = 'Moodle rechazó el contenido y no se guardó nada. Genera el resultado de nuevo.';
$string['error_publish_inprogress'] = 'Este resultado ya se está publicando. Espera unos segundos.';
$string['error_draft_notfound'] = 'No se encontró el resultado que intentas publicar. Genéralo de nuevo.';
$string['error_draft_published'] = 'Este resultado ya se publicó: no se guardó de nuevo para evitar duplicados.';
$string['error_nothing_selected'] = 'Elige al menos una pregunta para publicar.';
$string['error_assignment_notfound'] = 'No se encontró la Tarea en este curso.';
$string['error_rubric_exists'] = 'Esa Tarea ya tiene una rúbrica o guía de evaluación. ADA no la reemplaza: elige otra Tarea o edítala en Calificación avanzada.';
$string['privacy:metadata:local_ada_drafts'] = 'Preguntas y rúbricas generadas por ADA que el docente revisa y puede publicar en Moodle.';
$string['privacy:metadata:local_ada_drafts:userid'] = 'Docente que generó el contenido.';
$string['privacy:metadata:local_ada_drafts:courseid'] = 'Curso para el que se generó.';
$string['privacy:metadata:local_ada_drafts:content'] = 'Contenido generado.';
$string['privacy:metadata:local_ada_drafts:timecreated'] = 'Cuándo se generó.';
$string['privacy:metadata:local_ada_drafts:timepublished'] = 'Cuándo se publicó, si se publicó.';
$string['privacy:metadata:middleware'] = 'Para generar contenido, ADA envía al Middleware y a un servicio externo de IA lo que escribe el docente. No envía su nombre, correo ni identificador.';
$string['privacy:metadata:middleware:text'] = 'Tema, indicaciones o pregunta escritos por el docente, con los turnos recientes de la conversación.';
$string['privacy:metadata:middleware:course'] = 'Nombre corto del curso y, en las rúbricas, nombre de la Tarea.';
