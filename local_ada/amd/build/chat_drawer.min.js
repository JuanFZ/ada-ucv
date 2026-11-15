define(['core/ajax'], function(Ajax) {
    'use strict';

    var MAX_HISTORY = 20;
    var GUIDANCE_CONTEXT_TURNS = 6;
    var PLACEHOLDERS = {
        questions: 'Ej.: Árboles binarios de búsqueda (recorridos y complejidad)...',
        guidance: 'Ej.: ¿Cómo importo el archivo XML en el banco de preguntas?'
    };

    function escapeHtml(str) {
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(str || ''));
        return div.innerHTML;
    }

    function downloadFile(content, filename, mime) {
        var blob = new Blob([content], {type: mime});
        var url = URL.createObjectURL(blob);
        var a = document.createElement('a');
        a.href = url;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
    }

    function storageGet(key) {
        try {
            return sessionStorage.getItem(key);
        } catch (e) {
            return null;
        }
    }

    function storageSet(key, value) {
        try {
            sessionStorage.setItem(key, value);
        } catch (e) {
            // Ignore storage restrictions or quota errors.
        }
    }

    function loadHistory(key) {
        try {
            var raw = storageGet(key);
            return raw ? JSON.parse(raw) : [];
        } catch (e) {
            return [];
        }
    }

    function saveHistory(key, items) {
        storageSet(key, JSON.stringify(items.slice(-MAX_HISTORY)));
    }

    /**
     * Convierte el historial local en turnos de texto para dar contexto a la orientación.
     * Nunca se envían los archivos generados, solo un resumen.
     *
     * @param {Array} items
     * @return {Array}
     */
    function guidanceContext(items) {
        var turns = [];
        items.forEach(function(item) {
            if (item.role === 'user') {
                turns.push({role: 'user', text: item.text});
            } else if (item.role === 'guide') {
                turns.push({role: 'assistant', text: item.text});
            } else if (item.role === 'bot') {
                var names = (item.questions || []).map(function(q) {
                    return q.name;
                }).join('; ');
                turns.push({
                    role: 'assistant',
                    text: 'Generé ' + (item.questions || []).length + ' preguntas en ' +
                        (item.format === 'gift' ? 'formato GIFT' : 'formato Moodle XML') + ': ' + names
                });
            }
        });
        return turns.slice(-GUIDANCE_CONTEXT_TURNS);
    }

    return {
        init: function(courseid, pagetype) {
            var toggleBtn = document.getElementById('ada-chat-toggle');
            var closeBtn = document.getElementById('ada-chat-close');
            var clearBtn = document.getElementById('ada-chat-clear');
            var drawer = document.getElementById('ada-chat-drawer');
            var messages = document.getElementById('ada-chat-messages');
            var form = document.getElementById('ada-chat-form');
            var input = document.getElementById('ada-chat-input');
            var sendBtn = document.getElementById('ada-chat-send');
            var qopts = document.getElementById('ada-chat-qopts');
            var modeInputs = document.querySelectorAll('input[name="ada-chat-mode"]');

            if (!toggleBtn || !drawer || !form) {
                return;
            }

            var historyKey = 'ada_chat_history_' + courseid;
            var history = loadHistory(historyKey);
            var welcomeHtml = messages.innerHTML;
            var mode = 'questions';

            var setOpen = function(open) {
                drawer.classList.toggle('ada-open', open);
                drawer.setAttribute('aria-hidden', open ? 'false' : 'true');
                storageSet('ada_drawer_open', open ? '1' : '0');
            };

            var setMode = function(newmode) {
                mode = newmode === 'guidance' ? 'guidance' : 'questions';
                modeInputs.forEach(function(el) {
                    el.checked = (el.value === mode);
                });
                if (qopts) {
                    qopts.classList.toggle('d-none', mode === 'guidance');
                }
                input.placeholder = PLACEHOLDERS[mode];
                storageSet('ada_chat_mode', mode);
            };

            if (storageGet('ada_drawer_open') === '1') {
                setOpen(true);
            }
            setMode(storageGet('ada_chat_mode') || 'questions');

            modeInputs.forEach(function(el) {
                el.addEventListener('change', function() {
                    setMode(el.value);
                    input.focus();
                });
            });

            toggleBtn.addEventListener('click', function() {
                setOpen(!drawer.classList.contains('ada-open'));
            });
            closeBtn.addEventListener('click', function() {
                setOpen(false);
            });

            // Cerrar al hacer clic fuera del panel (excepto en el botón del búho) o con Escape.
            document.addEventListener('mousedown', function(e) {
                if (!drawer.classList.contains('ada-open')) {
                    return;
                }
                if (drawer.contains(e.target) || toggleBtn.contains(e.target)) {
                    return;
                }
                setOpen(false);
            });
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape' && drawer.classList.contains('ada-open')) {
                    setOpen(false);
                    toggleBtn.focus();
                }
            });

            var appendBubble = function(html, isUser) {
                var div = document.createElement('div');
                div.className = 'ada-msg ' + (isUser ? 'ada-msg-user' : 'ada-msg-bot');
                div.innerHTML = html;
                messages.appendChild(div);
                messages.scrollTop = messages.scrollHeight;
                return div;
            };

            // Envía una consulta de orientación como si el docente la hubiera escrito.
            var askGuidance = function(text) {
                setMode('guidance');
                input.value = text;
                form.requestSubmit();
            };

            var renderResultIntoBubble = function(bubble, entry) {
                var questions = entry.questions || [];
                var listHtml = questions.map(function(q, idx) {
                    return '<div class="mb-1"><strong>' + (idx + 1) + '.</strong> ' + escapeHtml(q.name) + '</div>';
                }).join('');

                bubble.innerHTML =
                    '<div class="mb-2">' + listHtml + '</div>' +
                    '<div class="small text-muted mb-2">' +
                        escapeHtml(entry.providerused) + ' · ' + escapeHtml(String(entry.latencyms)) + ' ms' +
                    '</div>' +
                    '<button type="button" class="btn btn-success btn-sm ada-dl-btn">' +
                        escapeHtml(entry.label) +
                    '</button>' +
                    '<div class="mt-2">' +
                        '<button type="button" class="btn btn-outline-primary btn-sm ada-chip ada-howto-btn">' +
                            '¿Cómo importo este archivo?' +
                        '</button>' +
                    '</div>';

                bubble.querySelector('.ada-dl-btn').addEventListener('click', function() {
                    downloadFile(entry.exportedcontent || '', entry.filename || 'ada_preguntas.xml', entry.mime);
                });
                bubble.querySelector('.ada-howto-btn').addEventListener('click', function() {
                    askGuidance('¿Cómo importo en el banco de preguntas el archivo ' +
                        (entry.format === 'gift' ? 'GIFT' : 'Moodle XML') + ' que acabo de descargar?');
                });
            };

            // La orientación se inserta como texto (textContent), nunca como HTML.
            var renderGuideIntoBubble = function(bubble, entry) {
                bubble.innerHTML = '';
                var body = document.createElement('div');
                body.className = 'ada-msg-guide';
                body.textContent = entry.text;
                bubble.appendChild(body);

                var addNote = function(text, cls) {
                    var note = document.createElement('div');
                    note.className = 'small mt-2 ' + cls;
                    note.textContent = text;
                    bubble.appendChild(note);
                };
                if (entry.missing && entry.missing.length) {
                    addNote('Permisos que te faltan en este curso: ' + entry.missing.join(', ') +
                        '. Contacta a la administración del Campus.', 'text-danger');
                }
                if (entry.inscope && !entry.verified) {
                    addNote('Pasos aún no verificados en esta versión de Moodle: confírmalos en pantalla.', 'text-warning-emphasis');
                }
                if (entry.titles && entry.titles.length) {
                    addNote('Fuente: ' + entry.titles.join(' · '), 'text-muted');
                }
            };

            var renderError = function(bubble, text) {
                bubble.innerHTML = '<span class="text-danger">' + escapeHtml(text) + '</span>';
            };

            history.forEach(function(item) {
                if (item.role === 'user') {
                    appendBubble(escapeHtml(item.text), true);
                } else if (item.role === 'error') {
                    renderError(appendBubble('', false), item.text);
                } else if (item.role === 'bot') {
                    renderResultIntoBubble(appendBubble('', false), item);
                } else if (item.role === 'guide') {
                    renderGuideIntoBubble(appendBubble('', false), item);
                }
            });

            if (clearBtn) {
                clearBtn.addEventListener('click', function() {
                    history = [];
                    saveHistory(historyKey, history);
                    messages.innerHTML = welcomeHtml;
                });
            }

            input.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' && !e.shiftKey) {
                    e.preventDefault();
                    form.requestSubmit();
                }
            });

            var pushHistory = function(entry) {
                history.push(entry);
                saveHistory(historyKey, history);
            };

            var generateQuestions = function(topic, loadingBubble) {
                var count = parseInt(document.getElementById('ada-chat-count').value, 10);
                var difficulty = document.getElementById('ada-chat-diff').value;
                var exportFormat = document.getElementById('ada-chat-format').value;
                var provider = document.getElementById('ada-chat-provider').value;

                return Promise.resolve(Ajax.call([{
                    methodname: 'local_ada_generate_questions',
                    args: {
                        courseid: courseid,
                        topic: topic,
                        count: count,
                        difficulty: difficulty,
                        provider: provider,
                        exportformat: exportFormat
                    }
                }])[0]).then(function(res) {
                    var entry = {
                        role: 'bot',
                        format: exportFormat,
                        questions: JSON.parse(res.questionsjson || '[]'),
                        providerused: res.providerused,
                        latencyms: res.latencyms,
                        exportedcontent: res.exportedcontent || '',
                        filename: res.filename || 'ada_preguntas.xml',
                        mime: exportFormat === 'gift' ? 'text/plain;charset=utf-8' : 'application/xml;charset=utf-8',
                        label: exportFormat === 'gift' ? 'Descargar GIFT (.txt)' : 'Descargar Moodle XML'
                    };
                    renderResultIntoBubble(loadingBubble, entry);
                    pushHistory(entry);
                });
            };

            var requestGuidance = function(question, loadingBubble, context) {
                return Promise.resolve(Ajax.call([{
                    methodname: 'local_ada_ask_guidance',
                    args: {
                        courseid: courseid,
                        question: question,
                        pagetype: pagetype || '',
                        history: context
                    }
                }])[0]).then(function(res) {
                    var entry = {
                        role: 'guide',
                        text: res.answer,
                        inscope: res.inscope,
                        verified: res.verified,
                        titles: res.tasktitles || [],
                        missing: res.missingcapabilities || []
                    };
                    renderGuideIntoBubble(loadingBubble, entry);
                    pushHistory(entry);
                });
            };

            // Evita peticiones duplicadas: requestSubmit() (Enter) dispara 'submit'
            // aunque el botón esté deshabilitado, y cada envío consume cuota del proveedor.
            var inFlight = false;

            form.addEventListener('submit', function(e) {
                e.preventDefault();
                if (inFlight) {
                    return;
                }
                var text = input.value.trim();
                if (!text) {
                    return;
                }
                inFlight = true;

                // El contexto se toma antes de añadir el mensaje actual.
                var context = guidanceContext(history);
                appendBubble(escapeHtml(text), true);
                pushHistory({role: 'user', text: text});

                input.value = '';
                sendBtn.disabled = true;

                var loadingBubble = appendBubble(
                    mode === 'guidance' ? '<em>Buscando la orientación...</em>' : '<em>Generando y validando preguntas...</em>',
                    false
                );

                var request = mode === 'guidance'
                    ? requestGuidance(text, loadingBubble, context)
                    : generateQuestions(text, loadingBubble);

                request.catch(function(err) {
                    var msg = (err && err.message) ? err.message : 'El asistente no pudo responder en este momento.';
                    renderError(loadingBubble, msg);
                    pushHistory({role: 'error', text: msg});
                }).finally(function() {
                    inFlight = false;
                    sendBtn.disabled = false;
                    messages.scrollTop = messages.scrollHeight;
                });
            });
        }
    };
});
