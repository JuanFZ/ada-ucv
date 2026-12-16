define(['local_ada/review'], function(Review) {
    'use strict';

    var lastContent = '';
    var lastFilename = 'ada_preguntas.xml';
    var lastMime = 'application/xml;charset=utf-8';

    return {
        init: function(courseid) {
            var form = document.getElementById('ada-question-form');
            var btn = document.getElementById('ada-generate-btn');
            var status = document.getElementById('ada-status');
            var errorBox = document.getElementById('ada-error');
            var resultBox = document.getElementById('ada-result');
            var metaBox = document.getElementById('ada-meta');
            var downloadBtn = document.getElementById('ada-download-btn');

            if (!form) {
                return;
            }

            downloadBtn.addEventListener('click', function() {
                if (!lastContent) {
                    return;
                }
                var blob = new Blob([lastContent], {type: lastMime});
                var url = URL.createObjectURL(blob);
                var a = document.createElement('a');
                a.href = url;
                a.download = lastFilename;
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
                URL.revokeObjectURL(url);
            });

            var inFlight = false;

            form.addEventListener('submit', function(e) {
                e.preventDefault();
                if (inFlight) {
                    return;
                }
                var topic = document.getElementById('ada-topic').value.trim();
                if (!topic) {
                    return;
                }
                var exportFormat = document.getElementById('ada-format').value;

                inFlight = true;
                btn.disabled = true;
                status.classList.remove('d-none');
                errorBox.classList.add('d-none');
                resultBox.classList.add('d-none');

                Review.call('local_ada_generate_questions', {
                    courseid: courseid,
                    topic: topic,
                    count: parseInt(document.getElementById('ada-count').value, 10),
                    difficulty: document.getElementById('ada-difficulty').value,
                    provider: document.getElementById('ada-provider').value,
                    exportformat: exportFormat
                }).then(function(res) {
                    lastContent = res.exportedcontent || '';
                    lastFilename = res.filename || 'ada_preguntas.xml';
                    lastMime = exportFormat === 'gift' ? 'text/plain;charset=utf-8' : 'application/xml;charset=utf-8';
                    downloadBtn.textContent = exportFormat === 'gift' ? 'Descargar GIFT (.txt)' : 'Descargar Moodle XML';
                    var preview = document.getElementById('ada-preview-list');
                    preview.textContent = '';
                    Review.questions(preview, courseid, {
                        questions: JSON.parse(res.questionsjson || '[]'),
                        draftid: res.draftid
                    }, function() {
                        return;
                    });
                    metaBox.textContent = 'Proveedor: ' + res.providerused +
                        ' (' + res.modelused + ') · Latencia: ' + res.latencyms + ' ms';
                    resultBox.classList.remove('d-none');
                }).catch(function(err) {
                    errorBox.textContent = (err && err.message)
                        ? err.message
                        : 'El asistente no pudo responder en este momento. Inténtalo nuevamente.';
                    errorBox.classList.remove('d-none');
                }).finally(function() {
                    inFlight = false;
                    btn.disabled = false;
                    status.classList.add('d-none');
                });
            });
        }
    };
});
