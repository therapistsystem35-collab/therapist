(function () {
    function initEditTemplatePage() {
        var backdrop = document.getElementById('question-selector-backdrop');
        var questionsList = document.getElementById('questions-builder-list');

        if (!backdrop || !questionsList) {
            return;
        }

        if (questionsList.dataset.editTemplateBound === '1') {
            return;
        }

        questionsList.dataset.editTemplateBound = '1';

        document.querySelectorAll('[data-nav-url]').forEach(function (button) {
            button.addEventListener('click', function () {
                var url = button.dataset.navUrl;

                if (url) {
                    window.location = url;
                }
            });
        });

        var openers = [
            document.getElementById('open-question-selector'),
            document.getElementById('open-question-selector-sidebar'),
        ].filter(Boolean);
        var closeButton = document.getElementById('close-question-selector');
        var questionTypeButtons = document.querySelectorAll('.question-type-btn');
        var summaryTotal = document.getElementById('summary-total-questions');
        var summaryRequired = document.getElementById('summary-required-questions');

        var typeLabels = {
            short_text: 'Short Text',
            paragraph: 'Paragraph',
            email: 'Email',
            multiple_choice: 'Multiple Choice',
            checkbox: 'Checkbox',
            dropdown: 'Dropdown Select',
            pain_scale: 'Pain Scale (1-10)',
            date: 'Date',
            file_upload: 'File Upload',
        };

        var typeBadgeClasses = {
            short_text: 'text',
            paragraph: 'text',
            email: 'text',
            multiple_choice: '',
            checkbox: '',
            dropdown: '',
            pain_scale: 'special',
            date: 'special',
            file_upload: 'special',
        };

        var typePlaceholders = {
            short_text: 'Enter a short response.',
            paragraph: 'Open-ended description of pain, stiffness, swelling, or other symptoms.',
            email: 'Collect the best contact email.',
            multiple_choice: 'Choose one option from the list below.',
            checkbox: 'Allow selecting multiple options.',
            dropdown: 'Choose one option from the dropdown.',
            pain_scale: 'Scale from 1 (no pain) to 10 (worst possible pain).',
            date: 'Select a relevant date.',
            file_upload: 'Allow attaching supporting files.',
        };

        var questions = [
            {
                id: 1,
                type: 'multiple_choice',
                title: 'Where is your pain located?',
                required: true,
                options: ['Shoulder', 'Back', 'Knee'],
            },
            {
                id: 2,
                type: 'pain_scale',
                title: 'Rate your pain level.',
                required: true,
                options: [],
            },
            {
                id: 3,
                type: 'paragraph',
                title: 'Describe your symptoms.',
                required: false,
                options: [],
            },
        ];

        var activeQuestionId = null;
        var nextQuestionId = 4;
        var justAddedQuestionId = null;

        function openSelector() {
            backdrop.hidden = false;
        }

        function closeSelector() {
            backdrop.hidden = true;
        }

        openers.forEach(function (button) {
            button.addEventListener('click', openSelector);
        });

        if (closeButton) {
            closeButton.addEventListener('click', closeSelector);
        }

        backdrop.addEventListener('click', function (event) {
            if (event.target === backdrop) {
                closeSelector();
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closeSelector();
            }
        });

        function escapeHtml(value) {
            return String(value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function createQuestion(type) {
            return {
                id: nextQuestionId++,
                type: type,
                title: '',
                required: false,
                options: ['multiple_choice', 'checkbox', 'dropdown'].includes(type)
                    ? ['Option 1', 'Option 2']
                    : [],
            };
        }

        function getQuestionLabel(question) {
            return typeLabels[question.type] || 'Question';
        }

        function getQuestionBadgeClass(question) {
            return typeBadgeClasses[question.type] || '';
        }

        function getQuestionDescription(question) {
            return typePlaceholders[question.type] || 'Add question details.';
        }

        function isChoiceType(question) {
            return ['multiple_choice', 'checkbox', 'dropdown'].includes(question.type);
        }

        function renderQuestionCard(question, index) {
            var isActive = activeQuestionId === question.id;
            var badgeClass = getQuestionBadgeClass(question);

            if (isActive) {
                var optionFields = isChoiceType(question)
                    ? '\n                            <div class="inline-options-editor">\n' + question.options.map(function (option, optionIndex) {
                        return '\n                                    <div class="inline-option-row">\n                                        <span class="inline-option-bullet"></span>\n                                        <input\n                                            type="text"\n                                            class="inline-option-input"\n                                            data-role="option-input"\n                                            data-question-id="' + question.id + '"\n                                            data-option-index="' + optionIndex + '"\n                                            value="' + escapeHtml(option) + '"\n                                        >\n                                    </div>\n                                ';
                    }).join('') + '\n                                <button type="button" class="add-option-link" data-role="add-option" data-question-id="' + question.id + '">\n                                    + Add option\n                                </button>\n                            </div>\n                        '
                    : '<div class="question-inline-note">' + escapeHtml(getQuestionDescription(question)) + '</div>';

                return '\n                        <div class="question-card question-card-active ' + (justAddedQuestionId === question.id ? 'question-card-enter' : '') + '" data-question-id="' + question.id + '">\n                            <div class="question-card-header">\n                                <div class="question-card-left">\n                                    <div class="drag-handle" aria-hidden="true">\n                                        <span></span><span></span><span></span>\n                                        <span></span><span></span><span></span>\n                                    </div>\n                                    <div class="question-card-content">\n                                        <input\n                                            type="text"\n                                            class="question-title-input"\n                                            data-role="title-input"\n                                            data-question-id="' + question.id + '"\n                                            value="' + escapeHtml(question.title) + '"\n                                            placeholder="Untitled question"\n                                        >\n                                        <div class="question-card-meta">\n                                            <span class="question-type-badge ' + badgeClass + '">' + escapeHtml(getQuestionLabel(question)) + '</span>\n                                            <span class="question-card-order">Question ' + (index + 1) + '</span>\n                                        </div>\n                                    </div>\n                                </div>\n                                <label class="toggle">\n                                    <input type="checkbox" data-role="required-toggle" data-question-id="' + question.id + '" ' + (question.required ? 'checked' : '') + '>\n                                    <span class="toggle-track"></span>\n                                    <span class="toggle-label">Required</span>\n                                </label>\n                            </div>\n                            <div class="question-edit-body">\n                                ' + optionFields + '\n                            </div>\n                            <div class="question-actions">\n                                <button type="button" data-role="delete-question" data-question-id="' + question.id + '">Delete</button>\n                            </div>\n                        </div>\n                    ';
            }

            var previewContent = isChoiceType(question)
                ? '\n                        <div class="question-options">\n                            ' + question.options.map(function (option) {
                    return '<div>' + escapeHtml(option) + '</div>';
                }).join('') + '\n                        </div>\n                    '
                : '<div class="question-inline-note">' + escapeHtml(getQuestionDescription(question)) + '</div>';

            return '\n                    <div class="question-card ' + (justAddedQuestionId === question.id ? 'question-card-enter' : '') + '" data-question-id="' + question.id + '" data-role="question-preview">\n                        <div class="question-card-header">\n                            <div class="question-card-left">\n                                <div class="drag-handle" aria-hidden="true">\n                                    <span></span><span></span><span></span>\n                                    <span></span><span></span><span></span>\n                                </div>\n                                <div>\n                                    <p class="question-card-title">' + escapeHtml(question.title || 'Untitled question') + '</p>\n                                    <div class="question-card-meta">\n                                        <span class="question-type-badge ' + badgeClass + '">' + escapeHtml(getQuestionLabel(question)) + '</span>\n                                        <span class="question-card-order">Question ' + (index + 1) + '</span>\n                                    </div>\n                                </div>\n                            </div>\n                            <label class="toggle">\n                                <input type="checkbox" ' + (question.required ? 'checked' : '') + ' disabled>\n                                <span class="toggle-track"></span>\n                                <span class="toggle-label">Required</span>\n                            </label>\n                        </div>\n                        ' + previewContent + '\n                        <div class="question-actions">\n                            <button type="button" data-role="edit-question" data-question-id="' + question.id + '">Edit</button>\n                            <button type="button" data-role="delete-question" data-question-id="' + question.id + '">Delete</button>\n                        </div>\n                    </div>\n                ';
        }

        function updateSummary() {
            if (summaryTotal) {
                summaryTotal.textContent = questions.length + ' question' + (questions.length === 1 ? '' : 's') + ' total';
            }

            var requiredCount = questions.filter(function (question) {
                return question.required;
            }).length;

            if (summaryRequired) {
                summaryRequired.textContent = requiredCount + ' required';
            }
        }

        function renderQuestions() {
            questionsList.innerHTML = questions.map(function (question, index) {
                return renderQuestionCard(question, index);
            }).join('');

            updateSummary();

            if (activeQuestionId !== null) {
                var activeInput = questionsList.querySelector('.question-title-input[data-question-id="' + activeQuestionId + '"]');

                if (activeInput) {
                    requestAnimationFrame(function () {
                        activeInput.focus();
                        activeInput.select();
                    });
                }
            }

            if (justAddedQuestionId !== null) {
                window.setTimeout(function () {
                    justAddedQuestionId = null;

                    var enteredCard = questionsList.querySelector('.question-card-enter');
                    if (enteredCard) {
                        enteredCard.classList.remove('question-card-enter');
                    }
                }, 360);
            }
        }

        function saveActiveQuestion() {
            if (activeQuestionId === null) {
                return;
            }

            var activeQuestion = questions.find(function (question) {
                return question.id === activeQuestionId;
            });

            if (activeQuestion && !activeQuestion.title.trim()) {
                activeQuestion.title = 'Untitled ' + getQuestionLabel(activeQuestion);
            }

            activeQuestionId = null;
            renderQuestions();
        }

        function openQuestionEditor(questionId) {
            activeQuestionId = questionId;
            renderQuestions();
        }

        questionTypeButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                var type = button.dataset.questionType;

                if (!type) {
                    return;
                }

                var question = createQuestion(type);
                questions.push(question);
                activeQuestionId = question.id;
                justAddedQuestionId = question.id;
                closeSelector();
                renderQuestions();
            });
        });

        questionsList.addEventListener('click', function (event) {
            var target = event.target;
            var questionCard = target.closest('.question-card');
            var questionId = Number(questionCard && questionCard.dataset.questionId);

            if (!questionId) {
                return;
            }

            if (target.closest('[data-role="delete-question"]')) {
                questions = questions.filter(function (question) {
                    return question.id !== questionId;
                });

                if (activeQuestionId === questionId) {
                    activeQuestionId = null;
                }

                renderQuestions();
                return;
            }

            if (target.closest('[data-role="edit-question"]')) {
                openQuestionEditor(questionId);
                return;
            }

            if (target.closest('[data-role="add-option"]')) {
                var optionQuestion = questions.find(function (item) {
                    return item.id === questionId;
                });

                if (optionQuestion) {
                    optionQuestion.options.push('Option ' + (optionQuestion.options.length + 1));
                    activeQuestionId = questionId;
                    renderQuestions();
                }

                return;
            }

            if (
                activeQuestionId !== questionId &&
                !target.closest('button') &&
                !target.closest('input') &&
                !target.closest('textarea')
            ) {
                openQuestionEditor(questionId);
            }
        });

        questionsList.addEventListener('input', function (event) {
            var target = event.target;
            var questionId = Number(target.dataset.questionId);
            var question = questions.find(function (item) {
                return item.id === questionId;
            });

            if (!question) {
                return;
            }

            if (target.dataset.role === 'title-input') {
                question.title = target.value;
            }

            if (target.dataset.role === 'option-input') {
                var optionIndex = Number(target.dataset.optionIndex);
                question.options[optionIndex] = target.value;
            }
        });

        questionsList.addEventListener('change', function (event) {
            var target = event.target;
            var questionId = Number(target.dataset.questionId);
            var question = questions.find(function (item) {
                return item.id === questionId;
            });

            if (!question) {
                return;
            }

            if (target.dataset.role === 'required-toggle') {
                question.required = target.checked;
                updateSummary();
            }
        });

        document.addEventListener('mousedown', function (event) {
            if (activeQuestionId === null) {
                return;
            }

            var activeCard = questionsList.querySelector('.question-card[data-question-id="' + activeQuestionId + '"]');
            var clickedInsideActiveCard = activeCard && activeCard.contains(event.target);
            var clickedInsideSelector = backdrop && !backdrop.hidden && backdrop.contains(event.target);

            if (!clickedInsideActiveCard && !clickedInsideSelector) {
                saveActiveQuestion();
            }
        });

        renderQuestions();
    }

    function bootEditTemplatePage() {
        initEditTemplatePage();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bootEditTemplatePage);
    } else {
        bootEditTemplatePage();
    }

    document.addEventListener('livewire:navigated', bootEditTemplatePage);
})();
