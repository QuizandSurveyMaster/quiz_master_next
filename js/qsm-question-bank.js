(function ($) {
	'use strict';

	const pageData = window.qsmQuestionBankData || {};

	const QuestionBankPage = {
		closeActiveEditorPopups() {
			const questionModalVisible = $('#modal-1').hasClass('is-visible');
			const inlineEditorVisible = $('.questionElements:visible').length > 0;
			if (!questionModalVisible && !inlineEditorVisible) {
				return;
			}
			if (typeof QSMQuestion !== 'undefined' && typeof QSMQuestion.closeEditPopup === 'function') {
				QSMQuestion.closeEditPopup(questionModalVisible);
				return;
			}
			if (inlineEditorVisible) {
				$('.questionElements:visible').slideUp('fast');
			}
		},

		state: {
			page: 1,
			totalPages: 1,
			search: '',
			quiz: '',
			category: '',
			type: '',
		},

		prepareQuizNonces() {
			if (!pageData.quizNonces || 'object' !== typeof pageData.quizNonces) {
				return new Map();
			}
			const entries = Object.entries(pageData.quizNonces).map(([key, value]) => [parseInt(key, 10), value]);
			return new Map(entries);
		},
		editorReady: false,
		saveSuccessPatched: false,
		modelRequests: {},
		isCreating: false,
		bulkState: {
			file: null,
			isOpen: false,
			isUploading: false,
		},

		init() {
			this.$form = $('#qsm-question-bank-filters');
			if (!this.$form.length || !pageData.restUrl) {
				return;
			}

			this.template = this.getQuestionTemplate();
			if (!this.template) {
				console.warn('[QSM Question Bank] Missing wp.template("question") template.');
				return;
			}

			this.$search = $('#qsm-question-bank-search');
			this.$quiz = $('#qsm-question-bank-quiz');
			this.$category = $('#qsm-question-bank-category');
			this.$type = $('#qsm-question-bank-type');
			this.$list = $('#qsm-question-bank-list');
			this.$emptyNotice = $('#qsm-question-bank-empty');
			this.$loader = $('#qsm-question-bank-loader');
			this.$reset = $('#qsm-question-bank-reset');
			this.$pagination = $('#qsm-question-bank-pagination');
			this.$prev = $('#qsm-question-bank-prev');
			this.$next = $('#qsm-question-bank-next');
			this.$pageButtons = $('#qsm-question-bank-page-buttons');
			this.$pageInfo = $('#qsm-question-bank-page-info');
			this.$chips = $('#qsm-question-bank-chips');
			this.$shown = $('#qsm-question-bank-shown');
			this.$selectAll = $('#qsm-question-bank-select-all');
			this.$createButton = $('#qsm-question-bank-create');
			this.$bulkImportButton = $('#qsm-bulk-question-import');
			this.$bulkModal = $('#qsm-bulk-upload-modal');
			this.$bulkForm = $('#qsm-bulk-upload-form');
			this.$bulkFileInput = $('#qsm-bulk-upload-file');
			this.$bulkDropzone = $('#qsm-bulk-upload-dropzone');
			this.$bulkFileLabel = $('#qsm-bulk-upload-file-label');
			this.$bulkStatus = $('#qsm-bulk-upload-status');
			this.$bulkSummary = $('#qsm-bulk-upload-summary');
			this.$bulkCancel = $('#qsm-bulk-upload-cancel');
			this.$bulkSubmit = $('#qsm-bulk-upload-submit');
			this.$bulkBrowse = this.$bulkModal.find('.qsm-bulk-upload-browse');
			this.bulkConfig = pageData?.bulkUpload || {};

			this.questionTypeMap = this.prepareQuestionTypeMap();
			this.quizNonces = this.prepareQuizNonces();
			this.prepareSortableFallback();
			this.initBulkUpload();

			this.bindEvents();
			this.initEditorBridge();
			this.fetchQuestions({ resetPage: true });
		},

		bindEvents() {
			this.$form.on('submit', (event) => {
				event.preventDefault();
				this.state.search = this.$search.val();
				this.state.quiz = this.$quiz.val();
				this.state.category = this.$category.val();
				this.state.type = this.$type.val();
				this.renderChips();
				this.fetchQuestions({ resetPage: true });
			});

			this.$reset.on('click', (event) => {
				event.preventDefault();
				this.$search.val('');
				this.$quiz.val('');
				this.$category.val('');
				this.$type.val('');
				this.state = {
					page: 1,
					totalPages: 1,
					search: '',
					quiz: '',
					category: '',
					type: '',
				};
				this.renderChips();
				this.fetchQuestions({ resetPage: true });
			});

			// Filter chips: x clears that one filter, "Clear all" is Reset.
			this.$chips.on('click', '.qsm-ui-qbp-chip-remove', (event) => {
				event.preventDefault();
				const key = $(event.currentTarget).attr('data-filter');
				const fields = { search: this.$search, quiz: this.$quiz, category: this.$category, type: this.$type };
				if (fields[key]) {
					fields[key].val('');
					this.state[key] = '';
				}
				this.renderChips();
				this.fetchQuestions({ resetPage: true });
			});
			this.$chips.on('click', '.qsm-ui-qbp-chips-clear', (event) => {
				event.preventDefault();
				this.$reset.trigger('click');
			});

			// "Select all shown" ticks every row on this page of the list; QSMQuestion keeps the count and the bar.
			this.$selectAll.on('change', () => {
				this.$list.find('.qsm-admin-select-question-input').prop('checked', this.$selectAll.prop('checked'));
				this.syncSelection();
			});
			$(document).on('click', '#qsm-question-bank-list .qsm-admin-select-question-input', () => {
				this.syncSelectAll();
			});
			$(document).on('click', '.qsm-ui-board-clear', () => {
				this.$selectAll.prop({ checked: false, indeterminate: false });
			});

			// Delete confirm: "Remove from bank" hides the questions from the bank (quizzes keep them).
			$(document).on('click', '.qsm-ui-qbp-remove-bank', (event) => {
				event.preventDefault();
				this.removeFromBank($('#delete-question-button').attr('data-question-iid'));
			});
			// After a permanent delete, reload the page of the list so the counts and paging stay right.
			$(document).on('ajaxSuccess', (event, xhr, settings) => {
				const data = 'string' === typeof settings?.data ? settings.data : '';
				if (/(^|&)action=qsm_(bulk_)?delete_question_from_database(&|$)/.test(data)) {
					MicroModal.close('modal-7');
					this.fetchQuestions();
				}
			});

			this.$prev.on('click', (event) => {
				event.preventDefault();
				if (this.state.page > 1) {
					this.state.page -= 1;
					this.fetchQuestions();
				}
			});

			this.$next.on('click', (event) => {
				event.preventDefault();
				if (this.state.page < this.state.totalPages) {
					this.state.page += 1;
					this.fetchQuestions();
				}
			});

			this.$pageButtons.on('click', '.qsm-question-bank-page-btn', (event) => {
				event.preventDefault();
				const targetPage = parseInt($(event.currentTarget).data('page'), 10);
				if (!Number.isNaN(targetPage) && targetPage !== this.state.page) {
					this.state.page = targetPage;
					this.fetchQuestions();
				}
			});

			this.$list.on('click', '.edit-question-button', (event) => {
				this.handleEditClick(event, false);
				if ( this.bulkState.isOpen ) {
					this.toggleBulkPanel(false);
				}
			});

			// Kit rows: the question text opens the editor too.
			this.$list.on('click', '.qsm-ui-q-row .question-content-text', (event) => {
				$(event.currentTarget).closest('.question').find('.edit-question-button').first().trigger('click');
			});

			this.$createButton.on('click', (event) => {
				event.preventDefault();
				this.closeActiveEditorPopups();
				this.handleCreateQuestion(true);
                QSMAdmin.displayAlert(qsm_admin_messages.creating_question, 'info');
				if ( this.bulkState.isOpen ) {
					this.toggleBulkPanel(false);
				}
			});
		},

		getQuestionTemplate() {
			if ('undefined' === typeof wp || 'function' !== typeof wp.template) {
				return null;
			}
			try {
				// The kit row (as on the Questions tab) when it is printed; the legacy row otherwise.
				this.kitRow = !!document.getElementById('tmpl-qsm-ui-question');
				return wp.template(this.kitRow ? 'qsm-ui-question' : 'question');
			} catch (error) {
				console.error('[QSM Question Bank] Unable to load question template', error);
				return null;
			}
		},

		prepareQuestionTypeMap() {
			const map = {};
			if (Array.isArray(pageData.questionTypes)) {
				pageData.questionTypes.forEach((type) => {
					if (type.slug) {
						map[type.slug] = type.name || type.slug;
					}
				});
			}
			return map;
		},

		prepareSortableFallback() {
			if (!this.$list.length || 'function' !== typeof this.$list.sortable) {
				return;
			}
			if (!this.$list.hasClass('ui-sortable')) {
				this.$list.sortable({
					items: '.question',
					handle: '.dashicons-move',
					placeholder: 'qsm-question-bank-sortable-placeholder',
				});
			}
			this.$list.sortable('disable');
		},

		updateRestNonceForQuiz(quizId) {
			if ('undefined' === typeof window.qsmQuestionSettings) {
				return;
			}
			const parsedId = Number.isNaN(parseInt(quizId, 10)) ? 0 : parseInt(quizId, 10);
			const nonce = this.quizNonces.get(parsedId) || this.quizNonces.get(0);
			window.qsmQuestionSettings.quizID = parsedId;
			if ('object' === typeof window.qsmTextTabObject) {
				window.qsmTextTabObject.quiz_id = parsedId;
			}
			if (nonce) {
				window.qsmQuestionSettings.rest_user_nonce = nonce;
			}
		},

		initEditorBridge() {
			let attempts = 0;
			const maxAttempts = 40;
			const attemptBootstrap = () => {
				attempts += 1;
				if (window.QSMQuestion && window.qsmQuestionSettings) {
					this.setupEditorBridge();
					return;
				}
				if (attempts >= maxAttempts) {
					console.warn('[QSM Question Bank] Editor bridge unavailable.');
					return;
				}
				setTimeout(attemptBootstrap, 250);
			};
			attemptBootstrap();
		},

		setupEditorBridge() {
			if (this.editorReady) {
				return;
			}
			if (!QSMQuestion.questionCollection && window.Backbone && QSMQuestion.question) {
				QSMQuestion.questionCollection = Backbone.Collection.extend({
					url: (window.wpApiSettings?.root || '') + 'quiz-survey-master/v1/questions',
					model: QSMQuestion.question,
				});
			}
			if (!QSMQuestion.questions && QSMQuestion.questionCollection) {
				QSMQuestion.questions = new QSMQuestion.questionCollection();
			}
			this.patchSaveSuccess();
			this.editorReady = true;
		},

		patchSaveSuccess() {
			if (this.saveSuccessPatched || !window.QSMQuestion || 'function' !== typeof QSMQuestion.saveSuccess) {
				return;
			}
			const original = QSMQuestion.saveSuccess;
			QSMQuestion.saveSuccess = (...args) => {
				const result = original.apply(QSMQuestion, args);
				const model = args[0];
				if (model) {
					this.decorateUpdatedCard(model);
				}
				return result;
			};
			this.saveSuccessPatched = true;
		},

		decorateUpdatedCard(model) {
			if (!this.$list || !model) {
				return;
			}
			const $card = this.$list.find(`.question[data-question-id="${model.id}"]`);
			if ($card.length) {
				$card.addClass('qsm-question-bank-item');
				if (!$card.find('.qsm-ui-qb-quiz').length) {
					this.addQuizName($card, this.quizNames?.[model.id] || '');
				}
				$card.attr('data-question-type', model.get('type') || '');
			}
		},

		primeQuestionModel(question) {
			if (!window.QSMQuestion || !question) {
				return null;
			}
			const id = parseInt(question.id, 10);
			if (!id) {
				return null;
			}
			if (!QSMQuestion.questions) {
				if (window.Backbone && QSMQuestion.questionCollection) {
					QSMQuestion.questions = new QSMQuestion.questionCollection();
				} else {
					return null;
				}
			}
			let model = QSMQuestion.questions.get(id);
			if (model) {
				model.set(question);
				return model;
			}
			model = new QSMQuestion.question(question);
			QSMQuestion.questions.add(model, { merge: true });
			return model;
		},

		fetchQuestions({ resetPage = false } = {}) {
			if (this.isLoading) {
				return;
			}

			if (resetPage) {
				this.state.page = 1;
			}

			this.toggleLoading(true);

			$.ajax({
				url: pageData.restUrl,
				method: 'GET',
				beforeSend: (xhr) => {
					xhr.setRequestHeader('X-WP-Nonce', pageData.nonce);
				},
				data: {
					page: this.state.page,
					search: this.state.search,
					quizID: this.state.quiz,
					category: this.state.category,
					type: this.state.type,
					per_page: pageData.perPage || 20,
				},
			}).done((response) => {
				this.renderResponse(response);
			}).fail(() => {
				this.showError();
			}).always(() => {
				this.toggleLoading(false);
				// renderResponse() asks for the page before when this one came back empty: fetch it only now,
				// once this request has finished, so the loader and isLoading cover the second request too.
				if (this.refetchPrevious) {
					this.refetchPrevious = false;
					this.fetchQuestions();
				}
			});
		},

		renderResponse(response) {
			const questions = Array.isArray(response?.questions) ? response.questions : [];
			const pagination = response?.pagination || {};
			this.state.totalPages = parseInt(pagination.total_pages, 10) || 1;
			this.$list.empty();
			this.resetSelection();

			if (!questions.length && this.state.page > 1) {
				// The last questions on this page were removed: show the page before it.
				this.state.page = Math.min(this.state.page - 1, this.state.totalPages);
				this.refetchPrevious = true;
				return;
			}
			if (!questions.length) {
				this.showEmpty();
				return;
			}

			this.$emptyNotice.hide();

			this.quizNames = {};
			questions.forEach((question) => {
				this.quizNames[question.id] = question.quiz_name || '';
				this.primeQuestionModel(question);
				const $question = this.buildQuestion(question);
				this.$list.append($question);
			});

			this.renderPagination();
			this.renderShown();
		},

		// Template data for a row: the kit row also takes the type name and the category paths.
		rowData(data) {
			return {
				...data,
				typeName: this.questionTypeMap[data.type] || '',
				categories: this.categoryPaths(data.category, data.multicategories),
			};
		},

		categoryPaths(category, multicategories) {
			let ids = Array.isArray(multicategories) ? multicategories : [];
			const names = category ? String(category).split(',').map((name) => name.trim()).filter(Boolean) : [];
			const terms = window.qsmQuestionSettings?.categories || [];
			if (!ids.length && names.length) {
				// Questions whose categories are only in the terms table come with names: find their ids for the path.
				ids = names.map((name) => terms.find((term) => term.cat_id && term.category === name)?.cat_id).filter(Boolean);
				if (ids.length !== names.length) {
					return names;
				}
			}
			if (window.QSMQuestion && 'function' === typeof QSMQuestion.getCategoryPaths) {
				return QSMQuestion.getCategoryPaths({ get: (key) => ('multicategories' === key ? ids : category) });
			}
			return names;
		},

		// The bank spans every quiz: the kit row shows which one the question belongs to.
		addQuizName($node, quizName) {
			if (!this.kitRow || !quizName) {
				return;
			}
			$node.attr('data-quiz-name', quizName);
			// Three lines: title, quiz name (muted italic), then ID, type and categories.
			$('<div class="qsm-ui-qb-quiz qsm-ui-qbp-quiz-line"></div>').text(quizName).insertBefore($node.find('.qsm-ui-q-meta').first());
		},

		renderShown() {
			const count = this.$list.find('.question').length;
			const i18n = pageData.i18n || {};
			this.$shown.text(1 === count ? (i18n.shownOne || '') : (i18n.shown || '%d').replace('%d', count));
			this.$selectAll.closest('.qsm-ui-qbp-meta').toggle(count > 0);
		},

		renderChips() {
			const i18n = pageData.i18n || {};
			const $chipList = this.$chips.find('.qsm-ui-qbp-chip-list').empty();
			const chips = [];
			if (this.state.search) {
				chips.push({ key: 'search', label: i18n.search || 'Search', value: this.state.search });
			}
			[['quiz', this.$quiz], ['category', this.$category], ['type', this.$type]].forEach(([key, $select]) => {
				if (!this.state[key]) {
					return;
				}
				const $option = $select.find('option:selected');
				chips.push({ key, label: $select.attr('data-qbp-chip') || '', value: $option.attr('data-qbp-label') || $option.text() });
			});
			chips.forEach((chip) => {
				const $chip = $('<span class="qsm-ui-qbp-chip"></span>')
					.append($('<span class="qsm-ui-qbp-chip-key"></span>').text(chip.label + ':'))
					.append(document.createTextNode(' '))
					.append($('<span class="qsm-ui-qbp-chip-value"></span>').text(chip.value));
				$('<button type="button" class="qsm-ui-qbp-chip-remove"></button>')
					.attr({ 'data-filter': chip.key, 'aria-label': (i18n.removeFilter || '%s').replace('%s', chip.value) })
					.html('<span aria-hidden="true">&times;</span>')
					.appendTo($chip);
				$chipList.append($chip);
			});
			this.$chips.prop('hidden', !chips.length);
		},

		resetSelection() {
			this.$selectAll.prop({ checked: false, indeterminate: false });
			$('.qsm-selected-question-count').html(0);
			$('.qsm-admin-bulk-actions').hide();
		},

		syncSelection() {
			const count = this.$list.find('.qsm-admin-select-question-input:checked').length;
			$('.qsm-selected-question-count').html(count);
			if (count) {
				$('.qsm-admin-bulk-actions').fadeIn();
			} else {
				$('.qsm-admin-bulk-actions').fadeOut();
			}
			this.syncSelectAll();
		},

		syncSelectAll() {
			const $boxes = this.$list.find('.qsm-admin-select-question-input');
			const checked = $boxes.filter(':checked').length;
			this.$selectAll.prop({ checked: checked > 0 && checked === $boxes.length, indeterminate: checked > 0 && checked < $boxes.length });
		},

		// Hides questions from the bank (deleted_question_bank = 1) with Core's existing AJAX action.
		removeFromBank(target) {
			let ids = [];
			if ('selected-questions' === target) {
				ids = this.$list.find('.qsm-admin-select-question-input:checked').map((i, el) => el.value).get();
			} else if ('all-questions' === target) {
				ids = this.$list.find('.qsm-admin-select-question-input').map((i, el) => el.value).get();
			} else if (target) {
				ids = [target];
			}
			if (!ids.length) {
				return;
			}
			const i18n = pageData.i18n || {};
			$.post(window.ajaxurl, {
				action: 'qsm_delete_question_question_bank',
				question_ids: ids.join(','),
				nonce: pageData.bankNonce,
			}).done((response) => {
				let data = response;
				if ('string' === typeof response) {
					try {
						data = JSON.parse(response);
					} catch (error) {
						data = {};
					}
				}
				MicroModal.close('modal-7');
				if (data?.success) {
					this.showNotice(i18n.removedFromBank || data.message, 'success');
					this.fetchQuestions();
				} else {
					this.showNotice(data?.message || i18n.removeFromBankError, 'error');
				}
			}).fail(() => {
				this.showNotice(i18n.removeFromBankError, 'error');
			});
		},

		buildQuestion(question) {
			const id = parseInt(question.id, 10) || '';
			const questionMarkup = question.question_title || question.name || pageData.i18n.questionPlaceholder;
			const category = question.category || '';
			const type = question.type || '';
			const templateData = this.rowData({
				id,
				type,
				question: questionMarkup,
				category,
				multicategories: question.multicategories,
			});

			const $node = $(this.template(templateData));
			$node.addClass('qsm-question-bank-item');
			this.addQuizName($node, question.quiz_name);
			// $node.find('.form-actions, .qsm-actions-link-box, .qsm-admin-select-question-input').remove();
			return $node;
		},

		renderPagination() {
			if (this.state.totalPages <= 1) {
				this.$pagination.hide();
				return;
			}

			this.$pagination.show();
			this.$prev.prop('disabled', this.state.page <= 1);
			this.$next.prop('disabled', this.state.page >= this.state.totalPages);

			const infoText = (pageData.i18n.pageOf || 'Page %1$s of %2$s')
				.replace('%1$s', this.state.page)
				.replace('%2$s', this.state.totalPages);
			this.$pageInfo.text(infoText);

			const maxButtons = 5;
			let start = Math.max(1, this.state.page - 2);
			let end = Math.min(this.state.totalPages, start + maxButtons - 1);
			start = Math.max(1, end - maxButtons + 1);

			this.$pageButtons.empty();
			for (let page = start; page <= end; page++) {
				const $button = $('<button type="button" class="qsm-ui-btn qsm-ui-btn-sm qsm-question-bank-page-btn"></button>')
					.text(page)
					.data('page', page);
				if (page === this.state.page) {
					$button.addClass('current is-current').attr({ disabled: true, 'aria-current': 'page' });
				}
				this.$pageButtons.append($button);
			}
		},

		showEmpty() {
			// The kit empty state (#qsm-question-bank-empty) carries the message.
			this.$list.empty();
			this.$emptyNotice.show();
			this.$pagination.hide();
			this.renderShown();
		},

		showError() {
			this.$list.html(
				`<div class="qsm-question-bank-error qsm-ui-notice is-danger qsm-ui-qbp-error">${this.escape(pageData.i18n.error)}</div>`
			);
			this.$emptyNotice.hide();
			this.$pagination.hide();
		},

		toggleLoading(isLoading) {
			this.isLoading = isLoading;
			if (isLoading) {
				this.$list.addClass('qsm-question-bank-list--loading');
				this.$loader.show();
			} else {
				this.$list.removeClass('qsm-question-bank-list--loading');
				this.$loader.hide();
			}
		},

		escape(value) {
			return $('<div>').text(value ?? '').html();
		},

		handleEditClick(event, useModal = false) {
			event.preventDefault();
			if (!this.editorReady) {
				this.showNotice(pageData?.i18n?.loading || 'Preparing editor…', 'info');
				return;
			}
			const $button = $(event.currentTarget);
			const $question = $button.closest('.question');
			const questionId = parseInt($question.data('question-id'), 10);
			if (!questionId || !window.QSMQuestion) {
				return;
			}
			$button.addClass('is-loading');
			this.ensureQuestionModel(questionId)
				.then((model) => {
					this.openModelInPopup(model, $button, useModal);
				})
				.catch((error) => {
					this.showNotice(pageData?.i18n?.error || 'Unable to load question.', 'error');
					if (
						window.QSMAdmin &&
						typeof QSMAdmin.displayError === 'function' &&
						error &&
						(typeof error.errorThrown !== 'undefined' || typeof error.statusText !== 'undefined')
					) {
						QSMAdmin.displayError(error);
					} else {
						console.error(error);
					}
				})
				.finally(() => {
					$button.removeClass('is-loading');
				});
		},

		handleCreateQuestion(useModal = false) {
			if (!this.editorReady || !window.QSMQuestion || !QSMQuestion.questions) {
				this.showNotice(pageData?.i18n?.loading || 'Preparing editor…', 'info');
				return;
			}
			if (this.isCreating) {
				return;
			}
			this.isCreating = true;
			const attributes = {
				quizID: window.qsmQuestionSettings?.quizID || 0,
				page: 0,
			};
			QSMQuestion.questions.create(attributes, {
				wait: true,
				headers: {
					'X-WP-Nonce': window.qsmQuestionSettings?.nonce || pageData.nonce,
				},
				success: (model) => {
					this.isCreating = false;
					const $card = this.upsertQuestionCard(model, { prepend: true });
					const $trigger = useModal ? null : ($card ? $card.find('.edit-question-button').first() : null);
					this.ensureQuestionModel(model.id)
						.then((freshModel) => {
							this.openModelInPopup(freshModel, $trigger, useModal);
						})
						.catch(() => {
							this.openModelInPopup(model, $trigger, useModal);
						});
				},
				error: (error) => {
					this.isCreating = false;
					this.showNotice(pageData?.i18n?.error || 'Unable to create question.', 'error');
					if (
						window.QSMAdmin &&
						typeof QSMAdmin.displayError === 'function' &&
						error &&
						(typeof error.errorThrown !== 'undefined' || typeof error.statusText !== 'undefined')
					) {
						QSMAdmin.displayError(error);
					} else {
						console.error(error);
					}
				},
			});
		},

		ensureQuestionModel(questionId) {
			if (!questionId) {
				return Promise.reject('invalid-question-id');
			}
			if (this.modelRequests[questionId]) {
				return this.modelRequests[questionId];
			}
			this.modelRequests[questionId] = new Promise((resolve, reject) => {
				const endpoint = this.getQuestionEndpoint(questionId);
				if (!endpoint) {
					reject('missing-endpoint');
					return;
				}
				$.ajax({
					url: endpoint,
					method: 'GET',
					beforeSend: (xhr) => {
						xhr.setRequestHeader('X-WP-Nonce', window.qsmQuestionSettings?.nonce || pageData.nonce);
					},
				})
					.done((response) => {
						let model = QSMQuestion.questions?.get(questionId);
						if (model) {
							model.set(response);
						} else {
							model = new QSMQuestion.question(response);
							if (QSMQuestion.questions) {
								QSMQuestion.questions.add(model, { merge: true });
							}
						}
						const quizId = response?.quizID ?? model?.get('quizID');
						this.updateRestNonceForQuiz(quizId);
						resolve(model);
					})
					.fail(reject)
					.always(() => {
						delete this.modelRequests[questionId];
					});
			});
			return this.modelRequests[questionId];
		},

		getQuestionEndpoint(questionId) {
			if (window.wpApiSettings?.root) {
				return `${wpApiSettings.root}quiz-survey-master/v1/questions/${questionId}`;
			}
			if (!pageData.restUrl) {
				return '';
			}
			const base = pageData.restUrl.replace('bank_questions/0/', 'questions/');
			return `${base}${questionId}`;
		},

		openModelInPopup(model, $trigger, useModal = false) {
			if (!model) {
				return;
			}
			const $button = ($trigger && $trigger.length)
				? $trigger
				: this.$list.find(`.question[data-question-id="${model.id}"] .edit-question-button`).first();
			if (!$button.length) {
				return;
			}
			QSMQuestion.openEditPopup(model.id, $button, useModal);
		},

		upsertQuestionCard(model, { prepend = false } = {}) {
			if (!this.template || !model) {
				return null;
			}
			const templateData = this.rowData({
				id: model.id,
				type: model.get('type') || '',
				question: this.getModelQuestionText(model),
				category: model.get('category') || '',
				multicategories: model.get('multicategories'),
			});
			const $node = $(this.template(templateData)).addClass('qsm-question-bank-item');
			if (prepend) {
				this.$list.prepend($node);
			} else {
				this.$list.append($node);
			}
			return $node;
		},

		getModelQuestionText(model) {
			return model.get('question_title') || model.get('name') || pageData.i18n.questionPlaceholder;
		},

		showNotice(message, type = 'info') {
			if (window.QSMAdmin && typeof QSMAdmin.displayAlert === 'function') {
				QSMAdmin.displayAlert(message, type);
				return;
			}
			console.log(`[QSM Question Bank] ${message}`);
		},

		initBulkUpload() {
			if (!this.$bulkModal.length || !this.$bulkImportButton.length) {
				return;
			}
			this.bulkModalConfig = {
				awaitOpenAnimation: true,
				awaitCloseAnimation: true,
				onClose: () => {
					this.bulkState.isOpen = false;
					this.resetBulkForm();
					this.showBulkStatus(this.getBulkMessage('bulkUploadClosed', 'Bulk upload closed.'), 'info');
				},
			};
			this.$bulkImportButton.on('click', (event) => {
				event.preventDefault();
				if ( this.bulkState.isUploading ) {
					return;
				}
				this.closeActiveEditorPopups();
				this.toggleBulkPanel(true);
			});
			this.$bulkCancel.on('click', (event) => {
				event.preventDefault();
				this.toggleBulkPanel(false);
			});
			this.$bulkBrowse.on('click', (event) => {
				event.preventDefault();
				this.$bulkFileInput.trigger('click');
			});
			this.$bulkFileInput.on('change', (event) => {
				const file = event.target.files?.[0] || null;
				this.setBulkFile(file);
			});
			this.$bulkDropzone.on('drag dragstart dragend dragover dragenter dragleave drop', (event) => {
				event.preventDefault();
				event.stopPropagation();
			});
			this.$bulkDropzone.on('dragover dragenter', () => {
				this.$bulkDropzone.addClass('is-dragover');
			});
			this.$bulkDropzone.on('dragleave dragend drop', () => {
				this.$bulkDropzone.removeClass('is-dragover');
			});
			this.$bulkDropzone.on('drop', (event) => {
				const file = event.originalEvent?.dataTransfer?.files?.[0];
				if (file) {
					this.setBulkFile(file);
				}
			});
			this.$bulkForm.on('submit', (event) => {
				event.preventDefault();
				this.submitBulkUpload();
			});
		},

		toggleBulkPanel(forceOpen = null) {
			if (!this.$bulkModal.length) {
				return;
			}
			const targetState = forceOpen === null ? !this.bulkState.isOpen : forceOpen;
			const shouldOpen = Boolean(targetState);
			const hasMicroModal = 'undefined' !== typeof window.MicroModal;
			if ( shouldOpen ) {
				if ( this.bulkState.isOpen ) {
					return;
				}
				this.bulkState.isOpen = true;
				this.showBulkStatus(this.getBulkMessage('bulkUploadOpened', 'Bulk upload ready.'), 'info');
				if ( hasMicroModal ) {
					window.MicroModal.show('qsm-bulk-upload-modal', this.bulkModalConfig);
				} else {
					this.$bulkModal.attr('aria-hidden', 'false').addClass('is-visible');
				}
				return;
			}
			if ( ! this.bulkState.isOpen ) {
				return;
			}
			if ( hasMicroModal ) {
				window.MicroModal.close('qsm-bulk-upload-modal');
				return;
			}
			this.$bulkModal.attr('aria-hidden', 'true').removeClass('is-visible');
			this.bulkState.isOpen = false;
			this.resetBulkForm();
			this.showBulkStatus(this.getBulkMessage('bulkUploadClosed', 'Bulk upload closed.'), 'info');
		},

		setBulkFile(file) {
			if (!file) {
				this.bulkState.file = null;
				this.$bulkFileInput.val('');
				this.$bulkFileLabel.text('');
				return;
			}
			if (!this.isCsvFile(file)) {
				this.showBulkStatus(this.getBulkMessage('bulkUploadInvalid', 'Invalid file type.'), 'error');
				this.bulkState.file = null;
				return;
			}
			if (this.bulkConfig?.maxFileSize && file.size > this.bulkConfig.maxFileSize) {
				this.showBulkStatus(this.getBulkMessage('bulkUploadTooLarge', 'File is too large.'), 'error');
				this.bulkState.file = null;
				return;
			}
			this.bulkState.file = file;
			this.$bulkFileLabel.text(file.name);
			this.showBulkStatus(`${file.name} selected.`, 'info');
		},

		submitBulkUpload() {
			if (this.bulkState.isUploading) {
				return;
			}
			if (!this.bulkState.file) {
				this.showBulkStatus(this.getBulkMessage('bulkUploadNoFile', 'Select a CSV to upload.'), 'error');
				return;
			}
			if (!this.$bulkForm.length) {
				return;
			}
			const formData = new FormData(this.$bulkForm[0]);
			formData.set('bulk_csv', this.bulkState.file);
			if (this.bulkConfig?.action) {
				formData.append('action', this.bulkConfig.action);
			}
			if (this.bulkConfig?.nonce) {
				formData.append('_ajax_nonce', this.bulkConfig.nonce);
			}
			this.bulkState.isUploading = true;
			this.$bulkSubmit.prop('disabled', true).addClass('is-busy');
			this.showBulkStatus(this.getBulkMessage('bulkUploadUploading', 'Uploading…'), 'info');
			$.ajax({
				url: this.bulkConfig?.ajaxUrl || window.ajaxurl,
				type: 'POST',
				data: formData,
				processData: false,
				contentType: false,
			})
				.done((response) => {
					const success = response?.success || response?.status === 'success';
					if (success) {
						const message = response?.data?.message || response?.message || this.getBulkMessage('bulkUploadSuccess', 'Upload complete.');
						this.showBulkStatus(message, 'success');
						this.renderBulkSummary(response?.data?.summary || response?.summary || {});
						this.fetchQuestions({ resetPage: true });
					} else {
						const errorMessage = response?.data?.message || response?.data?.error || response?.message || this.getBulkMessage('bulkUploadError', 'Upload failed.');
						this.showBulkStatus(errorMessage, 'error');
					}
				})
				.fail((error) => {
					console.error(error);
					this.showBulkStatus(this.getBulkMessage('bulkUploadError', 'Upload failed.'), 'error');
				})
				.always(() => {
					this.bulkState.isUploading = false;
					this.$bulkSubmit.prop('disabled', false).removeClass('is-busy');
					this.$bulkFileInput.val('');
					this.bulkState.file = null;
					this.$bulkFileLabel.text('');
				});
		},

		resetBulkForm() {
			if (!this.$bulkForm.length) {
				return;
			}
			this.$bulkForm[0].reset();
			this.bulkState.file = null;
			this.$bulkFileLabel.text('');
			this.$bulkSummary.empty();
		},

		isCsvFile(file) {
			if (!file) {
				return false;
			}
			const mime = (file.type || '').toLowerCase();
			const name = (file.name || '').toLowerCase();
			return mime.includes('csv') || name.endsWith('.csv');
		},

		showBulkStatus(message, type = 'info') {
			if (!this.$bulkStatus.length) {
				this.showNotice(message, type);
				return;
			}
			this.$bulkStatus.removeClass('is-info is-error is-success').addClass(`is-${type}`);
			this.$bulkStatus.text(message || '');
		},

		renderBulkSummary(summary) {
			if (!this.$bulkSummary.length) {
				return;
			}
			if (!summary || ('object' !== typeof summary && !Array.isArray(summary))) {
				this.$bulkSummary.empty();
				return;
			}
			if (Array.isArray(summary)) {
				const items = summary.map((item) => `<li>${this.escape(item)}</li>`).join('');
				this.$bulkSummary.html(`<ul>${items}</ul>`);
				return;
			}
			const rows = Object.entries(summary).map(([key, value]) => (
				`<li><strong>${this.escape(key)}:</strong> ${this.escape(String(value))}</li>`
			)).join('');
			this.$bulkSummary.html(`<ul>${rows}</ul>`);
		},

		getBulkMessage(key, fallback = '') {
			return pageData?.i18n?.[key] || fallback;
		},
	};

	$(function () {
		QuestionBankPage.init();
	});
})(jQuery);
