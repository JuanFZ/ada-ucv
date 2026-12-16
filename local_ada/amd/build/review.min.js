/**
 * Revisión de lo generado por ADA y publicación en Moodle con confirmación del docente.
 *
 * Todo el contenido del modelo se inserta con textContent, nunca como HTML.
 *
 * @module     local_ada/review
 * @copyright  2026 Juan Luis Fernandez Abreu (UCV)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define(['core/ajax'], function(Ajax) {
    'use strict';

    /**
     * Crea un elemento con clase y texto opcionales.
     *
     * @param {String} tag
     * @param {String} className
     * @param {String} [text]
     * @return {HTMLElement}
     */
    function create(tag, className, text) {
        var node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text !== undefined) {
            node.textContent = text;
        }
        return node;
    }

    /**
     * Llama a una función de local_ada y devuelve una promesa nativa.
     *
     * @param {String} methodname
     * @param {Object} args
     * @return {Promise}
     */
    function call(methodname, args) {
        return Promise.resolve(Ajax.call([{methodname: methodname, args: args}])[0]);
    }

    function countLabel(count, one, many) {
        return count + ' ' + (count === 1 ? one : many);
    }

    function formatScore(score) {
        return String(score).replace('.', ',');
    }

    /**
     * Muestra las preguntas completas. Si se pueden publicar, cada una lleva una casilla para excluirla.
     *
     * @param {HTMLElement} container
     * @param {Array} questions
     * @param {Boolean} selectable
     * @return {HTMLInputElement[]} Casillas, en el mismo orden que las preguntas.
     */
    function renderQuestions(container, questions, selectable) {
        var boxes = [];
        questions.forEach(function(q, idx) {
            var item = create('div', 'ada-item');

            var title = create(selectable ? 'label' : 'div', 'ada-item-title');
            if (selectable) {
                var box = create('input', 'form-check-input');
                box.type = 'checkbox';
                box.checked = true;
                title.appendChild(box);
                boxes.push(box);
            }
            title.appendChild(create('span', '', (idx + 1) + '. ' + q.name));
            item.appendChild(title);
            item.appendChild(create('div', 'ada-item-text', q.question_text));

            var list = create('ol', 'ada-options');
            var notes = create('details', 'ada-notes');
            notes.appendChild(create('summary', '', 'Ver retroalimentación'));
            (q.options || []).forEach(function(opt, pos) {
                var correct = opt.fraction === 100;
                var row = create('li', correct ? 'ada-correct' : '', opt.text);
                if (correct) {
                    row.appendChild(create('span', 'ada-badge', 'Correcta'));
                }
                list.appendChild(row);
                if (opt.feedback) {
                    notes.appendChild(create('div', '', String.fromCharCode(97 + pos) + ') ' + opt.feedback));
                }
            });
            item.appendChild(list);
            if (q.general_feedback) {
                notes.appendChild(create('div', '', q.general_feedback));
            }
            if (notes.children.length > 1) {
                item.appendChild(notes);
            }
            container.appendChild(item);
        });
        return boxes;
    }

    /**
     * Muestra la rúbrica por criterios, de mayor a menor nivel.
     *
     * @param {HTMLElement} container
     * @param {Object} rubric
     */
    function renderRubric(container, rubric) {
        container.appendChild(create('div', 'ada-item-title',
            rubric.title + ' (' + formatScore(rubric.max_score) + ' puntos)'));
        rubric.criteria.forEach(function(criterion) {
            var item = create('div', 'ada-item');
            item.appendChild(create('div', 'ada-item-title',
                criterion.description + ' · ' + formatScore(criterion.max_score) + ' pts'));
            var list = create('dl', 'ada-levels');
            criterion.levels.slice().reverse().forEach(function(level) {
                list.appendChild(create('dt', '', level.label + ' (' + formatScore(level.score) + ')'));
                list.appendChild(create('dd', '', level.definition));
            });
            item.appendChild(list);
            container.appendChild(item);
        });
    }

    /**
     * Botón «Publicar en Moodle» con confirmación en el mismo lugar.
     * Nada se guarda en Moodle hasta que el docente pulsa «Sí, publicar».
     *
     * @param {HTMLElement} container
     * @param {Object} options
     * @param {Object} [options.published] Resultado anterior {text, url, linktext}, si ya se publicó.
     * @param {Function} options.describe Devuelve qué se va a guardar y dónde, o '' si no hay nada elegido.
     * @param {Function} options.run Guarda en Moodle; devuelve una promesa con {text, url, linktext}.
     * @param {Function} options.onPublished Recibe el resultado para recordarlo.
     * @param {Function} [options.onBusy] Recibe true mientras se publica y false si falla.
     * @return {Object} Con update(), para refrescar el botón cuando cambia la selección.
     */
    function renderPublish(container, options) {
        var zone = create('div', 'ada-publish');
        zone.setAttribute('aria-live', 'polite');
        container.appendChild(zone);

        var publishBtn = create('button', 'btn ada-btn-amber btn-sm', 'Publicar en Moodle');
        publishBtn.type = 'button';

        var setBusy = function(busy) {
            if (options.onBusy) {
                options.onBusy(busy);
            }
        };

        var showDone = function(result) {
            zone.textContent = '';
            zone.classList.add('ada-published');
            zone.appendChild(create('div', '', '✓ ' + result.text));
            var link = create('a', '', result.linktext);
            link.href = result.url;
            zone.appendChild(link);
        };

        var showStart = function(errortext) {
            zone.textContent = '';
            if (errortext) {
                zone.appendChild(create('div', 'text-danger mb-1', errortext));
            }
            zone.appendChild(create('div', 'ada-caution',
                'Revisa el contenido antes de publicar: la IA puede equivocarse.'));
            zone.appendChild(publishBtn);
            publishBtn.disabled = !options.describe();
        };

        var showConfirm = function() {
            zone.textContent = '';
            zone.appendChild(create('div', 'mb-2', options.describe()));
            var yes = create('button', 'btn ada-btn-amber btn-sm me-2', 'Sí, publicar');
            var no = create('button', 'btn btn-outline-secondary btn-sm', 'Seguir revisando');
            yes.type = 'button';
            no.type = 'button';
            zone.appendChild(yes);
            zone.appendChild(no);
            yes.focus();
            no.addEventListener('click', function() {
                showStart();
                publishBtn.focus();
            });
            yes.addEventListener('click', function() {
                yes.disabled = true;
                no.disabled = true;
                yes.textContent = 'Publicando...';
                setBusy(true);
                options.run().then(function(result) {
                    showDone(result);
                    options.onPublished(result);
                }).catch(function(err) {
                    setBusy(false);
                    showStart((err && err.message) ? err.message : 'No se pudo publicar. Inténtalo de nuevo.');
                });
            });
        };

        publishBtn.addEventListener('click', showConfirm);

        if (options.published) {
            showDone(options.published);
        } else {
            showStart();
        }

        return {
            update: function() {
                showStart();
            }
        };
    }

    return {
        call: call,

        /**
         * Preguntas para revisar y, si la administración lo permite, publicarlas.
         *
         * @param {HTMLElement} container
         * @param {Number} courseid
         * @param {Object} entry Resultado con questions, draftid y published.
         * @param {Function} onPublished
         */
        questions: function(container, courseid, entry, onPublished) {
            var canPublish = !!entry.draftid;
            var boxes = renderQuestions(container, entry.questions || [], canPublish && !entry.published);
            if (!canPublish) {
                return;
            }
            var lock = function(locked) {
                boxes.forEach(function(box) {
                    box.disabled = locked;
                });
            };
            var selected = function() {
                return boxes.reduce(function(acc, box, idx) {
                    return box.checked ? acc.concat(idx) : acc;
                }, []);
            };
            var publish = renderPublish(container, {
                published: entry.published,
                describe: function() {
                    var count = selected().length;
                    return count ? 'Se ' + (count === 1 ? 'guardará ' : 'guardarán ') +
                        countLabel(count, 'pregunta', 'preguntas') + ' en el Banco de preguntas de este curso. ' +
                        'Los estudiantes no las verán hasta que las agregues a un cuestionario.' : '';
                },
                run: function() {
                    return call('local_ada_publish_questions', {
                        courseid: courseid,
                        draftid: entry.draftid,
                        indexes: selected()
                    }).then(function(res) {
                        return {
                            text: countLabel(res.count, 'pregunta guardada', 'preguntas guardadas') +
                                ' en la categoría «' + res.categoryname + '».',
                            url: res.url,
                            linktext: 'Ver en el Banco de preguntas'
                        };
                    });
                },
                onBusy: lock,
                onPublished: function(result) {
                    entry.published = result;
                    onPublished(entry);
                }
            });
            boxes.forEach(function(box) {
                box.addEventListener('change', publish.update);
            });
        },

        /**
         * Rúbrica para revisar y, si la administración lo permite, publicarla en su Tarea.
         *
         * @param {HTMLElement} container
         * @param {Number} courseid
         * @param {Object} entry Resultado con rubric, assignmentname, draftid y published.
         * @param {Function} onPublished
         */
        rubric: function(container, courseid, entry, onPublished) {
            renderRubric(container, entry.rubric);
            if (!entry.draftid) {
                return;
            }
            renderPublish(container, {
                published: entry.published,
                describe: function() {
                    return 'La Tarea «' + entry.assignmentname + '» pasará a calificarse con esta rúbrica. ' +
                        'Podrás editarla después en Calificación avanzada.';
                },
                run: function() {
                    return call('local_ada_publish_rubric', {
                        courseid: courseid,
                        draftid: entry.draftid
                    }).then(function(res) {
                        return {
                            text: 'Rúbrica guardada en la Tarea «' + res.assignmentname + '».',
                            url: res.url,
                            linktext: 'Ver la rúbrica'
                        };
                    });
                },
                onPublished: function(result) {
                    entry.published = result;
                    onPublished(entry);
                }
            });
        }
    };
});
