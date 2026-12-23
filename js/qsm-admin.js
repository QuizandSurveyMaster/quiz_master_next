/**
 * Kit confirm (O-02) for screens that print #qsm-ui-cp-confirm (the quiz Emails and Results Pages tabs).
 * Fills the title, message and button, opens it, and runs onConfirm on the confirm button.
 * Returns false when the popup isn't on the page, so callers fall back to the browser confirm().
 */
function qsmKitConfirm(args, onConfirm) {
    let $popup = jQuery('#qsm-ui-cp-confirm');
    if (!$popup.length || 'undefined' === typeof MicroModal) {
        return false;
    }
    $popup.find('.qsm-popup__title').text(args.title || '');
    $popup.find('.qsm-ui-cp-confirm-message').text(args.message || '');
    $popup.find('.qsm-ui-cp-confirm-ok span').text(args.button || '');
    $popup.find('.qsm-ui-cp-confirm-ok').off('click.qsmConfirm').on('click.qsmConfirm', function () {
        MicroModal.close('qsm-ui-cp-confirm');
        onConfirm();
    });
    MicroModal.show('qsm-ui-cp-confirm');
    return true;
}
/**
 * Main admin file for functions to be used across many QSM admin pages.
 */

var QSMAdmin;
var QSMAdminResultsAndEmail;

/**
 * Decodes HTML entities ("A &amp; B" -> "A & B") without parsing markup.
 */
function qsmDecodeEntities(value) {
    const textarea = document.createElement('textarea');
    textarea.innerHTML = (null === value || undefined === value) ? '' : String(value);
    return textarea.value;
}

/**
 * Selects the saved category of a results-page or email condition once its
 * template has been rendered.
 *
 * Done here rather than in the template because category names cannot be compared
 * safely there: WordPress stores "A &amp; B" while the browser submits "A & B", and
 * quotes, backslashes or "{{" in a name break the template. Matches, in order:
 * the option value ("qsm-cat-<term_id>", or the name for legacy categories), then
 * the decoded name (conditions saved by name), and also handles the oldest format
 * where the category name was stored in place of the mode.
 *
 * @param {jQuery} $condition     The rendered condition element.
 * @param {string} modeClass      Class of the mode select.
 * @param {string} extraClass     Class of the category select.
 * @param {string} category       Saved mode ("quiz", "category", ... or a legacy name).
 * @param {string} extraCondition Saved category.
 */
function qsmSelectConditionCategory($condition, modeClass, extraClass, category, extraCondition) {
    const $mode = $condition.find('.' + modeClass);
    const $options = $condition.find('.' + extraClass + ' option.qsm-condition-category').not(':disabled');
    if (!$options.length || !category || 'quiz' === category) {
        return;
    }
    const isModeValue = $mode.find('option').toArray().some(function (option) { return option.value === category; });
    if (isModeValue && 'category' !== category) {
        return;
    }
    const wanted = isModeValue ? extraCondition : category;
    if (!wanted) {
        return;
    }
    const wantedName = qsmDecodeEntities(wanted);
    let $match = $options.filter(function () { return this.value === wanted; });
    if (!$match.length) {
        $match = $options.filter(function () { return this.dataset.name === wantedName; });
    }
    if ($match.length) {
        $mode.val('category');
        $match.first().prop('selected', true);
    }
}

/**
 * Shows or hides the parts of each results-page / email condition row that depend
 * on its mode (quiz or category), and labels the category select.
 *
 * @param {jQuery} $rows       The condition rows (.email-condition or .results-page-condition).
 * @param {string} prefix      "email" or "results-page".
 * @param {string} quizModeShow Selector of the elements to show in quiz mode.
 */
function qsmRefreshConditionRows($rows, prefix, quizModeShow) {
    $rows.each(function () {
        const $row = jQuery(this);
        const mode = $row.find('.' + prefix + '-condition-category').val();
        const extraCategory = $row.find('.' + prefix + '-extra-condition-category');
        if ('quiz' === mode || '' === mode) {
            extraCategory.closest('.' + prefix + '-extra-condition-category-container').hide();
            $row.find(quizModeShow).show();
        } else if ('category' === mode) {
            $row.find('.option.qsm-questions-criteria').hide();
            extraCategory.find('option').hide();
            extraCategory.find('.qsm-condition-category').show();
            $row.find('option.qsm-score-criteria-container').show();
            $row.find('.' + prefix + '-condition-operator-container').show();
        }
        $row.find('.' + prefix + '-extra-condition-category-container .qsm-extra-condition-label').html($row.find('.' + prefix + '-condition-category option:selected').text());
    });
}

function qsmShouldSuppressCreationAlerts() {
    let isActive = typeof window.qsmIsSetupWizardActive === 'function' && window.qsmIsSetupWizardActive();
    let isPending = typeof window.qsmIsSetupWizardPending === 'function' && window.qsmIsSetupWizardPending();
    return isActive || isPending;
}

(function ($) {

    QSMAdmin = {
        toasterTimeout: null,
        /**
         * Catches an error from a jQuery function (i.e. $.ajax())
         */
        displayjQueryError: function (jqXHR, textStatus, errorThrown) {
            QSMAdmin.displayAlert(qsm_admin_messages.error + ': ' + errorThrown + '! ' + qsm_admin_messages.try_again + '.', 'error');
        },
        /**
         * Catches an error from a BackBone function (i.e. model.save())
         */
        displayError: function (jqXHR, textStatus, errorThrown) {
            QSMAdmin.displayAlert(qsm_admin_messages.error + ': ' + errorThrown.errorThrown + '! ' + qsm_admin_messages.try_again + '.', 'error');
        },
        /**
         * Displays an alert within the "Quiz Settings" page
         *
         * @param string message The message of the alert
         * @param string type The type of alert. Choose from 'error', 'info', 'success', and 'warning'
         */
        displayAlert: function (message, type = "success") {
            // New UI pages: the kit toast (one at a time, as before). qsm-admin-ui.js loads after this file,
            // so check for the kit when the alert fires. Old UI pages keep the footer notice below.
            if (window.QSMAdminUI && QSMAdminUI.toast && jQuery('.qsm-ui').length) {
                QSMAdminUI.toast(jQuery('<div>').html(String(message)).text(), { type: type, key: 'qsm-admin-alert' });
                return;
            }
            QSMAdmin.clearAlerts();
            QSMAdmin.ensureAlertWrapper();
            const $wrapper = jQuery('.qsm-message-notice-wrap');

            const icons = {
                success: qsm_admin_messages.success_icon,
                info: qsm_admin_messages.info_icon,
                error: qsm_admin_messages.error_icon,
                warning: qsm_admin_messages.warning_icon
            };

            const iconSrc = icons[type] || icons.success;

            // Find any existing alert
            let $alert = $wrapper.find('.footer-bar-notice');
            // Store timer on wrapper to avoid multiple timers
            if ($wrapper.data('alertTimeout')) {
                clearTimeout($wrapper.data('alertTimeout'));
            }
            if ($wrapper.data('alertHideTimeout')) {
                clearTimeout($wrapper.data('alertHideTimeout'));
            }

            if ($alert.length > 0) {
                // Update existing alert
                $alert.removeClass('qsm-response-success qsm-response-info qsm-response-error qsm-response-warning hide');
                $alert.addClass(`qsm-response-${type}`);
                $alert.find('.qsm-alert-icon').attr('src', iconSrc).attr('alt', `${type} icon`);
                $alert.find('div').text(message);
                $alert.addClass('show');
            } else {
                // Create new alert
                $alert = jQuery(`
                    <div class="footer-bar-notice qsm-response-${type}">
                        <img src="${iconSrc}" alt="${type} icon" class="qsm-alert-icon">
                        <div>${message}</div>
                    </div>
                `);
                $wrapper.append($alert);
                setTimeout(() => {
                    $alert.addClass('show');
                }, 50);
            }

            // Auto-hide after 4 seconds with slide-out transition
            const alertTimeout = setTimeout(() => {
                $alert.addClass('hide'); // Add class to animate out
                const alertHideTimeout = setTimeout(() => {
                    $alert.remove();
                }, 500);
            }, 4000);
        },

        ensureAlertWrapper: function () {
            if (jQuery('.qsm-message-notice-wrap').length === 0) {
                jQuery('body').append('<div class="qsm-message-notice-wrap"></div>');
            }
        },

        // Clears a progress alert ("Loading questions...") once the work is done. Only the kit toast: the old
        // footer notice hides itself.
        clearAlerts: function () {
            jQuery('.qsm-ui-toast[data-key="qsm-admin-alert"]').remove();
        },
        selectTab: function (tab) {
            $('.qsm-tab').removeClass('nav-tab-active');
            $('.qsm-tab-content').hide();
            tab.addClass('nav-tab-active');
            tabID = tab.data('tab');
            $('.tab-' + tabID).show();
        }
    };
    $(function () {
        let optionCount = jQuery('select.question_limit_category:last option').length-1;
        let selectCount = jQuery('select.question_limit_category').length;
        if(optionCount == selectCount) {
            jQuery(".add-more-link").hide();
        }
        $('.qsm-tab').on('click', function (event) {
            event.preventDefault();
            QSMAdmin.selectTab($(this));
        });

        //show set global default potion popup
        $(document).on('click', '#qsm-blobal-settings', function () {
            MicroModal.show('qsm-global-default-popup');
        });
        $(document).on('click', '#qsm-apply-global-settings', function () {
            MicroModal.show('qsm-global-apply-default-popup');
        });

        $('#qmn_check_all').change(function () {
            $('.qmn_delete_checkbox').prop('checked', jQuery('#qmn_check_all').prop('checked'));
        });

        $('.edit-quiz-name').click(function (e) {
            e.preventDefault();
            MicroModal.show('modal-3');
        });
        $('#edit-name-button').on('click', function (event) {
            event.preventDefault();
            $('#edit-name-form').submit();
        });
        $('#sendySignupForm').submit(function (e) {
            e.preventDefault();
            var $form = $(this),
                name = $form.find('input[name="name"]').val(),
                email = $form.find('input[name="email"]').val(),
                action = 'qsm_send_data_sendy';
            $form.find('#submit').attr('disabled', true);
            $.post(ajaxurl, { name: name, email: email, nonce: qsmAdminObject.saveNonce, action: action },
                function (data) {
                    if (data) {
                        $("#status").text('');
                        if (data == "Some fields are missing.") {
                            $("#status").text(qsm_admin_messages.sendy_signup_validation.required_message);
                            $("#status").css("color", "red");
                        } else if (data == "Invalid email address.") {
                            $("#status").text(qsm_admin_messages.sendy_signup_validation.email_validation);
                            $("#status").css("color", "red");
                        } else if (data == "Invalid list ID.") {
                            $("#status").text(qsm_admin_messages.sendy_signup_validation.list_validation);
                            $("#status").css("color", "red");
                        } else if (data == "Already subscribed.") {
                            $("#status").text(qsm_admin_messages.sendy_signup_validation.already_subscribed);
                            $("#status").css("color", "red");
                        } else {
                            $("#status").text(qsm_admin_messages.sendy_signup_validation.success_message);
                            $("#status").css("color", "green");
                        }
                        $form.find('#submit').attr('disabled', false);
                    } else {
                        alert(qsm_admin_messages.sendy_signup_validation.error_message);
                    }
                }
            );
        });
        jQuery('.category_selection_random').change(function () {
            var checked_data = jQuery(this).val().toString();
            jQuery('.catergory_comma_values').val(checked_data);
        });

        function qsmToggleHighlightCorrectAnswer() {
            jQuery('fieldset#highlight_correct_answer').toggle(jQuery('#enable_quick_result_mc-1').is(':checked'));
        }
        qsmToggleHighlightCorrectAnswer();
        $(document).on('change', '#enable_quick_result_mc-1', qsmToggleHighlightCorrectAnswer);

        $(document).on('change', '#limit_category_checkbox-1', function (event) {
            if (jQuery('#limit_category_checkbox-1:checked').length > 0) {
                jQuery('#question_per_category').hide();
                jQuery('div.select-category-question-limit-maindiv').parents("tr").show();
                jQuery('.category_selection_random').parents("tr").hide();
            } else {
                jQuery('div.select-category-question-limit-maindiv').parents("tr").hide();
                jQuery('#question_per_category').show();
                if ( 0 < jQuery('#question_per_category-input').val() ) {
                    jQuery('.category_selection_random').parents("tr").show();
                }
            }
        });
        $(document).on('change', '#question_per_category-input', function (event) {
            if ( 0 < jQuery('#question_per_category-input').val() ) {
                jQuery('.category_selection_random').parents("tr").show();
            } else {
                jQuery('.category_selection_random').parents("tr").hide();
            }
        });
        jQuery(document).on('change', '#preferred-date-format-custom', function() {
            let customValue = jQuery(this).val();
            let validDateFormat = /^[djDlmnMFYy\-\/\. ,]+$/;
            if (validDateFormat.test(customValue)) {
                jQuery(this).css("border-color", "");
                jQuery('#preferred_date_format label.qsm-option-label:last input[type="radio"]').val(customValue);
            } else {
                jQuery(this).css("border-color", "#e54444");
            }
        });
        if( jQuery('#qsm-select-quiz-apply').length ) {
            $('#qsm-select-quiz-apply').multiselect({
                columns: 1,
                placeholder: qsm_admin_messages.select,
                search: true,
                selectAll: true,
                dropdownAutoWidth: false,
            });
        }
        jQuery(document).on('click','.add-more-category', function () {
            let original = jQuery('div.select-category-question-limit-maindiv');
            let lastChild = original.children().last();
            if (lastChild.hasClass('add-more-link')) {
                lastChild = lastChild.prev();
            }
            let clonedChild = lastChild.clone();
            let optionCount = jQuery('select.question_limit_category:last option').length-1;
            let selectCount = jQuery('select.question_limit_category').length+1;
            clonedChild.appendTo(original);
            if(optionCount <= selectCount) {
                jQuery(".add-more-link").hide();
            }
        });
        jQuery(document).on('click', '.delete-category-button', function() {
            if((jQuery('div.select-category-question-limit-subdiv').length) > 1){
                jQuery(this).parent('.select-category-question-limit-subdiv').remove();
            }
            let nextDiv = jQuery('.select-category-question-limit-maindiv').next('div');
            if(nextDiv.next('div.add-more-link').length === 0 ) {
                jQuery(".add-more-link").show();
            }
        });
        jQuery('.category_selection_random').multiselect( {
            columns: 1,
            placeholder: qsm_admin_messages.select_category,
            search: true,
            selectAll: true
        } );
        jQuery('.row-actions-c > .rtq-delete-result').click(function (e) {
            e.preventDefault();
            var $this = jQuery(this);
            if (confirm(qsm_admin_messages.confirm_message)) {
                var action = 'qsm_dashboard_delete_result';
                var result_id = jQuery(this).data('result_id');
                $.post(ajaxurl, { result_id: result_id, action: action, nonce: wpApiSettings.nonce  },
                    function (response) {
                        if (response.success) {
                            $this.parents('li').remove();
                            $this.parents('li').slideUp();
                        } else {
                            alert(qsm_admin_messages.error_delete_result);
                        }
                    }
                );
            }
        });
        jQuery('.load-quiz-wizard').click(function (e) {
            e.preventDefault();
            MicroModal.show('model-wizard');
            if ( jQuery(this).attr('data-formType') == 1 ) {
                jQuery(document).find('.qsm-popup input[name="form_type"][value="1"]').prop('checked', true).change();
            }
            var height = jQuery(".qsm-wizard-template-section").css("height");
            jQuery(".qsm-wizard-setting-section").css("height", height);
            if (jQuery("#accordion").length > 0) {
                var icons = {
                    header: "iconClosed",    // custom icon class
                    activeHeader: "iconOpen" // custom icon class
                };
                jQuery("#accordion").accordion({
                    collapsible: true,
                    icons: icons,
                    heightStyle: "content"
                });
                jQuery('#accordion h3.ui-accordion-header').next().slideDown();
            }
        });

        //Get the message in text tab general / variable text: both lists share this loader.
        function qsmTextTabLoadMessage($link, type) {
            const text_id = $link.attr('data-id');
            const text_label = $link.attr('data-label');
            const editorId = 'variable' === type ? 'qsm_question_text_message_variable' : 'qsm_question_text_message';
            jQuery('variable' === type ? '.select_message_variable' : '.select_message').html(text_label);
            jQuery('.quiz_text_tab').removeClass('current_' + type);
            jQuery('.qsm-custom-label-left-menu').removeClass('currentli_' + type);
            jQuery('.current_' + type).removeClass('current_' + type).removeAttr('aria-current');
            $link.addClass('current_' + type).attr('aria-current', 'true');
            $link.parent().addClass('currentli_' + type);
            jQuery('#' + text_id).show();
            jQuery('.qsm-text-main-wrap .qsm-text-tab-message-loader').show();
            jQuery.post(ajaxurl, { text_id: text_id, 'quiz_id': qsmTextTabObject.quiz_id, action: 'qsm_get_question_text_message' }, function (response) {
                const data = JSON.parse(response);
                if (data.success === true) {
                    let text_msg = data.text_message;
                    const editor = window.tinyMCE?.get(editorId);
                    if (!editor || $('#wp-' + editorId + '-wrap').hasClass('html-active')) {
                        jQuery('#' + editorId).val(text_msg);
                    } else {
                        text_msg = text_msg.replace(/\n/g, "<br>");
                        editor.setContent(text_msg);
                    }
                    jQuery('.qsm-text-allowed-variables > .qsm-text-variable-wrap').html('').html(data.allowed_variable_text);
                    qsmTextTabFilterVariables();
                    jQuery('.qsm-text-main-wrap .qsm-text-tab-message-loader').hide();
                }
            });
        }
        jQuery(document).on('click', '.quiz_text_tab_message', function () {
            qsmTextTabLoadMessage(jQuery(this), 'general');
        });
        jQuery(document).on('click', '.quiz_text_tab_message_variable', function () {
            qsmTextTabLoadMessage(jQuery(this), 'variable');
        });
        //Save the message in text tab general / variable text
        function qsmTextTabSaveMessage($button, type) {
            const editorId = 'variable' === type ? 'qsm_question_text_message_variable' : 'qsm_question_text_message';
            const nonce = jQuery('#qsm_save_text_message_nonce').val();
            const text_id = jQuery('.currentli_' + type + ' .current_' + type).data('id');
            const message = wp.editor.getContent(editorId);
            const kit = window.QSMAdminUI;
            const errorText = qsm_admin_messages.text_save_error || 'The text could not be saved. Please try again.';
            kit?.loading?.($button, true);
            jQuery.post(ajaxurl, { text_id: text_id, 'message': message, 'quiz_id': qsmTextTabObject.quiz_id, action: 'qsm_update_text_message', nonce: nonce }, function (response) {
                let data = {};
                try {
                    data = JSON.parse(response);
                } catch (err) {
                    data = {};
                }
                if (!kit?.toast) {
                    return;
                }
                if (true === data.success) {
                    kit.toast(qsm_admin_messages.text_saved || 'Text saved.');
                } else {
                    kit.toast(data.message || errorText, { type: 'error' });
                }
            }).fail(function () {
                kit?.toast?.(errorText, { type: 'error' });
            }).always(function () {
                kit?.loading?.($button, false);
            });
        }
        jQuery(document).on('click', '#qsm_save_text_message', function () {
            qsmTextTabSaveMessage(jQuery(this), 'general');
        });
        jQuery(document).on('click', '#qsm_save_text_message_variable', function () {
            qsmTextTabSaveMessage(jQuery(this), 'variable');
        });
        //On click insert the variable in the editor of the open sub-tab, where the cursor is.
        jQuery(document).on('click', '.qsm-text-allowed-variables .qsm-ui-tt-var-btn, .qsm-text-allowed-variables button.button', function () {
            const content = jQuery(this).attr('data-variable') || jQuery(this).text();
            const editorId = jQuery('#qsm_variable_text').is(':visible') ? 'qsm_question_text_message_variable' : 'qsm_question_text_message';
            const editor = window.tinyMCE?.get(editorId);
            if (editor && !editor.isHidden()) {
                editor.execCommand('mceInsertContent', false, content);
            } else {
                const $txt = jQuery('#' + editorId);
                if (!$txt.length) {
                    return;
                }
                const start = $txt[0].selectionStart;
                const end = $txt[0].selectionEnd;
                const textAreaTxt = $txt.val();
                $txt.val(textAreaTxt.substring(0, start) + content + textAreaTxt.substring(end));
                $txt[0].selectionStart = $txt[0].selectionEnd = start + content.length;
                $txt.trigger('focus');
            }
            window.QSMAdminUI?.toast?.(content + ' ' + (qsm_admin_messages.inserted || 'inserted'));
        });
        // Search the template variables of the open message.
        function qsmTextTabFilterVariables() {
            const $search = jQuery('#qsm-ui-tt-vars-search');
            if (!$search.length) {
                return;
            }
            const q = String($search.val() || '').trim().toLowerCase();
            let shown = 0;
            jQuery('.qsm-ui-tt-vars-list .qsm-ui-tt-var').each(function () {
                const text = (jQuery(this).text() + ' ' + (jQuery(this).find('.qsm-ui-tt-var-btn').attr('title') || '')).toLowerCase();
                const match = !q || text.includes(q);
                jQuery(this).prop('hidden', !match);
                shown += match ? 1 : 0;
            });
            jQuery('.qsm-ui-tt-vars-empty').prop('hidden', 0 !== shown || !q);
        }
        jQuery(document).on('input search', '#qsm-ui-tt-vars-search', qsmTextTabFilterVariables);
        //Show all the variable list
        jQuery('.qsm-show-all-variable-text').click(function (e) {
            e.preventDefault();
            MicroModal.show('show-all-variable');
            // Kit popup: start in the search box rather than on the first link (View Documentation).
            setTimeout(function () {
                jQuery('#qsm-ui-cp-vars-search-input:visible').trigger('focus');
            }, 50);
        });
        if ( "" != jQuery('#scheduled_time_end-input').val() ) {
            jQuery('#not_allow_after_expired_time label').css('opacity', '1');
            jQuery('#not_allow_after_expired_time-1').attr('disabled', false);
            jQuery('#not_allow_after_expired_time-hint').hide();
        } else {
            jQuery('#not_allow_after_expired_time label').css('opacity', '0.7');
            jQuery('#not_allow_after_expired_time-1').attr('disabled', true);
            jQuery('#not_allow_after_expired_time-hint').show();
        }
        jQuery(document).on('change', '#scheduled_time_end-input', function () {
            if ( "" != jQuery(this).val() ) {
                jQuery('#not_allow_after_expired_time label').css('opacity', '1');
                jQuery('#not_allow_after_expired_time-1').attr('disabled', false);
                jQuery('#not_allow_after_expired_time-hint').hide();
            } else {
                jQuery('#not_allow_after_expired_time label').css('opacity', '0.7');
                jQuery('#not_allow_after_expired_time-1').attr('disabled', true);
                jQuery('#not_allow_after_expired_time-hint').show();
            }
        });
        jQuery(document).on('change', '#question_from_total-input', function () {
            if ( 0 != jQuery(this).val() ) {
                jQuery('#limit_category_checkbox label, #question_per_category').css('opacity', '1');
                jQuery('#limit_category_checkbox-1').attr('disabled', false);
            } else {
                jQuery('#limit_category_checkbox label,  #question_per_category').css('opacity', '0.7');
                jQuery('#limit_category_checkbox-1').attr('disabled', true);
                jQuery('#question_per_category-input').val(0);
                jQuery('.category_selection_random').parents("tr").hide();
            }
        });
        if ( 0 != jQuery('#question_from_total-input').val() ) {
            jQuery('#limit_category_checkbox label, #question_per_category').css('opacity', '1');
            jQuery('#limit_category_checkbox-1').attr('disabled', false);
        } else {
            jQuery('#limit_category_checkbox label,  #question_per_category').css('opacity', '0.7');
            jQuery('#limit_category_checkbox-1').attr('disabled', true);
            jQuery('#question_per_category-input').val(0);
            jQuery('.category_selection_random').parents("tr").hide();
        }
        if ( !jQuery('.category_selection_random').length ) {
            jQuery('#limit_category_checkbox,  #question_per_category').hide();
        }
        jQuery(document).on('change', '#qsm-quiz-options-form_type input', function () {
            if (0 == jQuery(this).val()) {
                jQuery('#qsm-quiz-options-system').show();
            } else {
                jQuery('#qsm-quiz-options-system').hide();
            }
        });
        // Quiz Options tab: grading only applies to quizzes (as in QSM 8.x). Display only: hidden fields keep
        // their values and are still saved, and nothing on the front end reads this.
        function qsmToggleQuizGradingOptions() {
            const $tab = jQuery('.qsm_tab_content');
            const $type = $tab.find('[name="form_type"]');
            const $system = $tab.find('fieldset#system');
            if ( ! $type.length || ! $system.length ) {
                return;
            }
            const type = $type.is(':radio') ? $type.filter(':checked').val() : $type.val();
            const isQuiz = 0 == ( type || 0 );
            // Grading System row (with Score round-off): its own row in both the kit and the legacy table layout.
            const $row = $system.closest('tr').length ? $system.closest('tr') : $system.closest('.qsm-ui-setting-row');
            $row.toggle( isQuiz );
            // Only the answer-logic choice: the rest of the Answer Settings row applies to surveys and forms too.
            $tab.find('fieldset#correct_answer_logic').toggle( isQuiz && 1 != $tab.find('input[name="system"]:checked').val() );
        }
        qsmToggleQuizGradingOptions();
        jQuery(document).on('change', '.qsm_tab_content [name="form_type"], .qsm_tab_content input[name="system"]', qsmToggleQuizGradingOptions);
        $('.qsm_tab_content .qsm-opt-tr select').each(function () {
            var name = $(this).attr('name');
            var value = $(this).val();
            if ($('.' + name + '_' + value).length > 0) {
                $('.' + name + '_' + value).show();
            }
        });

        $(document).ready(function () {
            if (jQuery('.qsm-date-picker').length) {
                jQuery('.qsm-date-picker').datetimepicker({ format: 'm/d/Y H:i', step: 1});
            }
        });
        if ($('.qsm-text-label-wrapper').length > 0) {
            var element_position = $('.qsm-text-label-wrapper').offset().top;
            $(window).scroll(function () {
                var y_scroll_pos = window.pageYOffset;
                var scroll_pos_test = element_position;
                if (y_scroll_pos > scroll_pos_test) {
                    $('.qsm_text_customize_label').fadeOut('slow');
                } else {
                    $('.qsm_text_customize_label').fadeIn('slow');
                }
            });
        }
        $(document).on('click', '.qsm_text_customize_label', function () {
            $('html, body').animate({
                scrollTop: $(".qsm-text-label-wrapper").offset().top - 30
            }, 2000);
        });
        //New template design hide show
        var new_template_result_detail = $('.new_template_result_detail:checked').val();
        if (new_template_result_detail == 1) {
            qsmTemplateDetailRow($('.new_template_result_detail:checked')).hide();
        }
        $(document).on('change', '.new_template_result_detail', function () {
            if ($(this).val() == 1) {
                qsmTemplateDetailRow($(this)).hide();
            } else {
                qsmTemplateDetailRow($(this)).show();
            }
        });
        $(document).on('click', '#show-all-variable .qsm-text-template-span:not(.qsm-upgrade-popup-variable)', function (e) {
            e.preventDefault();
            let templateSpan = jQuery(this);
            let templateVariable = jQuery(this).children('.template-variable');
            var $temp = $("<input>");
            $("body").append($temp);
            $temp.val(templateVariable.text()).select();
            document.execCommand("copy");
            $temp.remove();
            var button_width = templateSpan.width();
            var button_txt = templateSpan.html()
            templateSpan.css('width', button_width);
            templateSpan.text('').html('<span class="popup-copied-des"><span class="dashicons dashicons-yes"></span> ' + qsm_admin_messages.copied + '</span>');
            setTimeout(function () {
                templateSpan.css('width', 'auto');
                templateSpan.html(button_txt);
            }, 1000);
        });

        $(document).on('click', ' .qsm-active-addons .no_addons_installed a', function (e) {
            $('.qsm-addon-anchor-left .qsm-install-addon a').trigger('click');
        });
        $(document).on('click', '.qsm-addon-anchor-left .qsm-install-addon a', function (e) {
            e.preventDefault();
            var href = $(this).attr('href');
            $('.qsm-addon-anchor-left .qsm-install-addon').find('a').removeClass('active');
            $(this).addClass('active');
            $('.qsm-addon-setting-wrap .qsm-primary-acnhor').hide();
            $(href).show();
            if (href == '#qsm_add_addons') {
                $('.qsm-add-addon').css('display', 'inline-block');
            } else {
                $('.qsm-add-addon').css('display', 'none');
            }
        });
        $(document).on('click', '.qsm-addon-anchor-left .qsm-add-addon a', function (e) {
            e.preventDefault();
            var href = $(this).attr('href');
            $('.qsm-addon-anchor-left .qsm-add-addon').find('a').removeClass('active');
            $(this).addClass('active');
            $('.qsm-addon-setting-wrap .qsm_popular_addons').hide();
            $(href).show();
        });
        // opens media library o set featured image for quiz
        $(document).on('click', '#set_featured_image', function (e) {
            var button = $(this);
            e.preventDefault();
            custom_uploader = wp.media({
                title: qsm_admin_messages.set_feature_img,
                library: {
                    type: 'image'
                },
                button: {
                    text: qsm_admin_messages.use_img // button label text
                },
                multiple: false
            }).on('select', function () { // it also has "open" and "close" events
                var attachment = custom_uploader.state().get('selection').first().toJSON();
                button.prev().val(attachment.url);
                button.nextAll('.qsm_featured_image_preview').attr('src', attachment.url);
            }).open();
        });

        $(document).on('click', '#qsm-set-theme-feature-image', function (e) {
            var button = $(this);
            e.preventDefault();
            custom_uploader = wp.media({
                title: qsm_admin_messages.set_feature_img,
                library: {
                    type: 'image'
                },
                button: {
                    text: qsm_admin_messages.use_img // button label text
                },
                multiple: false
            }).on('select', function () { // it also has "open" and "close" events
                let attachment = custom_uploader.state().get('selection').first().toJSON();
                button.parents('.quiz_style_tab_content').find('.quiz_featured_image').val(attachment.url).trigger('input');
            }).open();
        });

        $(document).on('click', '.qsm-image-btn', function (e) {
            let button = $(this);
            e.preventDefault();
            custom_uploader = wp.media({
                title: qsm_admin_messages.set_feature_img,
                library: {
                    type: 'image'
                },
                button: {
                    text: qsm_admin_messages.use_img // button label text
                },
                multiple: false
            }).on('select', function () { // it also has "open" and "close" events
                let attachment = custom_uploader.state().get('selection').first().toJSON();
                button.prev('.qsm-image-input').val(attachment.url);
            }).open();
        });

        // opens media library o set background image for quiz
        $(document).on('click', '.set_background_image', function (e) {
            let button = $(this);
            e.preventDefault();
            custom_uploader = wp.media({
                title: qsm_admin_messages.set_bg_img,
                library: {
                    type: 'image'
                },
                button: {
                    text: qsm_admin_messages.use_img // button label text
                },
                multiple: false
            }).on('select', function () { // it also has "open" and "close" events
                let attachment = custom_uploader.state().get('selection').first().toJSON();
                button.prev('.quiz_background_image').val(attachment.url);
            }).open();
        });

        //theme option setting image start
        $(document).on('click', '.quiz-theme-option-image-button', function (e) {
            let button = $(this);
            e.preventDefault();
            custom_uploader = wp.media({
                library: {
                    type: 'image'
                },
                button: {
                    text: qsm_admin_messages.use_img // button label text
                },
                multiple: false
            }).on('select', function () { // it also has "open" and "close" events
                let attachment = custom_uploader.state().get('selection').first().toJSON();
                button.prev('.quiz-theme-option-image-input').val(attachment.url);
                button.next('.qsm-theme-option-image').fadeIn();
                button.hide();
                button.next('.qsm-theme-option-image').find('.quiz-theme-option-image-thumbnail').attr('src', attachment.url);
            }).open();
        });
        jQuery(document).on('click', '.qsm-theme-option-image-remove', function () {
            let button = $(this);
            button.parents('.qsm-theme-option-image').nextAll( ".qsm-theme-option-image-default" ).show();
            button.parents('.qsm-theme-option-image').hide();
            button.parents('.qsm-theme-option-image').prevAll('.quiz-theme-option-image-input').val("");
            button.parents('.qsm-theme-option-image').prevAll('.quiz-theme-option-image-button').fadeIn();

        });
        jQuery(document).on('click', '.qsm-theme-option-image-default', function () {
            let button = $(this);
            let default_img = $(this).data( "default" );
            button.prevAll('.qsm-theme-option-image').show();
            button.prevAll('.qsm-theme-option-image').find(".quiz-theme-option-image-thumbnail").attr( "src", default_img );
            button.prevAll('.quiz-theme-option-image-input').val(default_img);
            $(this).hide();

        });
        //theme option setting image end

        $(document).on('change', '.qsm_page_qmn_global_settings  input[name="qsm-quiz-settings[form_type]"]', function () {
            if ( 0 == $(this).val() ) {
                // The field row is a <tr> on the legacy layout and a kit setting row on the new one.
                $('.global_setting_system').closest('tr, .qsm-ui-setting-row').show();
                $("#qsm-correct-answer-logic").show();
            } else {
                $('.global_setting_system').closest('tr, .qsm-ui-setting-row').hide();
                $("#qsm-correct-answer-logic").hide();
            }
        });
        $(document).on('change', '.global_setting_system input[name="qsm-quiz-settings[system]"]', function () {
            if ( 1 != $(this).val() && 0 == $('.qsm_page_qmn_global_settings  input[name="qsm-quiz-settings[form_type]"]:checked').val() ) {
                $("#qsm-correct-answer-logic").show();
            } else {
                $("#qsm-correct-answer-logic").hide();
            }
        });
        $('.qsm_page_qmn_global_settings  input[name="qsm-quiz-settings[form_type]"]:checked').trigger('change');
        $('.global_setting_system input[name="qsm-quiz-settings[system]"]:checked').trigger('change');
        jQuery(document).on('click', '.qsm-select-all-deleted-result', function () {
            $('.qsm-deleted-result-checkbox').prop('checked', $(this).prop('checked'));
            qsmToolsSyncSelected($(this).closest('form'));
        });
        jQuery(document).on('click', '.qsm-select-all-deleted-question', function () {
            $('.qsm-deleted-question-checkbox').prop('checked', $(this).prop('checked'));
            qsmToolsSyncSelected($(this).closest('form'));
        });
        jQuery(document).on('change', '.qsm-deleted-result-checkbox, .qsm-deleted-question-checkbox', function () {
            qsmToolsSyncSelected($(this).closest('form'));
        });
        // Tools > Deleted Questions / Deleted Results: "N selected" next to Delete Selected, which needs a selection.
        function qsmToolsSyncSelected($form) {
            let $boxes = $form.find('.qsm-deleted-result-checkbox, .qsm-deleted-question-checkbox');
            let count = $boxes.filter(':checked').length;
            let $label = $form.find('[data-qsm-tools-selected]');
            let all = $form.find('.qsm-select-all-deleted-result, .qsm-select-all-deleted-question').get(0);
            if (all) {
                all.checked = count > 0 && count === $boxes.length;
                all.indeterminate = count > 0 && count < $boxes.length;
            }
            $boxes.each(function () {
                $(this).closest('tr').toggleClass('is-selected', this.checked);
            });
            $label.text(String(1 === count ? $label.attr('data-one') : $label.attr('data-many')).replace('%s', count)).prop('hidden', 0 === count);
            $form.find('.qsm-tools-delete-selected-questions, .qsm-tools-delete-selected-results').prop('disabled', 0 === count);
        }
        $('#qsm-tools-delete-questions-form, #qsm-tools-delete-results-form').each(function () {
            qsmToolsSyncSelected($(this));
        });

        jQuery(document).on('click', '.qsm-tools-delete-all-questions, .qsm-tools-delete-selected-questions', function (e) {
            e.preventDefault();
            MicroModal.show('qsm-delete-questions-tools-page-popup');
            $('.qsm-tools-page-delete-questions-message').html($(this).data('message'));
            $('.qsm-tools-delete-questions-action-name').val($(this).data('actiontype'));
        });

        jQuery(document).on('click', '.qsm-delete-questions-tools-page-btn', function () {
            let deleteForm = $("#qsm-tools-delete-questions-form");
            deleteForm.submit();
        });

        jQuery(document).on('click', '.qsm-tools-delete-all-results, .qsm-tools-delete-selected-results', function (e) {
            e.preventDefault();
            MicroModal.show('qsm-delete-results-tools-page-popup');
            $('.qsm-tools-page-delete-results-message').html($(this).data('message'));
            $('.qsm-tools-delete-results-action-name').val($(this).data('actiontype'));
        });

        jQuery(document).on('click', '.qsm-delete-results-tools-page-btn', function () {
            let deleteForm = $("#qsm-tools-delete-results-form");
            deleteForm.submit();
        });

        // Tools > Deleted Quiz: confirm before the permanent delete. form.submit() drops the clicked
        // button, so its name goes in as a hidden field (the handler checks qsm_delete_permanent_quiz).
        jQuery(document).on('click', '.qsm-tools-delete-permanent-quiz', function (e) {
            if ('undefined' === typeof MicroModal || !$('#qsm-delete-quiz-tools-page-popup').length) {
                return;
            }
            e.preventDefault();
            MicroModal.show('qsm-delete-quiz-tools-page-popup');
        });

        jQuery(document).on('click', '.qsm-delete-quiz-tools-page-btn', function () {
            let restoreForm = $('#qsm-tools-restore-quiz-form');
            restoreForm.find('input[name="qsm_delete_permanent_quiz"]').remove();
            restoreForm.append($('<input>', { type: 'hidden', name: 'qsm_delete_permanent_quiz', value: '1' }));
            restoreForm.submit();
        });

    });

    $(document).on('click', '#the-list .qsm-quiz-proctor-addon', function (e) {
        e.preventDefault();
        MicroModal.show('modal-proctor-quiz');
    });

    jQuery(document).on('click', '#btn_export', function (e) {
        e.preventDefault();
        jQuery.ajax({
            type: 'POST',
            url: ajaxurl,
            data: {
                action: "qsm_export_data",
                nonce: qsm_tools_page.nonce,
            },
            success: function (response) {
                /*
                 * Make CSV downloadable
                 */
                var d = new Date();

                var month = d.getMonth() + 1;
                var day = d.getDate();
                var output = d.getFullYear() + '-' + (('' + month).length < 2 ? '0' : '') + month + '-' + (('' + day).length < 2 ? '0' : '') + day;
                var downloadLink = document.createElement("a");
                var fileData = ['\ufeff' + response];

                var blobObject = new Blob(fileData, {
                    type: "text/csv;charset=utf-8;"
                });

                var url = URL.createObjectURL(blobObject);
                downloadLink.href = url;
                downloadLink.download = "export_" + output + ".csv";
                /*
                 * Actually download CSV
                 */
                document.body.appendChild(downloadLink);
                downloadLink.click();
                document.body.removeChild(downloadLink);
            },
            error: function (errorThrown) {
                if (window.QSMAdminUI && QSMAdminUI.toast) {
                    QSMAdminUI.toast(errorThrown.statusText || qsm_admin_messages.error, { type: 'error' });
                } else {
                    alert(errorThrown);
                }
            }
        });
    });

    // Tools > Audit Trail: clear all logs after the kit confirm (the browser confirm() when the popup isn't on the page).
    const qsmClearAuditLogs = function ($button) {
        $button.addClass('is-loading').prop('disabled', true);
        jQuery.ajax({
            type: 'POST',
            url: ajaxurl,
            data: {
                action: "qsm_clear_audit_data",
                nonce: qsm_tools_page.nonce,
            },
            success: function (response) {
                location.reload();
            },
            error: function (errorThrown) {
                $button.removeClass('is-loading').prop('disabled', false);
                if (window.QSMAdminUI && QSMAdminUI.toast) {
                    QSMAdminUI.toast(errorThrown.statusText || qsm_admin_messages.error, { type: 'error' });
                } else {
                    alert(errorThrown);
                }
            }
        });
    };
    jQuery(document).on('click', '#btn_clear_logs', function (e) {
        e.preventDefault();
        if ('undefined' !== typeof MicroModal && jQuery('#qsm-clear-audit-tools-page-popup').length) {
            MicroModal.show('qsm-clear-audit-tools-page-popup');
            return;
        }
        if (confirm(qsm_tools_page.qsm_delete_audit_logs)) {
            qsmClearAuditLogs(jQuery(this));
        }
    });
    jQuery(document).on('click', '.qsm-clear-audit-tools-page-btn', function (e) {
        e.preventDefault();
        qsmClearAuditLogs(jQuery(this));
    });

    jQuery('.qsm_audit_data').click(function (e) {
        e.preventDefault();
        MicroModal.show('qsm_fetch_audit_data');
        var qsm_get_setting_data = jQuery(this).attr('data-auditid');
        let qsm_audit_text = qsm_get_setting_data;
        try {
            qsm_audit_text = JSON.stringify(JSON.parse(qsm_get_setting_data), null, 2);
        } catch (err) {}
        // Audit data can hold visitor-submitted values: insert as text, never as HTML.
        jQuery('.qsm_setting__data').empty().append(jQuery('<p>').text(qsm_audit_text));
    });

    jQuery(document).on('click', '.qsm-toggle-box-handle', function (e) {
        e.preventDefault();
        var parent = jQuery(this).parent('.qsm-toggle-box');
        var content = parent.find('.qsm-toggle-box-content');
        if (content.is(":visible")) {
            content.hide();
            parent.removeClass('opened');
        } else {
            content.show();
            parent.addClass('opened');
        }
    });

    // Extensions page: All Addons / Installed switch (kit pill tabs; the old list markup used li > a).
    const qsmShowAddonSection = function ( section ) {
        const $links = jQuery('.custom-addon-upper [data-section]');
        $links.removeClass('current').attr('aria-selected', 'false');
        $links.filter('[data-section="' + section + '"]').addClass('current').attr('aria-selected', 'true');
        jQuery('#qsm_installed_addons').toggle('all' !== section);
        jQuery('#qsm_add_addons').toggle('all' === section);
    };
    jQuery(document).on('click', '.custom-addon-upper [data-section]', function (e) {
        e.preventDefault();
        qsmShowAddonSection( 'all' === jQuery(this).data('section') ? 'all' : 'install' );
    });

    jQuery(document).on('click', '.custom-explore-addon', function (e) {
        e.preventDefault();
        qsmShowAddonSection( 'all' );
    });

    jQuery(document).on('click', '.qsm-help-tab-handle', function (e) {
        e.preventDefault();
        jQuery('.qsm-help-tab-dropdown-list').toggleClass('opened');
    });

    $(document).mouseup(function (e) {
        var link = $(".qsm-help-tab-handle");
        var container = $(".qsm-help-tab-dropdown-list");
        if (!link.is(e.target) && !container.is(e.target) && container.has(e.target).length === 0) {
            container.removeClass('opened');
        }
    });
}(jQuery));

//quiz options style tab
jQuery('.quiz_style_tab').click(function (e) {
    e.preventDefault();
    let current_id = jQuery(this).attr('data-id');
    // Global Settings sub-tabs are role="tab": keep aria-selected in step with .current.
    jQuery('.qsm-ui-gs-subtabs .quiz_style_tab, .qsm-ui-cf-subtabs .quiz_style_tab, .qsm-ui-opt-subtabs .quiz_style_tab, .qsm-ui-st-subtabs .quiz_style_tab').attr({ 'aria-selected': 'false', tabindex: '-1' });
    jQuery(this).filter('[role="tab"]').attr({ 'aria-selected': 'true', tabindex: '0' });
    jQuery('.quiz_style_tab').removeClass('current');
    jQuery('.qsm-custom-label-left-menu').removeClass('currentli');
    jQuery(this).addClass('current');
    jQuery('.quiz_style_tab_content').hide();
    jQuery('#' + current_id).show();
});
// Global Settings rows are kit setting rows (.qsm-ui-setting-row); the old layout used table rows.
function qsmTemplateDetailRow($input) {
    return $input.closest('tr, .qsm-ui-setting-row').next('tr, .qsm-ui-setting-row');
}
// Global Settings sub-tabs and the Extensions switch: arrow keys (mirrored in RTL), Home and End move between tabs and open them.
jQuery(document).on('keydown', '.qsm-ui-gs-subtabs [role="tab"], .qsm-ui-cf-subtabs [role="tab"], .qsm-ui-tt-subtabs [role="tab"], .qsm-ui-opt-subtabs [role="tab"], .qsm-ui-st-subtabs [role="tab"], .qsm-ui-addons-switch [role="tab"]', function (e) {
    const $tabs = jQuery(this).closest('[role="tablist"]').find('[role="tab"]');
    const index = $tabs.index(this);
    const rtl = 'rtl' === jQuery('html').attr('dir');
    const next = { ArrowRight: rtl ? -1 : 1, ArrowLeft: rtl ? 1 : -1 }[e.key];
    let target = null;
    if (next) {
        target = (index + next + $tabs.length) % $tabs.length;
    } else if ('Home' === e.key) {
        target = 0;
    } else if ('End' === e.key) {
        target = $tabs.length - 1;
    } else if ('Enter' === e.key || ' ' === e.key) {
        target = index;
    }
    if (null === target) {
        return;
    }
    e.preventDefault();
    $tabs.eq(target).trigger('click').trigger('focus');
});
//quiz options text tab custom label
jQuery('.quiz_text_tab_custom').click(function (e) {
    e.preventDefault();
    let current_id = jQuery(this).attr('data-id');
    jQuery('.quiz_text_tab_custom').removeClass('current');
    jQuery('.qsm-custom-label-left-menu').removeClass('currentli');
    jQuery(this).addClass('current');
    jQuery(this).parent().addClass('currentli');
    jQuery('.quiz_style_tab_content').hide();
    jQuery('#' + current_id).show();
});
//quiz text tab
jQuery('.quiz_text_tab').click(function (e) {
    e.preventDefault();
    var current_id = jQuery(this).attr('data-id');
    // Text tab sub-tabs are role="tab": keep aria-selected in step with .current.
    jQuery('.qsm-ui-tt-subtabs .quiz_text_tab').attr({ 'aria-selected': 'false', tabindex: '-1' });
    jQuery(this).filter('[role="tab"]').attr({ 'aria-selected': 'true', tabindex: '0' });
    jQuery('.quiz_text_tab').removeClass('current');
    jQuery(this).addClass('current');
    jQuery('.quiz_text_tab_content').hide();
    jQuery("#postbox-container-1").show();
    if(current_id == 'qsm_general_text'){ jQuery(".current_general")[0].click();}
    if(current_id == 'qsm_variable_text'){  jQuery(".current_variable")[0].click();}
    if(current_id == 'qsm_custom_label'){ jQuery("#postbox-container-1").css("display", "none");}
    jQuery('#' + current_id).show();
    jQuery('.qsm-text-tab-description').hide();
    jQuery('.qsm-text-tab-description[data-id="' + current_id + '"]').show();
    jQuery(document).trigger('qsm_quiz_text_tab_after', [current_id]);
});
if (jQuery('body').hasClass('admin_page_mlw_quiz_options') || jQuery('body').hasClass('qsm_page_qmn_global_settings')){
    let current_id = jQuery(this).attr('data-id'); 
    if(current_id == 'qsm_general_text'){ jQuery(".current_general")[0].click();}
    if(current_id == 'qsm_variable_text'){ jQuery(".current_variable")[0].click();}
    if (window.location.href.indexOf('tab=style') > 0) {
        function mlw_qmn_theme(theme) {
            document.getElementById('save_quiz_theme').value = theme;
            jQuery("div.mlw_qmn_themeBlockActive").toggleClass("mlw_qmn_themeBlockActive");
            jQuery("#mlw_qmn_theme_block_" + theme).toggleClass("mlw_qmn_themeBlockActive");
        }

        jQuery(document).ready(function () {
            jQuery(document).on('click', '.qsm-activate-theme', function () {
                jQuery(this).parents('.theme-wrapper').find('input[name=quiz_theme_id]').prop("checked", true);
            });
            jQuery(document).on('input', '.quiz_featured_image', function () {
                if(jQuery(this).val() == '') {
                    jQuery('.qsm_featured_image_preview').attr('src', qsm_admin_messages.feature_img_placeholder);
                } else {
                    jQuery('.qsm_featured_image_preview').attr('src', jQuery(this).val());
                }
                // Style tab > Featured Image (New UI): show the image or the Upload Image button.
                jQuery(this).closest('.qsm-ui-st-featured').toggleClass('is-set', '' !== jQuery(this).val());
            });
            jQuery(document).on('click', '.qsm-ui-st-featured-rmv', function (e) {
                e.preventDefault();
                jQuery(this).closest('.qsm-ui-st-featured').find('.quiz_featured_image').val('').trigger('input');
            });
            jQuery(document).on('click', '.filter-links a', function () {
                let current_id = jQuery(this).attr('data-id');
                jQuery(this).parents('.filter-links').find('li a').each(function () {
                    jQuery(this).removeClass('current');
                });
                jQuery(this).addClass('current');
                jQuery(this).parents('#qsm_themes').find('.themes-container').children('div').each(function () {
                    if (jQuery(this).hasClass(current_id)) {
                        jQuery(this).show();
                    } else {
                        jQuery(this).hide();
                    }
                });
            })

            let $themeBrowser = jQuery(".quiz_style_tab_content#theme-browser");
            if ($themeBrowser.length) {
                let $themesContainer = $themeBrowser.find(".themes-container");
                if ($themesContainer.length) {
                    let $themesWrapper = $themesContainer.children();
                    let $themesTarget = $themeBrowser.find(".themes.wp-clearfix");
                    if ($themesTarget.length) {
                        $themesWrapper.appendTo($themesTarget); // Moves instead of appending
                    }
                    $themesContainer.remove();
                }
            }
        });
    }
    const processTemplates = function ( data, allowedTypes, updateOptions = false, updateType = '' ) {
        if ( !Array.isArray( data ) ) return;
        data.forEach( function ( filteredRow, key ) {
            if ( allowedTypes.includes( filteredRow.template_type ) ) {
                filteredRow.indexid = key;
                QSMAdminResultsAndEmail.addTemplateRow( filteredRow );
                if ( updateOptions ) {
                    QSMAdminResultsAndEmail.updateMyTemplateOptions( filteredRow, updateType );
                }
            }
        } );
    };
    if ( window.location.href.indexOf('tab=emails') > 0 || window.location.href.indexOf('tab=results-pages') > 0 || window.location.href.indexOf('tab=quiz-default-template') > 0 ) {
        QSMAdminResultsAndEmail = {
            insertTemplate: async function (button, data) {
                try {
                    button.prop('disabled', true);
                    const response = await jQuery.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: data,
                        beforeSend: function () {
                            button.text(qsm_admin_messages.add_process);
                        }
                    });
                    jQuery(document).find('.qsm-no-templates-row').remove();
                    if (response.success) {
                        return response;
                    } else {
                        return { success: false, message: response.message || 'Unknown error' };
                    }
                } catch (error) {
                    return { success: false, message: error.message };
                } finally {
                    button.prop('disabled', false);
                    button.text(qsm_admin_messages.add_more);
                }
            },
            headerLinks: function ( link, templateType ) {
                jQuery(document).find('.qsm-'+templateType+'-page-tmpl-header-links').removeClass('active');
                link.addClass("active");
                jQuery(document).find('.qsm-'+templateType+'-page-template-common').hide();
                jQuery(document).find('.qsm-'+templateType+'-'+link.data('tab')+'-template-container').show();
            },
            addTemplateRow: function ( data ) {
                let template = wp.template('qsm-my-template-rows');
                let templateType = data.template_type.replace('global_', '');
                let tableSelector = '.qsm-' + templateType + '-my-template-container .qsm-my-templates-table-body';
                jQuery(tableSelector).append(template(data));
            },
            loadMyTemplates: function ( type, isDefaultContext = false ) {
                if ( isDefaultContext ) {
                    if ( type === 'result' && typeof qsmDefaultResultsObject !== 'undefined' ) {
                        processTemplates( qsmDefaultResultsObject.my_tmpl_data, ['global_result'], true, 'global_result' );
                        return;
                    }
                    if ( type === 'email' && typeof qsmDefaultEmailsObject !== 'undefined' ) {
                        processTemplates( qsmDefaultEmailsObject.my_tmpl_data, ['global_email'], true, 'global_email' );
                        return;
                    }
                    return;
                }

                if ( type === 'result' && typeof qsmResultsObject !== 'undefined' ) {
                    processTemplates( qsmResultsObject.my_tmpl_data, ['result', 'global_result'] );
                    return;
                }
                if ( type === 'email' && typeof qsmEmailsObject !== 'undefined' ) {
                    processTemplates( qsmEmailsObject.my_tmpl_data, ['email', 'global_email'] );
                    return;
                }
            },
            updateMyTemplateOptions: function( newTemplate, type ) {
                let $selectBox;
                if ( type === 'email' ) {
                    $selectBox = jQuery('.qsm-email .qsm-to-replace-page-template');
                } else if ( type === 'result' ) {
                    $selectBox = jQuery('.results-page .qsm-to-replace-page-template');
                } else if ( type === 'global_email' ) {
                    $selectBox = jQuery('[data-template-type="global_email"] .qsm-to-replace-page-template');
                } else if ( type === 'global_result' ) {
                    $selectBox = jQuery('[data-template-type="global_result"] .qsm-to-replace-page-template');
                } else {
                    $selectBox = jQuery('.qsm-to-replace-page-template');
                }
                $selectBox.append(
                    jQuery('<option>', {
                        value: newTemplate.id,
                        text: newTemplate.template_name
                    })
                );
            },
            closePreviewModel: function ( popupId ){
                MicroModal.close(popupId);
                jQuery('#'+popupId).removeClass('is-open');
                jQuery('#'+popupId).attr('aria-hidden', true);
            },
            addDefaultTemplateOptions: function (type) {
                let objectName = type === 'email' ? 'qsmDefaultEmailsObject' : 'qsmDefaultResultsObject';
                let templateType = 'global_' + type;
                let $selectBox = jQuery('[data-template-type="' + templateType + '"] .qsm-to-replace-page-template');
                
                $selectBox.empty();
                $selectBox.append('<option value="">'+qsm_admin_messages.select_template+'</option>');
                
                if (window[objectName] !== undefined && Array.isArray(window[objectName].my_tmpl_data)) {
                    jQuery.each(window[objectName].my_tmpl_data, function(key, value) {
                        if (value.template_type === templateType) {
                            $selectBox.append(jQuery('<option>', {
                                value: value.id,
                                text: value.template_name
                            }));
                        }
                    });
                }
                
                $selectBox.select2({
                    placeholder: qsm_admin_messages.select_template,
                    allowClear: true,
                    initSelection: function(e, cb) { }
                });
            },

        };

        jQuery(document).ready(function () {

            jQuery(document).on('click', '.qsm-save-page-template-button', async function (e) {
                e.preventDefault();
                const button = jQuery(this);
                const templateWrap = button.parents('.qsm-insert-template-wrap');
                const templateName = templateWrap.find('.qsm-insert-page-template-title').val().trim();
                const selectedTemplateId = templateWrap.find('.qsm-to-replace-page-template').val();
                const uniqueId = button.data('id');
                const templateType = button.parents('.qsm-insert-page-template-anchor').data('template-type');
                const isDefaultContext = button.data('context') === 'default';
                let nonce;
                let editor;
                if (isDefaultContext) {
                    if (templateType == 'global_result') {
                        editor = tinymce.get('default_result_template');
                        nonce = qsmDefaultResultsObject.add_tmpl_nonce;
                    } else if (templateType == 'global_email') {
                        editor = tinymce.get('default_email_template');
                        nonce = qsmDefaultEmailsObject.add_tmpl_nonce;
                    }
                } else {
                    if (templateType == 'result') {
                        editor = tinymce.get('results-page-' + (uniqueId));
                        nonce = qsmResultsObject.add_tmpl_nonce;
                    } else if (templateType == 'email') {
                        editor = tinymce.get('email-template-' + (uniqueId));
                        nonce = qsmEmailsObject.add_tmpl_nonce;
                    }
                }
                
                if (!editor) {
                    QSMAdmin.displayAlert(qsm_admin_messages.confirm_message, 'error');
                    return;
                }

                const templateContent = editor.getContent().trim();
                const isReplace = jQuery('input[name="qsm-template-action"]:checked').val() === 'replace';

                // Validation
                if (isReplace && !selectedTemplateId) {
                    QSMAdmin.displayAlert(qsm_admin_messages.no_template_selected, 'error');
                    return;
                }

                if (!isReplace && !templateName) {
                    QSMAdmin.displayAlert(qsm_admin_messages.empty_template_name, 'error');
                    return;
                }

                if (!templateContent) {
                    console.log(qsm_admin_messages.empty_template_content);
                    QSMAdmin.displayAlert(qsm_admin_messages.empty_template_content, 'error');
                    return;
                }

                const data = {
                    action: 'qsm_insert_quiz_template',
                    template_name: isReplace ? '' : templateName,
                    template_id: isReplace ? selectedTemplateId : null,
                    template_type: templateType,
                    template_content: templateContent,
                    nonce: nonce,
                };

                try {
                    const response = await QSMAdminResultsAndEmail.insertTemplate(button, data);
                    if (response.success) {
                        if (isReplace) {
                            if (isDefaultContext) {
                                if (templateType == 'global_result' && typeof qsmDefaultResultsObject !== 'undefined') {
                                    qsmDefaultResultsObject.my_tmpl_data.forEach((tmpl, index) => {
                                        if (tmpl.id == selectedTemplateId) {
                                            qsmDefaultResultsObject.my_tmpl_data[index] = response.data;
                                        }
                                    });
                                } else if (templateType == 'global_email' && typeof qsmDefaultEmailsObject !== 'undefined') {
                                    qsmDefaultEmailsObject.my_tmpl_data.forEach((tmpl, index) => {
                                        if (tmpl.id == selectedTemplateId) {
                                            qsmDefaultEmailsObject.my_tmpl_data[index] = response.data;
                                        }
                                    });
                                }
                            } else {
                                if (templateType == 'result') {
                                    qsmResultsObject.my_tmpl_data.forEach((tmpl, index) => {
                                        if (tmpl.id == selectedTemplateId) {
                                            qsmResultsObject.my_tmpl_data[index] = response.data;
                                        }
                                    });
                                } else if (templateType == 'email') {
                                    qsmEmailsObject.my_tmpl_data.forEach((tmpl, index) => {
                                        if (tmpl.id == selectedTemplateId) {
                                            qsmEmailsObject.my_tmpl_data[index] = response.data;
                                        }
                                    });
                                }
                            }
                            QSMAdmin.displayAlert(qsm_admin_messages.template_updated, 'success');
                        } else {
                            let response_data = response.data;
                            if (isDefaultContext) {
                                if (templateType == 'global_result' && typeof qsmDefaultResultsObject !== 'undefined') {
                                    response_data.indexid = qsmDefaultResultsObject.my_tmpl_data.length == 0 ? 0 : qsmDefaultResultsObject.my_tmpl_data.length;
                                    qsmDefaultResultsObject.my_tmpl_data.push(response_data);
                                    QSMAdminResultsAndEmail.updateMyTemplateOptions(response_data, 'global_result');
                                    QSMAdminResultsAndEmail.addTemplateRow(response_data);
                                } else if (templateType == 'global_email' && typeof qsmDefaultEmailsObject !== 'undefined') {
                                    response_data.indexid = qsmDefaultEmailsObject.my_tmpl_data.length == 0 ? 0 : qsmDefaultEmailsObject.my_tmpl_data.length;
                                    qsmDefaultEmailsObject.my_tmpl_data.push(response_data);
                                    QSMAdminResultsAndEmail.updateMyTemplateOptions(response_data, 'global_email');
                                    QSMAdminResultsAndEmail.addTemplateRow(response_data);
                                }
                            } else {
                                if (templateType == 'result') {
                                    response_data.indexid = qsmResultsObject.my_tmpl_data.length == 0 ? 0 : qsmResultsObject.my_tmpl_data.length;
                                    qsmResultsObject.my_tmpl_data.push(response_data);
                                    QSMAdminResultsAndEmail.updateMyTemplateOptions(response_data, 'result');
                                    QSMAdminResultsAndEmail.addTemplateRow(response_data);
                                } else if (templateType == 'email') {
                                    response_data.indexid = qsmEmailsObject.my_tmpl_data.length == 0 ? 0 : qsmEmailsObject.my_tmpl_data.length;
                                    qsmEmailsObject.my_tmpl_data.push(response_data);
                                    QSMAdminResultsAndEmail.updateMyTemplateOptions(response_data, 'email');
                                    QSMAdminResultsAndEmail.addTemplateRow(response_data);
                                }
                            }
                            QSMAdmin.displayAlert(qsm_admin_messages.template_added, 'success');
                            templateWrap.find('.qsm-insert-page-template-title').val('');
                        }
                    }
                } catch (error) {
                    console.error('An error occurred during template saving:', error.message);
                    QSMAdmin.displayAlert(qsm_admin_messages.template_save_error, 'error');
                }
            });

            jQuery(document).on('change', '.qsm-insert-template-action', function () {
                const isReplace = jQuery(this).val() === 'replace';
                jQuery('.qsm-insert-page-template-title').toggle(!isReplace);
                jQuery('.qsm-to-replace-page-template-wrap').toggle(isReplace);
                jQuery('.qsm-insert-template-response').text('');
            });
            jQuery(document).on('click', '.qsm-insert-page-template-anchor', function (e) {
                let templateWrap = jQuery(this).find('.qsm-insert-template-wrap');
                let radioButtons = jQuery(this).find('input[type="radio"][name="qsm-template-action"]');
                if (!radioButtons.is(':checked')) {
                    radioButtons.filter('[value="new"]').prop('checked', true).trigger('change');
                }
                jQuery('.qsm-settings-box-details, .qsm-more-settings-box-details').hide();
                if (!templateWrap.is(':visible')) {
                    templateWrap.show();
                }
            });

            jQuery(document).on('click', '.qsm-view-templates-list', function (e) {
                e.preventDefault();
                let templateType = jQuery(this).data('type');
                if(templateType == 'result') {
                    let resultPageIndex = jQuery(this).parents('.qsm-template-btn-group').parents('.results-page').find('.results-page-show').data('result-page');
                    jQuery("#qsm-result-page-templates-content").attr('data-result-page', resultPageIndex);

                    if(typeof qsmDefaultResultsObject !== 'undefined'){
                        jQuery(document).find('.qsm-result-my-template-container').hide();
                    }
                } else if(templateType == 'email') {
                    let emailPageValue = jQuery(this).parents('.qsm-template-btn-group').parents('.qsm-email').find('.email-show').data('email-page');
                    jQuery("#qsm-email-page-templates-content").attr('data-email-page', emailPageValue);

                    if(typeof qsmDefaultEmailsObject !== 'undefined'){
                        jQuery(document).find('.qsm-email-my-template-container').hide();
                    }
                }
                // Strip 'global_' prefix if present to match modal ID
                let modalType = templateType.replace('global_', '');
                MicroModal.show('qsm-'+modalType+'-page-templates');
            });

            jQuery(document).on('click', '.qsm-preview-template-image-close', function (e) {
                let type = jQuery(this).data('type');
                jQuery('.qsm-preview-'+type+'-page-template-container').hide();
                jQuery('.qsm-'+type+'-page-template-container').show();
                jQuery(this).hide();
            });

            jQuery(document).on('click', 'a.qsm-result-page-template-remove-button, a.qsm-email-page-template-remove-button, a.qsm-global_email-page-template-remove-button, a.qsm-global_result-page-template-remove-button', async function (e) {
                e.preventDefault();
                const button = jQuery(this);
                // Kit confirm where the page has one (quiz Emails tab), the browser confirm() elsewhere.
                if (!button.data('qsmConfirmed')) {
                    let asked = qsmKitConfirm({
                        title: qsm_admin_messages.template_delete_title,
                        message: qsm_admin_messages.confirmDeleteTemplate,
                        button: qsm_admin_messages.template_delete_button
                    }, function () {
                        button.data('qsmConfirmed', true).trigger('click');
                    });
                    if (asked) {
                        return;
                    }
                    if (!confirm(qsm_admin_messages.confirmDeleteTemplate)) {
                        return;
                    }
                }
                button.removeData('qsmConfirmed');
                const templateId = button.data('id');
                let type = button.data('type');
                let nonce;
                if (type === 'global_email') { type = 'email'; }
                else if (type === 'global_result') { type = 'result'; }
                if (type === 'result') { 
                    if (typeof qsmDefaultResultsObject !== 'undefined') {
                        nonce = qsmDefaultResultsObject.remove_tmpl_nonce; 
                    } else if (typeof qsmResultsObject !== 'undefined') {
                        nonce = qsmResultsObject.remove_tmpl_nonce;
                    }
                } else if (type === 'email') { 
                    if (typeof qsmDefaultEmailsObject !== 'undefined') {
                        nonce = qsmDefaultEmailsObject.remove_tmpl_nonce;
                    } else if (typeof qsmEmailsObject !== 'undefined') {
                        nonce = qsmEmailsObject.remove_tmpl_nonce;
                    }
                } else {
                    console.error("Unknown template type.");
                    return;
                }
                button.prop('disabled', true);
                const loader = jQuery('<div class="qsm-spinner-loader"></div>');
                button.after(loader);
                try {
                    const response = await jQuery.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'qsm_remove_my_templates',
                            id: templateId,
                            nonce: nonce,
                        }
                    });
                    if (response.success) {
                        console.log(response.data.message);
                        setTimeout(function () {
                            button.closest('tr').fadeOut('slow', function () {
                                jQuery(this).remove();
                            });
                        }, 1000);
                    } else {
                        console.error(response.data.message || "Failed to remove the template.");
                    }
                } catch (error) {
                    console.error("AJAX request failed:", error);
                } finally {
                    loader.remove();
                    button.prop('disabled', false);
                }
            });
        });
    }
}

jQuery(document).ready(function () {
    jQuery(document).on('click', '.qsm-customize-color-settings', function (e) {
        e.preventDefault();
        let modalId = jQuery(this).data('modal-id');
        if ( modalId == undefined ) {
            MicroModal.show('qsm-theme-color-settings');
        } else {
            MicroModal.show('qsm-theme-color-settings-' + modalId);
        }
        if (jQuery('.qsm-color-field').length > 0) {
            jQuery('.qsm-color-field').wpColorPicker();
            jQuery('.qsm-color-field').each(function () {
                if (jQuery(this).attr('data-label')) {
                    jQuery(this).parents('.wp-picker-container').find('.wp-color-result-text').html( jQuery(this).attr('data-label') );
                }
            });

        }
    });
});

//QSM - Quizzes/Surveys Page

(function ($) {
    $('#qsm-upgrade-popup-opener').on( 'click', function (event) {
        event.preventDefault();
        let modalName = $(this).data('popup');
        MicroModal.show( modalName );
    });
    $("input[name='total_user_tries']").on("change", function() {
        $("input[name='limit_email_based_submission']").prop('disabled', +$(this).val() <= 0);
        $("#limit_email_based_submission").css('opacity', +$(this).val() <= 0 ? 0.5 : 1);
    }).trigger('change');
    $("input[name='limit_email_based_submission']").on("change", function() {
        if ( $(this).prop('checked') ) {
            $("#limit_email_based_submission").find(".qsm-opt-desc").show();
        } else {
            $("#limit_email_based_submission").find(".qsm-opt-desc").hide();
        }
    }).trigger('change');

    if (jQuery('body').hasClass('post-type-qsm_quiz')) {

        $('#new_quiz_button_two').on('click', function (event) {
            event.preventDefault();
            MicroModal.show('modal-2');
        });
        $(document).on('click', '.qsm-wizard-noquiz', function (event) {
            event.preventDefault();
            $('#new_quiz_button').trigger('click');
        });
        $(document).on('click', '#new_quiz_button', function (e) {
            e.preventDefault();
            MicroModal.show('model-wizard');
            var height = jQuery(".qsm-wizard-template-section").css("height");
            jQuery(".qsm-wizard-setting-section").css("height", height);
            if (jQuery("#accordion").length > 0) {
                var icons = {
                    header: "iconClosed", // custom icon class
                    activeHeader: "iconOpen" // custom icon class
                };
                jQuery("#accordion").accordion({
                    collapsible: true,
                    icons: icons,
                    heightStyle: "content"
                });
                jQuery('#accordion h3.ui-accordion-header').next().slideDown();
            }
        });

        // New UI list: WordPress prints " — " before the status; the status is a badge here, so drop the dash.
        if ($('body').hasClass('qsm-ui-quiz-list')) {
            $('#the-list .column-title strong').contents().filter(function () {
                return 3 === this.nodeType && /^\s*[—–-]\s*$/.test(this.nodeValue) && $(this).next('.post-state').length;
            }).remove();
        }
        // New UI list: click the shortcode chip to copy it; its tooltip reads "Copied!" for a moment.
        $(document).on('click', 'body.qsm-ui-quiz-list .qsm-ql-sc-code[data-qsm-ql-copy]', function (event) {
            event.preventDefault();
            var $chip = $(this);
            var text = $chip.attr('data-qsm-ql-copy');
            var done = function () {
                var tip = $chip.data('qsmTip') || $chip.attr('data-qsm-ui-tip');
                $chip.data('qsmTip', tip).attr('data-qsm-ui-tip', $chip.attr('data-tip-done')).addClass('is-copied').trigger('qsm-ui-tip');
                clearTimeout($chip.data('qsmTimer'));
                $chip.data('qsmTimer', setTimeout(function () {
                    $chip.attr('data-qsm-ui-tip', tip).removeClass('is-copied').trigger('qsm-ui-tip');
                }, 1600));
            };
            var fallback = function () {
                var $tmp = $('<textarea readonly>').val(text).css({ position: 'fixed', top: '-1000px' }).appendTo('body');
                $tmp.get(0).select();
                try {
                    if (document.execCommand('copy')) {
                        done();
                    }
                } catch (e) {}
                $tmp.remove();
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(done, fallback);
            } else {
                fallback();
            }
        });
        $('#show_import_export_popup').on('click', function (event) {
            event.preventDefault();
            MicroModal.show('modal-export-import');
        });
        $(document).on('change', '.qsm_tab_content select:not(.qsm-woo-result-related-products, .qsm-woo-email-related-products), #quiz_settings_wrapper select', function () {
            var name = $(this).attr('name');
            var value = $(this).val();
            $('.qsm_hidden_tr').hide();
            if ($('.' + name + '_' + value).length > 0) {
                $('.' + name + '_' + value).show();
            }
        });

        $(document).on('click', '#the-list .qsm-action-link-delete', function (event) {
            event.preventDefault();
            var dataid = $(this).data('id');
            var dataname = $(this).data('name');
            $('#delete_quiz_id').val(dataid + 'QID');
            $('#delete_quiz_name').val(dataname);
            MicroModal.show('modal-5');
        });
        $(document).on('click', '#the-list .qsm-action-link-duplicate', function (event) {
            event.preventDefault();
            var dataid = $(this).data('id');
            $('#duplicate_quiz_id').val(dataid + 'QID');
            MicroModal.show('modal-4');
        });
        $(document).on('click', '#the-list .qsm-action-link-reset', function (event) {
            event.preventDefault();
            var dataid = $(this).data('id');
            $('#reset_quiz_id').val(dataid);
            MicroModal.show('modal-1');
        });
        $('#reset-stats-button').on('click', function (event) {
            event.preventDefault();
            $('#reset_quiz_form').submit();
        });
        $('#duplicate-quiz-button').on('click', function (event) {
            event.preventDefault();
            $('#duplicate-quiz-form').submit();
        });
        $('#delete-quiz-button').on('click', function (event) {
            event.preventDefault();
            $('#delete-quiz-form').submit();
        });

        $(document).on('click', '.post-type-qsm_quiz #doaction, .post-type-qsm_quiz #doaction2', function (event) {
            event.preventDefault();
            if ($("#bulk-action-selector-top").val() == "delete_pr" || $("#bulk-action-selector-bottom").val() == "delete_pr") {
                MicroModal.show('modal-bulk-delete');
            } else {
                $('#posts-filter').submit();
            }
        });
        $(document).on('click', '.qsm-list-shortcode-view', function (e) {
            e.preventDefault();
            var embed_text = $(this).siblings('.sc-embed').text();
            var link_text = $(this).siblings('.sc-link').text();
            let embed_url = $(this).siblings('.sc-embed-iframe').text().trim();
            $('#sc-shortcode-model-text').val(embed_text);
            $('#sc-shortcode-model-text-link').val(link_text);
            $('#sc-embed-iframe-text').val(embed_url);
            MicroModal.show('modal-6');
        });
        $(document).on('click', '#sc-copy-shortcode', function () {
            var copyText = document.getElementById("sc-shortcode-model-text");
            copyText.select();
            document.execCommand("copy");
        });
        $(document).on('click', '#sc-copy-shortcode-link', function () {
            var copyText = document.getElementById("sc-shortcode-model-text-link");
            copyText.select();
            document.execCommand("copy");
        });
        $(document).on('click', '#sc-copy-embed-iframe', function () {
            let copyText = document.getElementById("sc-embed-iframe-text");
            copyText.select();
            document.execCommand("copy");
            let $btn = $(this);
            $btn.addClass('qsm-copied');
            setTimeout(function () { $btn.removeClass('qsm-copied'); }, 1500);
        });
        $('#bulk-delete-quiz-button').on('click', function (event) {
            event.preventDefault();
            if ($("#bult-delete-quiz-form input[name='qsm_delete_question_from_qb']").is(":checked")) {
                $("<input>", {
                    "type": "hidden",
                    "name": "qsm_delete_question_from_qb",
                    "value": "1"
                }).appendTo("#posts-filter");
            }
            if ($("#bult-delete-quiz-form input[name='qsm_delete_from_db']").is(":checked")) {
                $("<input>", {
                    "type": "hidden",
                    "name": "qsm_delete_from_db",
                    "value": "1"
                }).appendTo("#posts-filter");
            }
            $('#posts-filter').submit();
        });
    }
}(jQuery));

function qsm_is_substring_in_array( text, array ) {
    return array.some(function(item) {
        return text.includes(item);
    });
}
(function ($) {
    if (jQuery('body').hasClass('post-type-qsm_quiz') || jQuery('body').hasClass('toplevel_page_qsm_dashboard') || jQuery('body').hasClass('qsm_page_qsm_create_quiz_page')) {
        $('#create-quiz-button').on('click', function (event) {
            event.preventDefault();
            if ($('#new-quiz-form').find('.quiz_name').val() === '') {
                $('#new-quiz-form').find('.quiz_name').addClass('qsm-required');
                $('.qsm-wizard-wrap[data-show="quiz_settings"]').trigger('click');
                $('#new-quiz-form').find('.quiz_name').focus();
                return;
            }
            $('#new-quiz-form').submit();
        });

        //Hide/show the wizard quiz options
        $(document).on('change', '#quiz_settings select', function () {
            var value = $(this).val();
            if (value == 0) {
                jQuery(this).closest('.input-group').next('.input-group').show();
            } else {
                jQuery(this).closest('.input-group').next('.input-group').hide();
            }
        });

        //Show the menus on widget click
        $(document).on('click', '.qsm-new_menu_tab_items li', function (e) {
            $('.qsm-new_menu_tab_items li').removeClass('active');
            $(this).addClass('active');
            $('.qsm-new-menu-elements').hide();
            var id = $(this).attr('data-show');
            $('#' + id).show();
            e.preventDefault();
        });

        $(document).on('click', '.qsm-wizard-wrap', function (e) {
            $('.qsm-wizard-menu .qsm-wizard-wrap').removeClass('active');
            $(this).addClass('active');
            $('.qsm-new-menu-elements').hide();
            var id = $(this).attr('data-show');
            $('#' + id).fadeIn()
            $('#modal-2-content').scrollTop(0);
            switch (id) {
                case 'select_themes':
                    $('#model-wizard .qsm-popup__footer #prev-theme-button').hide();
                    $('#model-wizard .qsm-popup__footer #prev-quiz-button').hide();
                    $('#model-wizard .qsm-popup__footer #next-quiz-button').show();
                    $('#model-wizard .qsm-popup__footer #create-quiz-button').hide();
                    $('#model-wizard .qsm-popup__footer #choose-addons-button').hide();
                    break;
                case 'quiz_settings':
                    $('#model-wizard .qsm-popup__footer #prev-theme-button').show();
                    $('#model-wizard .qsm-popup__footer #prev-quiz-button').hide();
                    $('#model-wizard .qsm-popup__footer #next-quiz-button').hide();
                    $('#model-wizard .qsm-popup__footer #create-quiz-button').hide();
                    $('#model-wizard .qsm-popup__footer #choose-addons-button').show();
                    break;
                case 'addons_list':
                    $('#model-wizard .qsm-popup__footer #prev-theme-button').hide();
                    $('#model-wizard .qsm-popup__footer #prev-quiz-button').show();
                    $('#model-wizard .qsm-popup__footer #next-quiz-button').hide();
                    $('#model-wizard .qsm-popup__footer #create-quiz-button').show();
                    $('#model-wizard .qsm-popup__footer #choose-addons-button').hide();
                    break;
                default:
                    $('#model-wizard .qsm-popup__footer #prev-theme-button').hide();
                    $('#model-wizard .qsm-popup__footer #prev-quiz-button').hide();
                    $('#model-wizard .qsm-popup__footer #next-quiz-button').show();
                    $('#model-wizard .qsm-popup__footer #create-quiz-button').hide();
                    $('#model-wizard .qsm-popup__footer #choose-addons-button').hide();
                    break;
            }
            e.preventDefault();
        });
        $(document).on('click', '#model-wizard .qsm-popup__footer #prev-theme-button', function (e) {
            $('.qsm-wizard-wrap[data-show="select_themes"]').trigger('click');
            e.preventDefault();
        });
        $(document).on('click', '#model-wizard .qsm-popup__footer #prev-quiz-button', function (e) {
            $('.qsm-wizard-wrap[data-show="quiz_settings"]').trigger('click');
            e.preventDefault();
        });
        $(document).on('click', '#model-wizard .qsm-popup__footer #choose-addons-button', function (e) {
            $('.qsm-wizard-wrap[data-show="addons_list"]').trigger('click');
            e.preventDefault();
        });
        $(document).on('click', '#model-wizard .qsm-popup__footer #next-quiz-button', function (e) {
            $('.qsm-wizard-wrap[data-show="quiz_settings"]').trigger('click');
            e.preventDefault();
        });
        $(document).on('click', '.theme-sub-menu li', function (e) {
            e.preventDefault();
            var id = $(this).children('a').attr('data-show');
            $('.theme-sub-menu li').removeClass('active');
            $(this).addClass('active');
            $('.theme-wrap').hide();
            $('#' + id).show();
        });
        $(document).on('click', '#downloaded_theme .theme-wrapper:not(.market-theme)', function (e) {
            e.preventDefault();
            $('#downloaded_theme .theme-wrapper').removeClass('active');
            $('#downloaded_theme .theme-wrapper').find('.theme-name').stop().fadeTo('slow', 0);
            $(this).find('input[name="quiz_theme_id"]').prop("checked", true);
            $(this).addClass('active');
            $(this).find('.theme-name').stop().fadeTo('slow', 1);
            if ($(this).find('input[name="quiz_theme_id"]').val() == 0) {
                $('#model-wizard .featured_image').hide();
                $('#model-wizard .featured_image .quiz_featured_image').val('');
                $('#model-wizard #quiz_settings #pagination').val(0).parents('.input-group').hide();
                $('#model-wizard #quiz_settings #progress_bar-0').prop('checked', true).parents('.input-group').hide();
                $('#model-wizard #quiz_settings #enable_pagination_quiz-0').prop('checked', true).parents('.input-group').hide();
                $('#model-wizard #quiz_settings #disable_scroll_next_previous_click-0').prop('checked', true).parents('.input-group').hide();
            } else {
                $('#model-wizard .featured_image').show();
                $('#model-wizard #quiz_settings #pagination').val(1).parents('.input-group').show();
                $('#model-wizard #quiz_settings #progress_bar-1').prop('checked', true).parents('.input-group').show();
                $('#model-wizard #quiz_settings #enable_pagination_quiz-1').prop('checked', true).parents('.input-group').show();
                $('#model-wizard #quiz_settings #disable_scroll_next_previous_click-1').prop('checked', true).parents('.input-group').show();
            }
        });

        $(document).on('mouseover', '#downloaded_theme .theme-wrapper, #browse_themes .theme-wrapper', function (e) {
            e.preventDefault();
            if (!$(this).hasClass('active')) {
                $(this).find('.theme-name').stop().fadeTo('slow', 1);
            }
        });

        $(document).on('mouseout', '#downloaded_theme .theme-wrapper, #browse_themes .theme-wrapper', function (e) {
            e.preventDefault();
            if (!$(this).hasClass('active')) {
                $(this).find('.theme-name').stop().fadeTo('slow', 0);
            }
        });

        $(document).find('#select_themes .theme-actions').remove();

    }
}(jQuery));

// The "Database update required" notice for multiple categories lives in js/qsm-admin-notices.js:
// it shows on every admin page, and this file loads on QSM screens only (QSM_Admin_Assets).


/**
 * Pin a template-rendered <textarea>'s current value before wp.editor.initialize().
 *
 * With quicktags on, wp.editor.initialize() moves the textarea into a new wrapper. WordPress'
 * wp-emoji MutationObserver sees it added and runs twemoji over it, replacing each emoji in the
 * textarea's text node with an <img>. A textarea's value is its child TEXT only, so the emoji
 * vanish before TinyMCE reads them, and the next save writes them out of the DB. Setting the
 * value from script marks it dirty, which detaches it from later child-node changes.
 * Only bites when the browser fails WP's emoji support test (twemoji loaded), e.g. WP 7.1 / Emoji 17.
 */
function qsmPinTextareaValue( id ) {
    const $textarea = jQuery( '#' + id );
    $textarea.val( $textarea.val() );
}

function qsmConvertContentToShortcode( contentToConvert ){
    let updatedContent = contentToConvert
    .replace(/\[qsm([^\]]*)\](.*?)\[\/qsm([^\]]*)\]/gs, function(match, attributes, content, closingAttributes) {
        return `<qsmextrashortcodetag>[qsm${attributes}]</qsmextrashortcodetag>&nbsp;${content}<qsmextrashortcodetag>[\/qsm${closingAttributes}]</qsmextrashortcodetag>&nbsp;`;
    });
    return updatedContent;
}
//TinyMCE slash command auto suggest
(function ($) {
    if (jQuery('body').hasClass('admin_page_mlw_quiz_options') || jQuery('body').hasClass('qsm_page_qmn_global_settings')) {
        if ( window.location.href.indexOf('tab=emails') > 0 || window.location.href.indexOf('tab=results-pages') > 0 || window.location.href.indexOf('tab=contact') > 0 || window.location.href.indexOf('tab=quiz-default-template') > 0 ) {
            function addTinyMceAutoSuggestion() {
                if ( 'undefined' !== typeof tinymce && null !== tinymce && 'undefined' !== typeof qsm_admin_messages &&  null !== qsm_admin_messages ) {
                    tinymce.PluginManager.add('qsmslashcommands', function(editor) {
                        //Add stylesheet
                        editor.settings.extended_valid_elements = 'qsmvariabletag,qsmextrashortcodetag';
                        editor.settings.custom_elements = '~qsmvariabletag,~qsmextrashortcodetag';
                        editor.settings.content_style = 'qsmvariabletag, qsmextrashortcodetag { color: #1E1E1E; background: #DCEDFA; margin: 0 3px; padding: 5px 8px; font-family: Arial, Helvetica, sans-serif;font-size: 12px;border-top: 1px solid #fff; line-height: 2.3; } qsmvariabletag:hover, qsmextrashortcodetag:hover{ border: 1px solid #3858e9; background-color: #fff; box-shadow: 0px 4px 4px 0px #00000033; }';
                        //Auto complete commands
                        let commands = [];
                        for (let qsm_var_group in qsm_admin_messages.qsm_variables) {
                            if ( qsm_admin_messages.qsm_variables.hasOwnProperty( qsm_var_group ) ) {
                                for (let qsm_var_item in qsm_admin_messages.qsm_variables[qsm_var_group]) {
                                    if ( qsm_admin_messages.qsm_variables[qsm_var_group].hasOwnProperty( qsm_var_item ) ) {
                                        let cname = qsm_var_item.replace(/\W/g, '');
                                        cname = cname.replace(/_/g, ' ').toLowerCase();
                                        commands.push(
                                            {
                                                name:cname,
                                                value: qsm_var_item,
                                                description:qsm_admin_messages.qsm_variables[qsm_var_group][qsm_var_item],
                                                group: qsm_var_group,

                                            }
                                        )
                                    }
                                }
                            }
                         }

                        //Show autocomplete modal
                        function showAutocomplete( editor, clear =false ) {
                            removeAutocomplete( editor, clear );
                            let autocomplete = document.createElement('div');
                            autocomplete.className = 'qsm-autocomplete';
                            let newCommand = commands;
                            //Get search
                            let qsm_search =  editor.getContainer().getAttribute('qsm_search');
                            if ( 'undefined' !== typeof qsm_search && null !== qsm_search && '' !== qsm_search ) {
                                if ( false === clear ) {
                                    qsm_search = qsm_search.toLowerCase();
                                    newCommand = commands.filter(suggestion =>
                                        suggestion.name.toLowerCase().startsWith( qsm_search )
                                    );
                                }
                            } else {
                                qsm_search = '';
                            }

                            // Create a container div for the input and label
                            let inputContainer = document.createElement('div');
                            inputContainer.className = 'qsm-autocomplete-input-container'; // Add a class for styling if needed

                            // Create a label element
                            let inputLabel = document.createElement('label');
                            inputLabel.for = 'searchInput';
                            inputLabel.textContent = 'Search:';

                            // Create the input element
                            let searchInput = document.createElement('input');
                            searchInput.type = 'text';
                            searchInput.id = 'searchInput'; // Link this id with the label
                            searchInput.placeholder = 'Type to search...';
                            searchInput.className = 'qsm-autocomplete-search-input'; // Add a class for styling if needed

                            // Append the label and input to the container
                            inputContainer.appendChild(inputLabel);
                            inputContainer.appendChild(searchInput);

                            // Append the container to the autocomplete div
                            autocomplete.appendChild(inputContainer);

                            if ( 0 < newCommand.length ) {
                                let var_group = [];
                                newCommand.forEach(function (command, key) {
                                    //Add Group Name
                                    if ( -1 == var_group.indexOf( command.group ) ) {
                                        var_group.push( command.group );
                                        let item_group = document.createElement('div');
                                        item_group.className = 'qsm-autocomplete-item-group';
                                        item_group.textContent = command.group;
                                        autocomplete.appendChild(item_group);
                                    }
                                    //Add Item
                                    var item = document.createElement('div');
                                    if (0 == key) {
                                        item.classList.add('qsm-autocomplete-item-active');
                                    }
                                    item.classList.add('qsm-autocomplete-item');
                                    item.setAttribute('title', command.description);
                                    item.setAttribute('variable', command.name);
                                    item.innerHTML = "<span class='qsm-autocomplete-item-title'>%" + command.name + "%</span><span class='qsm-autocomplete-item-description'>" + command.description + "</span>";
                                    item.onclick = function() {
                                        for (let i = 0; i <= qsm_search.length; i++) {
                                            editor.execCommand('Delete');
                                        }
                                        editor.execCommand('mceInsertContent', false, command.value
                                            .replace(/%([^%]+)%/g, '&nbsp;<qsmvariabletag>$1</qsmvariabletag>&nbsp;')
                                            .replace(/\[qsm[^\]]*\](.*?)\[\/qsm[^\]]*\]/gs, '<qsmextrashortcodetag>$1</qsmextrashortcodetag>&nbsp;')
                                        );
                                        autocomplete.remove();
                                        editor.getContainer().setAttribute('qsm_search', '');
                                        editor.qsmShowAutocomplete = false;
                                    };
                                    autocomplete.appendChild(item);
                                });
                            } else {
                                //No Variable Found
                                let item_group = document.createElement('div');
                                item_group.className = 'qsm-autocomplete-no-item';
                                item_group.textContent = qsm_admin_messages.no_variables;
                                autocomplete.appendChild(item_group);
                            }
                            //Add autocomplete modal
                            editor.getContainer().appendChild(autocomplete);
                            editor.qsmShowAutocomplete = true;
                        }

                        //Remove autocomplete modal
                        function removeAutocomplete( editor, clear = true ) {
                            //Remove auto complete
                            let autocomplete =  editor.getContainer().querySelector('.qsm-autocomplete');
                            if ( 'undefined' !== typeof autocomplete && null !== autocomplete  ) {
                                autocomplete.remove();
                            }
                            if ( true === clear ) {
                            let qsm_search =  editor.getContainer().getAttribute('qsm_search');
                                if ( 'undefined' !== typeof qsm_search && null !== qsm_search && '' !== qsm_search ) {
                                    editor.getContainer().setAttribute('qsm_search', '');
                                }
                            }
                            editor.qsmShowAutocomplete = false;
                        }

                        //on keydowm inside editor
                        editor.on('keydown', function (e) {

                            if (e.keyCode === 13) {
                                let selection = editor.selection;
                                let range = selection.getRng();
                                let tagText = range.startContainer.parentNode.textContent;
                                let nodeName = range.startContainer.parentNode.nodeName.toLowerCase();
                                if ( (nodeName === 'qsmvariabletag' || nodeName === 'qsmextrashortcodetag') && range.startOffset === tagText.length ) {
                                  let newParagraph = editor.dom.create('p');
                                  editor.dom.insertAfter(newParagraph, range.startContainer.parentNode);
                                  range.setStartAfter(newParagraph);
                                  range.collapse(true);
                                  selection.setRng(range);
                                  e.preventDefault();
                                }
                            }

                            if (e.keyCode === 191 && e.ctrlKey === false && e.altKey === false && e.shiftKey === false) {
                              // "/" key pressed, trigger autocomplete
                              showAutocomplete( editor, true );
                            } else if ( 'undefined' !== typeof editor.qsmShowAutocomplete && null !== editor.qsmShowAutocomplete && true === editor.qsmShowAutocomplete ) {
                             //Prepare search word if autocomplete modal is visible
                              let keyCode = e.keyCode;
                              let isAlphanumeric = (keyCode >= 48 && keyCode <= 57) || (keyCode >= 65 && keyCode <= 90) || (keyCode >= 97 && keyCode <= 122);
                               if (  isAlphanumeric || 8 == keyCode ) {
                                    let qsm_search =  editor.getContainer().getAttribute('qsm_search');
                                    if ( 'undefined' === typeof qsm_search || null === qsm_search ) {
                                        qsm_search = '';
                                    }
                                    //Remove autocomplete modal if press backspace to remove slash
                                    if ( '' == qsm_search && 8 == keyCode ) {
                                        removeAutocomplete( editor );
                                    } else {
                                        if ( 8 == keyCode ) {
                                            //backspace remove last character
                                            qsm_search = qsm_search.slice(0, -1);
                                        } else {
                                            qsm_search += e.key;
                                        }
                                         editor.getContainer().setAttribute('qsm_search', qsm_search);

                                        showAutocomplete(editor);
                                    }
                                }
                                if (40 === e.keyCode) {
                                    let active_item = jQuery('.qsm-autocomplete-item-active');
                                    jQuery('.qsm-autocomplete-item').removeClass('qsm-autocomplete-item-active');
                                    if (active_item.length) {
                                        active_item.next('.qsm-autocomplete-item').addClass('qsm-autocomplete-item-active');
                                    } else {
                                        jQuery('.qsm-autocomplete-item:first').addClass('qsm-autocomplete-item-active');
                                    }
                                    e.preventDefault();
                                }

                                if (38 === e.keyCode) {
                                    let active_item = jQuery('.qsm-autocomplete-item-active');
                                    jQuery('.qsm-autocomplete-item').removeClass('qsm-autocomplete-item-active');
                                    if (active_item.length) {
                                        active_item.prev('.qsm-autocomplete-item').addClass('qsm-autocomplete-item-active');
                                    } else {
                                        jQuery('.qsm-autocomplete-item:last').addClass('qsm-autocomplete-item-active');
                                    }
                                    e.preventDefault();
                                }
                                if ( 13 == e.keyCode ) {
                                    if (jQuery('.qsm-autocomplete-item-active').length) {
                                        jQuery('.qsm-autocomplete-item-active').click();
                                        e.preventDefault();
                                    }
                                }
                            }

                        });

                        editor.on('paste', function (event) {
                            let clipboardData = (event.originalEvent || event).clipboardData;
                            let pastedValue = clipboardData.getData('text');
                            let variables = commands.map(function(item) {
                                return item.value;
                            });
                            if (variables.includes(pastedValue) || /\[qsm[^\]]*\](.*?)\[\/qsm[^\]]*\]/gs.test(pastedValue)) {
                                event.preventDefault();
                                // Replace the variable tags and qsm shortcodes correctly
                                let updatedContent = pastedValue.replace(/%([^%]+)%/g, '&nbsp;<qsmvariabletag>$1</qsmvariabletag>&nbsp;');  // Handle %variable%
                                updatedContent = qsmConvertContentToShortcode(updatedContent);
                                editor.execCommand('mceInsertContent', false, updatedContent);
                            }
                        });

                        // Stop multiple times registering click event
                        $(document).off('click', '.qsm-slashcommand-variables-button').on('click', '.qsm-slashcommand-variables-button', function(e) {
                            e.preventDefault();
                            let id = $(this).data('id');
                            let editor = tinymce.get(id);
                            let contentToInsert = '/';
                            editor.focus();
                            editor.selection.setContent(contentToInsert);
                            showAutocomplete(editor, true);
                        });

                        $(document).off('input', '.qsm-autocomplete-search-input').on('input', '.qsm-autocomplete-search-input', function () {
                            let query = $(this).val().toLowerCase(); // Get the current input value and convert to lowercase
                            let hasResults = false;

                            $('.qsm-autocomplete-item').each(function () {
                                let title = $(this).attr('variable').toLowerCase(); // Get the title attribute of the current item
                                if (title.includes(query)) {
                                    $(this).show(); // Show items that match the query
                                    hasResults = true; // At least one item matches
                                } else {
                                    $(this).hide(); // Hide items that don't match
                                }
                            });

                            // Check for the "no items" message
                            let noItemElement = $(this).parents('.qsm-autocomplete').find('.qsm-autocomplete-no-item');

                            if (hasResults) {
                                noItemElement.remove(); // Remove the "no items" message if results are found
                                $(this).parents('.qsm-autocomplete').find('.qsm-autocomplete-item-group').show();
                            } else if (noItemElement.length === 0) { // Append only if it doesn't already exist
                                let item_group = document.createElement('div');
                                item_group.className = 'qsm-autocomplete-no-item';
                                item_group.textContent = qsm_admin_messages.no_variables;
                                $(this).parents('.qsm-autocomplete').append(item_group);
                                $(this).parents('.qsm-autocomplete').find('.qsm-autocomplete-item-group').hide();
                            }
                        });
                    });
                }
            }
            addTinyMceAutoSuggestion();

            $( document ).on( 'click', '.qsm-extra-shortcode-popup', function( e ) {
                e.preventDefault();
                MicroModal.show('modal-extra-shortcodes');
            } );

            $( document ).on( 'click', '.qsm-webhooks-pricing-popup', function( e ) {
                if ( $(e.target).closest('.qsm-webhooks-pricing-popup-details').length ) {
                    return; // Allow default link behavior
                }
                e.preventDefault();
                MicroModal.show('modal-qsm-webhooks');
            } );

            jQuery(document).on('qsm_after_add_result_block', function(event, conditions, page, redirect, total) {
                let $matchingElement = $(`#results-page-${total}`);
                let $button = $matchingElement.parents('.results-page-show').find('.qsm-result-editor-custom-button');
                $button.attr('data-id', total - 1);
            });

            jQuery(document).on('qsm_after_add_email_block', function(event, conditions, to, subject, content, replyTo, total) {
                let $matchingElement = $(`#email-template-${total}`);
                let $button = $matchingElement.parents('.email-show').find('.qsm-email-editor-custom-button');
                $button.attr('data-id', total - 1);
            });
        }
    }
}(jQuery));

// QSM - Admin Stats Page
(function ($) {
    if (jQuery('body').hasClass('qsm_page_qmn_stats')) {
        const graph_canvas = document.getElementById("graph_canvas");
        // Add-on stats tabs have no Core chart.
        if (!graph_canvas || 'undefined' === typeof Chart || 'undefined' === typeof qsm_admin_stats) {
            return;
        }
        if (window.stats_graph instanceof Chart) {
            window.stats_graph.destroy();
        }
        // Colours come from the admin UI kit tokens on the page wrapper; the fallbacks are the kit's values.
        const kit = window.getComputedStyle(graph_canvas.closest('.qsm-ui') || document.documentElement);
        const token = function (name, fallback) {
            const value = kit.getPropertyValue(name).trim();
            return value || fallback;
        };
        const line_color = token('--qsm-blue', '#315efb');
        const grid_color = token('--qsm-line-soft', '#edf0f5');
        const text_color = token('--qsm-muted', '#657188');
        const graph_ctx = graph_canvas.getContext("2d");
        window.stats_graph = new Chart(graph_ctx, {
            type: 'line',
            data: {
                labels: qsm_admin_stats.labels,
                datasets: [{
                    label: qsm_admin_messages.quiz_submissions, // Name the series
                    data: qsm_admin_stats.value, // Specify the data values array
                    fill: false,
                    borderColor: line_color, // Add custom color border (Line)
                    backgroundColor: line_color, // Add custom color background (Points and Fill)
                    borderWidth: 2, // Specify bar border width
                    pointRadius: 3,
                    tension: 0.25
                }]
            },
            options: {
                responsive: true, // Instruct chart js to respond nicely.
                maintainAspectRatio: false, // Add to prevent default behaviour of full-width/height
                plugins: {
                    legend: { labels: { color: text_color } }
                },
                scales: {
                    x: { grid: { color: grid_color }, ticks: { color: text_color } },
                    y: { beginAtZero: true, grid: { color: grid_color }, ticks: { color: text_color, precision: 0 } }
                }
            }
        });
    }
}(jQuery));


/**
 * QSM - Contact Form
 */

var QSMContact;
(function ($) {
    if (jQuery('body').hasClass('admin_page_mlw_quiz_options')) {
        if (window.location.href.indexOf('tab=contact') > 0) {

            QSMContact = {
                load: function () {
                    if ($.isArray(qsmContactObject.contactForm) && qsmContactObject.contactForm.length > 0) {
                        $.each(qsmContactObject.contactForm, function (i, val) {
                            QSMContact.addField(val);
                        });
                    }
                },
                addField: function (fieldArray) {
                    let template = wp.template('qsm-contact-form-field');

                    $('.contact-form').append(template(fieldArray));

                    $('.qsm-contact-form-field').each(function () {
                        QSMContact.hideShowSettings($(this));
                    });
                    setTimeout(QSMContact.removeNew, 250);
                },
                removeNew: function () {
                    $('.qsm-contact-form-field').removeClass('new');
                },
                duplicateField: function (linkClicked) {
                    let fieldArray = QSMContact.prepareFieldData(linkClicked.parents('.qsm-contact-form-field'));
                    QSMContact.addField(fieldArray);
                },
                deleteField: function (field) {
                    let parent = field.parents('.qsm-contact-form-field');
                    parent.addClass('deleting');
                    setTimeout(function () {
                        parent.remove();
                    }, 250);
                },
                newField: function () {
                    let fieldArray = {
                        label: '',
                        type: 'text',
                        answers: [],
                        required: false,
                        hide_label: false,
                        use_default_option: false,
                        use: '',
                        enable: true,
                        is_default: false
                    };
                    jQuery(document).trigger('qsm_add_contact_field', [fieldArray]);
                    QSMContact.addField(fieldArray);
                },
                prepareFieldData: function (field) {
                    var fieldArray = {
                        label: field.find('.label-control').val(),
                        type: field.find('.type-control').val(),
                        required: field.find('.qsm-required-control').prop('checked'),
                        hide_label: field.find('.qsm-hide-label-control').prop('checked'),
                        use_default_option: field.find('.qsm-use-default-control').prop('checked'),
                        use: field.find('.use-control').val() || field.find('.label-control').val().toLowerCase(),
                        enable: field.find('.enable-control').prop('checked'),
                    };
                    /**
                     * Store Other settings
                     */
                    field.find('.qsm-contact-form-field-settings :input').each(function () {
                        var inputName = $(this).attr('name');
                        if (!inputName) {
                            return; // e.g. the panel's Done button
                        }
                        var inputVal = $(this).val();
                        if ('checkbox' == $(this).attr('type')) {
                            inputVal = $(this).prop('checked');
                        }
                        fieldArray[inputName] = inputVal;
                    });
                    return fieldArray;
                },
                save: function () {
                    QSMAdmin.displayAlert(qsm_admin_messages.saving_contact_fields, 'info');
                    let contactFields = $('.qsm-contact-form-field');
                    var contactForm = [];
                    var contactEach;
                    $.each(contactFields, function (i, val) {
                        contactEach = QSMContact.prepareFieldData($(this));
                        contactForm.push(contactEach);
                    });

                    var settings = {};
                    $('#contactformsettings input').each(function () {
                        if ('checkbox' == $(this).attr('type')) {
                            settings[$(this).attr('name')] = ($(this).prop('checked') ? '1' : '0');
                        } else if ('radio' == $(this).attr('type') && $(this).prop('checked')) {
                            settings[$(this).attr('name')] = $(this).val();
                        } else if ('text' == $(this).attr('type')) {
                            settings[$(this).attr('name')] = $(this).val();
                        }
                    });

                    var data = {
                        action: 'qsm_save_contact',
                        contact_form: contactForm,
                        settings: settings,
                        quiz_id: qsmContactObject.quizID,
                        nonce: qsmContactObject.saveNonce,
                    };
                    jQuery(document).trigger('qsm_contact_field_save_settings_before', [data]);

                    jQuery.post(ajaxurl, data, function (response) {
                        QSMContact.saved(JSON.parse(response));
                    });
                },
                saved: function (response) {
                    if (response.status) {
                        QSMAdmin.displayAlert(qsm_admin_messages.contact_fields_saved, 'success');
                    } else {
                        QSMAdmin.displayAlert(qsm_admin_messages.contact_fields_save_error + ' ' + qsm_admin_messages.try_again, 'error');
                    }
                },
                displayAlert: function (message, type) {
                    QSMContact.clearAlerts();
                    $('.contact-message').addClass('notice');
                    switch (type) {
                        case 'info':
                            $('.contact-message').addClass('notice-info');
                            break;
                        case 'error':
                            $('.contact-message').addClass('notice-error');
                            break;
                        case 'success':
                            $('.contact-message').addClass('notice-success');
                            break;
                        default:
                    }
                    $('.contact-message').append('<p>' + message + '</p>');
                },
                clearAlerts: function () {
                    jQuery('#footer-bar-notice').removeClass('show');
                    $('.contact-message').empty().removeClass().addClass('contact-message');
                },
                hideShowSettings: function (field) {
                    var type = field.find('.type-control').val();
                    var useValue = field.find('.use-control').val();
                    if (field.find('.qsm-required-control').prop('checked')) {
                        field.find('.field-required-flag').show();
                    }
                    if (!field.find('.enable-control').prop('checked')) {
                        field.addClass('disabled-field');
                        if (!$('.show-disabled-fields').prop('checked')) {
                            field.addClass('hidden-field');
                        }
                    }
                    field.find('.qsm-contact-form-field-settings .qsm-contact-form-group:not(.qsm-required-option, .qsm-hide-label-option)').hide();
                    if (['text', 'number'].includes(type)) {
                        field.find('.qsm-contact-form-field-settings .qsm-min-max-option').show();
                    }
                    if ('email' == type) {
                        field.find('.qsm-contact-form-field-settings .qsm-email-option').show();
                    }
                    if ('phone' == useValue) {
                        field.find('.qsm-contact-form-field-settings .qsm-phone-option').show();
                    }
                    if (['radio', 'select'].includes(type)) {
                        field.find('.qsm-contact-form-field-settings .qsm-field-options').show();
                    }
                    if (['text', 'number', 'url', 'email'].includes(type)) {
                        field.find('.qsm-contact-form-field-settings .qsm-placeholder-option').show();
                    }
                    if (['checkbox', 'radio', 'select', 'date'].includes(type)) {
                        field.find('.qsm-contact-form-field-settings .qsm-hide-label-option').hide();
                    }
                    if ( 'select' == type ) {
                        field.find('.qsm-contact-form-field-settings .qsm-use-default-option').show();
                    }
                    QSMContact.updateSettingsLayout(field);
                    jQuery(document).trigger('qsm_contact_field_hide_show_settings', [field, type]);
                },
                // Settings groups the field type applies to (hideShowSettings() hides the others inline).
                shownSettings: function (field) {
                    return field.find('.qsm-contact-form-field-settings .qsm-contact-form-group').filter(function () {
                        return 'none' !== this.style.display;
                    });
                },
                // Types with no input settings (checkbox, date, ...) show only the switches.
                updateSettingsLayout: function (field) {
                    field.find('.qsm-ui-cf-settings-fields').toggleClass('is-empty', 0 === QSMContact.shownSettings(field).filter('.qsm-ui-field').length);
                },
                // Opens or closes a field's settings panel with the same slide as the Question Bank filters panel.
                toggleSettings: function (field, open) {
                    let $panel = field.find('.qsm-contact-form-field-settings');
                    let reduce = window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches;
                    let speed = function (px) {
                        return reduce ? 0 : Math.round(Math.min(400, Math.max(180, 150 + (px || 0) * 0.5)));
                    };
                    field.find('.settings-field').attr('aria-expanded', open ? 'true' : 'false');
                    field.toggleClass('is-settings-open', open);
                    $panel.stop(true, true);
                    if (open) {
                        $panel.slideDown(speed($panel.outerHeight()));
                    } else {
                        $panel.slideUp(speed($panel.outerHeight()));
                    }
                }
            };
            $(function () {
                QSMContact.load();
                if ($('.contact-form > .qsm-contact-form-field').length === 0) {
                    $('.save-contact').hide();
                }
                $('.add-contact-field').on('click', function () {
                    QSMContact.newField();
                    if ($('.contact-form > .qsm-contact-form-field').length === 0) {
                        $('.save-contact').hide();
                    } else {
                        $('.save-contact').show();
                    }
                });
                $('.save-contact').on('click', function () {
                    QSMContact.save();
                });
                $('.contact-form').on('click', '.delete-field', function (event) {
                    event.preventDefault();
                    if (!$(this).hasClass('disabled')) {
                        QSMContact.deleteField($(this));
                    }
                    return false;
                });
                $('.contact-form').on('click', '.copy-field', function (event) {
                    event.preventDefault();
                    QSMContact.duplicateField($(this));
                });
                $('.contact-form').on('click', '.settings-field', function (event) {
                    event.preventDefault();
                    let field = $(this).parents('.qsm-contact-form-field');
                    let open = 'true' !== $(this).attr('aria-expanded');
                    $('.contact-form > .qsm-contact-form-field.is-settings-open').not(field).each(function () {
                        QSMContact.toggleSettings($(this), false);
                    });
                    QSMContact.toggleSettings(field, open);
                });
                $('.contact-form').on('click', '.qsm-ui-cf-settings-done', function (event) {
                    event.preventDefault();
                    let field = $(this).parents('.qsm-contact-form-field');
                    QSMContact.toggleSettings(field, false);
                    field.find('.settings-field').trigger('focus');
                });
                $('.contact-form').on('change', '.type-control', function (event) {
                    event.preventDefault();
                    QSMContact.hideShowSettings($(this).parents('.qsm-contact-form-field'));
                });
                $('.contact-form').on('change', '.qsm-required-control', function (event) {
                    event.preventDefault();
                    $(this).parents('.qsm-contact-form-field').find('.field-required-flag').hide();
                    if ($(this).is(':checked')) {
                        $(this).parents('.qsm-contact-form-field').find('.field-required-flag').show();
                    }
                });
                $('.contact-form').on('change', '.enable-control', function (event) {
                    event.preventDefault();
                    $(this).parents('.qsm-contact-form-field').addClass('disabled-field');
                    if ($(this).is(':checked')) {
                        $(this).parents('.qsm-contact-form-field').removeClass('disabled-field');
                    }
                    QSMContact.hideShowSettings($(this).parents('.qsm-contact-form-field'));
                });
                $(document).on('change', '.show-disabled-fields', function (event) {
                    event.preventDefault();
                    var is_show = $(this).prop('checked');
                    jQuery.post(ajaxurl, { action: 'qsm_show_disabled_contact_fields', show: is_show, 'nonce': qsmContactObject.saveNonce, 'quiz_id': qsmContactObject.quizID });
                    if (is_show) {
                        $('.qsm-contact-form-field').removeClass('hidden-field');
                    } else {
                        $('.qsm-contact-form-field.disabled-field').addClass('hidden-field');
                    }
                });
                const contactSortOptions = {
                    opacity: 70,
                    cursor: 'grabbing',
                    axis: 'y',
                    handle: '.move-field'
                };
                // Kit placeholder and a <button> handle (QSMAdminUI.sortable drops button from jQuery UI's cancel list).
                if (window.QSMAdminUI && QSMAdminUI.sortable) {
                    QSMAdminUI.sortable($('.contact-form'), contactSortOptions);
                } else {
                    $('.contact-form').sortable($.extend(contactSortOptions, { cancel: 'input, textarea, select, option' }));
                }
                // Keyboard alternative to dragging: Alt + Up / Down on a field's handle moves it one place.
                $('.contact-form').on('keydown', '.move-field', function (event) {
                    if (!event.altKey || ('ArrowUp' !== event.key && 'ArrowDown' !== event.key)) {
                        return;
                    }
                    event.preventDefault();
                    let field = $(this).closest('.qsm-contact-form-field');
                    if ('ArrowUp' === event.key) {
                        field.prev('.qsm-contact-form-field').before(field);
                    } else {
                        field.next('.qsm-contact-form-field').after(field);
                    }
                    $(this).trigger('focus');
                });
            });
        }
    }
}(jQuery));

/**
* QSM - Admin emails
*/


(function ($) {
    if (jQuery('body').hasClass('admin_page_mlw_quiz_options')) {
        if (window.location.href.indexOf('tab=emails') > 0) {
            var QSMAdminEmails;
            QSMAdminEmails = {
                total: 0,
                saveEmails: function () {
                    QSMAdmin.displayAlert(qsm_admin_messages.saving_emails, 'info');
                    var emails = [];
                    var email = {};
                    $('.qsm-email').each(function () {
                        var email_content = '';
                        if ($(this).find('.email-template').parent('.wp-editor-container').length > 0) {
                            email_content = wp.editor.getContent($(this).find('.email-template').attr('id'));
                        } else {
                            email_content = $(this).find('.email-template').val()
                        }
                        let default_mark = $(this).find('.qsm-mark-as-default:checked').length ? $(this).find('.qsm-mark-as-default:checked').val() : false;
                        email = {
                            'conditions': [],
                            'to': $(this).find('.qsm-to-email').val(),
                            'subject': $(this).find('.qsm-email-subject').val(),
                            'content': email_content,
                            'replyTo': $(this).find('.reply-to').prop('checked'),
                            'default_mark': default_mark,
                            'is_updated': 1,
                        };
                        $(this).find('.email-condition').each(function () {
                            email.conditions.push({
                                'category': $(this).find('.email-condition-category').val(),
                                'extra_condition': $(this).find('.email-extra-condition-category').val(),
                                'criteria': $(this).find('.email-condition-criteria').val(),
                                'operator': $(this).find('.email-condition-operator').val(),
                                'value': $(this).find('.email-condition-value').val()
                            });
                        });
                        emails.push(email);
                    });
                    let _X_validation = false;
                    _.each(emails, function( email ) {
                        if( email.content.indexOf('_X%') != -1 || email.subject.indexOf('_X%') != -1 ) {
                            _X_validation = true;
                        }
                    });
                    if( _X_validation ) {
                        QSMAdmin.displayAlert( qsm_admin_messages._X_validation_fails, 'error');
                        return false;
                    }
                    var data = {
                        'emails': emails,
                        'rest_nonce': qsmEmailsObject.rest_user_nonce
                    }
                    $.ajax({
                        url: wpApiSettings.root + 'quiz-survey-master/v1/quizzes/' + qsmEmailsObject.quizID + '/emails',
                        method: 'POST',
                        data: data,
                        headers: { 'X-WP-Nonce': qsmEmailsObject.nonce },
                    })
                        .done(function (results) {
                            if (results.status) {
                                jQuery(document).trigger('qsm_after_save_email');
                                QSMAdmin.displayAlert(qsm_admin_messages.emails_saved, 'success');
                            } else {
                                QSMAdmin.displayAlert(qsm_admin_messages.emails_save_error + ' ' + qsm_admin_messages.try_again, 'error');
                            }
                        })
                        .fail(QSMAdmin.displayjQueryError);

                },
                loadEmails: function () {
                    $.ajax({
                        url: wpApiSettings.root + 'quiz-survey-master/v1/quizzes/' + qsmEmailsObject.quizID + '/emails',
                        headers: { 'X-WP-Nonce': qsmEmailsObject.nonce },
                    })
                        .done(function (emails) {
                            $('#qsm_emails').find('.qsm-spinner-loader').remove();
                            emails.forEach(function (email, i, emails) {
                                QSMAdminEmails.addEmail(email.conditions, email.to, email.subject, email.content, email.replyTo, email.default_mark);
                            });
                            QSMAdmin.clearAlerts();
                            jQuery(document).find('.qsm-email-my-template-container').hide();
                        })
                        .fail(QSMAdmin.displayjQueryError);
                },
                addCondition: function ($email, category, extra_condition, criteria, operator, value) {
                    var template = wp.template('email-condition');
                    $email.find('.qsm-email-when-conditions').append(template({
                        'category': category,
                        'extra_condition': extra_condition,
                        'criteria': criteria,
                        'operator': operator,
                        'value': value
                    }));
                    qsmSelectConditionCategory($email.find('.email-condition').last(), 'email-condition-category', 'email-extra-condition-category', category, extra_condition);
                    qsmRefreshConditionRows($email.find('.email-condition'), 'email', '.email-condition-operator-container, option.qsm-questions-criteria-container, option.qsm-score-criteria-container');
                    jQuery(document).trigger('qsm_after_add_email_condition', [$email, category, extra_condition, criteria, operator, value]);
                },
                newCondition: function ($email) {
                    QSMAdminEmails.addCondition($email, 'quiz', '', 'score', 'equal', 0);
                },
                updateEmailConditonCount: function ( $parent ) {
                    $parent.find('.email-condition').each(function (index) {
                        jQuery(this).find('.qsm-condition-collection-count').text(index + 1);
                    });
                },
                addEmail: function (conditions, to, subject, content, replyTo, default_mark = false) {
                    QSMAdminEmails.total += 1;
                    var template = wp.template('email');
                    $('#qsm_emails').append(template({ id: QSMAdminEmails.total, to: to, subject: subject, content: content, replyTo: replyTo, default_mark: default_mark }));
                    conditions.forEach(function (condition, i, conditions) {
                        QSMAdminEmails.addCondition(
                            $('.qsm-email:last-child'),
                            condition.category,
                            condition.extra_condition,
                            condition.criteria,
                            condition.operator,
                            condition.value
                        );
                    });
                    if (qsmEmailsObject.qsm_user_ve === 'true') {
                        var settings = {
                            mediaButtons: true,
                            tinymce: {
                                plugins: "qsmslashcommands link image lists charmap colorpicker textcolor hr fullscreen wordpress",
                                forced_root_block: '',
                                toolbar1: 'formatselect,bold,italic,underline,bullist,numlist,blockquote,alignleft,aligncenter,alignright,link,fullscreen,wp_adv',
                                toolbar2: 'strikethrough,hr,forecolor,pastetext,removeformat,charmap,outdent,indent,undo,redo,wp_help,wp_code',
                                height: 200,
                            },
                            quicktags: true,
                        };
                        jQuery(document).trigger('qsm_tinyMCE_settings_after', [settings]);
                        qsmPinTextareaValue('email-template-' + QSMAdminEmails.total);
                        wp.editor.initialize('email-template-' + QSMAdminEmails.total, settings);
                    }
                    const $emailBlock = jQuery(`#email-template-${QSMAdminEmails.total}`).closest('.email-show');
                    const $conditionalButton = $emailBlock.find('.qsm-extra-shortcode-conditional-button');
                    $emailBlock.find('.wp-media-buttons .insert-media').after($conditionalButton);
                    QSMAdminEmails.displayEmailEditor( $emailBlock );
                    QSMAdminEmails.addMyTemplateOptions($emailBlock);
                    jQuery(document).trigger('qsm_after_add_email_block', [conditions, to, subject, content, replyTo, QSMAdminEmails.total]);
                },
                addMyTemplateOptions: function ($emailBlock) {
                    var $selectBox = $emailBlock.parents('.qsm-email').find('.qsm-to-replace-page-template');
                    $selectBox.empty();
                    $selectBox.append('<option value="">'+qsm_admin_messages.select_template+'</option>');
                    $.each(qsmEmailsObject.my_tmpl_data, function(key, value) {
                        $selectBox.append($('<option>', {
                            value: value.id,
                            text: value.template_name
                        }));
                    });
                    $selectBox.select2({
                        placeholder: qsm_admin_messages.select_template,
                        allowClear: true,
                        initSelection: function(e, cb) { }
                    });
                    // Kit popover: the Replace dropdown in the kit Select2 look.
                    if ($selectBox.hasClass('qsm-ui-tmpl-pop-select') && window.QSMAdminUI?.select2) {
                        $selectBox.select2('destroy');
                        QSMAdminUI.select2($selectBox, { placeholder: qsm_admin_messages.select_template, allowClear: true });
                    }
                },
                newEmail: function () {
                    var conditions = [{
                        'category': '',
                        'extra_condition': '',
                        'criteria': 'score',
                        'operator': 'greater',
                        'value': '0'
                    }];
                    var to = '%USER_EMAIL%';
                    var subject = 'Quiz Results For %QUIZ_NAME%';
                    let content = '';
                    var replyTo = false;
                    QSMAdminEmails.addEmail(conditions, to, subject, content, replyTo);
                },
                displayEmailEditor: function ($emailBlock) {
                    let email_page = $emailBlock.data('email-page');
                    let editor = tinymce.get('email-template-' + email_page);
					let content = wp.editor.getContent('email-template-' + email_page);
                    if (content === '') {
                        $emailBlock.find('.qsm-email-page-then-box-styles-wrap').hide();
                        $emailBlock.find('.qsm-email-page-template-options').show();
                    } else {
                        $emailBlock.find('.qsm-email-page-template-options').hide();
                        $emailBlock.find('.qsm-email-page-then-box-styles-wrap').show();
                        $emailBlock.find('.qsm-email-page-common-section').each(function () {
                            let section = $(this);
                            if (section.children().length > 0) {
                                if (!section.is(':visible')) {
                                    section.show();
                                }
                            } else {
                                section.hide();
                            }
                        });
                    }
                }
            };
            // Kit notifications on this tab: saving shows on the Save button, results as kit toasts, and a
            // Save as Template result also inside the open popover, next to the field it is about.
            const qsmEmailsLegacyAlert = QSMAdmin.displayAlert;
            QSMAdmin.displayAlert = function (message, type = 'success') {
                // qsm-admin-ui.js loads after this file, so check for the kit when the alert fires.
                if (!(window.QSMAdminUI && QSMAdminUI.toast)) {
                    return qsmEmailsLegacyAlert.apply(this, arguments);
                }
                let $save = $('.save-emails');
                if ('info' === type && message === qsm_admin_messages.saving_emails) {
                    QSMAdminUI.loading($save, true);
                    return;
                }
                QSMAdminUI.loading($save, false);
                let isError = 'error' === type || 'warning' === type;
                QSMAdminUI.toast(message, isError ? { type: 'error' } : {});
                $('.qsm-ui-tmpl-pop:visible .qsm-ui-tmpl-pop-msg').text(message).toggleClass('is-error', isError);
            };
            $(function () {
                QSMAdminEmails.loadEmails();
                QSMAdminResultsAndEmail.loadMyTemplates( 'email', false );
                jQuery(document).on('click', '.qsm-start-with-template', function (e) {
                    e.preventDefault();
                    let emailPageValue = jQuery(this).parents('.email-show').data('email-page');
                    jQuery("#qsm-email-page-templates-content").attr('data-email-page', emailPageValue);
                    MicroModal.show('qsm-email-page-templates');
                });

                jQuery(document).on('click', '.qsm-start-with-canvas', function (e) {
                    e.preventDefault();
                    const $emailBlock = jQuery(this).parents('.email-show');
                    let email_page = $emailBlock.data('email-page');
                    let editor = tinymce.get('email-template-' + (email_page));
                    let updatedContent = qsmEmailsObject.default_email_template.replaceAll(/%([^%]+)%/g, '&nbsp;<qsmvariabletag>$1</qsmvariabletag>&nbsp;');
                    updatedContent = qsmConvertContentToShortcode(updatedContent).replace(/\\/g, '');
                    editor.execCommand('mceInsertContent', false, updatedContent);
                    QSMAdminEmails.displayEmailEditor( $emailBlock );
                });

                jQuery(document).on('click', '.qsm-email-page-template-preview-button, .qsm-email-page-template-card-content', function (e) {
                    e.preventDefault();
                    let indexId = jQuery(this).data('indexid');
                    jQuery('.qsm-email-page-template-container').hide();
                    jQuery('.qsm-preview-email-page-template-container').show();
                    jQuery('.qsm-preview-template-image-close').show();
                    let backgroundImage = jQuery(this).parents('.qsm-email-page-template-card').data('url');
                    jQuery('.qsm-preview-template-image').attr('src', backgroundImage);
                    let scriptTemplate = qsmEmailsObject.script_tmpl[indexId];
                    let all_dependency = qsmEmailsObject.dependency;
                    let $container = $('.qsm-email-template-dependency-addons');
                    $container.empty();
                    if (scriptTemplate?.dependency) {
                        let templateDependency = scriptTemplate.dependency;
                        if (templateDependency.trim() !== '') {
                            let dependencyIds = new Set(
                                templateDependency.split(',').map(id => Number.parseInt(id.trim()))
                            );
                            let $usedAddonsDiv = $('<div>').addClass('qsm-used-addons');
                            $usedAddonsDiv.append($('<h3>').text(qsmEmailsObject.used_addons));
                            let hasUsedAddons = false;
                            $.each(all_dependency, function(_, dependency) {
                                if (dependencyIds.has(dependency.id)) {
                                    let $anchor = $('<a>').addClass('qsm-email-template-dependency-addon').attr('href', dependency.link).attr('target', '_blank').text(dependency.name);
                                    hasUsedAddons = true;
                                    if (dependency.status === 'activated' || dependency.status === 'installed') {
                                        $anchor.addClass('qsm-email-template-dependency-addon-purple');
                                    } else {
                                        $anchor.addClass('qsm-email-template-dependency-addon-orange');
                                    }
                                    $usedAddonsDiv.append($anchor);
                                }
                            });
                            if (hasUsedAddons) {
                                $container.append($usedAddonsDiv);
                            }
                        }
                    }
                    $container.children().length > 0 ? $container.show() : $container.hide();
                });

                jQuery(document).on('click', '.qsm-email-page-template-header .qsm-email-page-tmpl-header-links', function (e) {
                    QSMAdminResultsAndEmail.headerLinks( jQuery(this), 'email' );
                });

                jQuery(document).on('click', '.qsm-email-page-template-use-button', function (e) {
                    let structure = jQuery(this).data('structure');
                    let email_index = jQuery("#qsm-email-page-templates-content").attr('data-email-page');
                    let editor = tinymce.get('email-template-' + (email_index));
                    let templateValue;
                    if (structure == 'default') {
                        templateValue = qsmEmailsObject.script_tmpl[jQuery(this).attr('data-indexid')].template_content;
                    } else if (structure == 'custom') {
                        templateValue = qsmEmailsObject.my_tmpl_data[jQuery(this).attr('data-indexid')].template_content;
                    }
                    let updatedContent = templateValue.replace(/%([^%]+)%/g, '<qsmvariabletag>$1</qsmvariabletag>&nbsp;');
                    updatedContent = qsmConvertContentToShortcode(updatedContent).replace(/\\/g, '');
                    editor.setContent('');
                    updatedContent = updatedContent + "<p></p>";
                    editor.execCommand('mceInsertContent', false, updatedContent);
                    const $emailBlock = jQuery(`#email-template-${email_index}`).closest('.email-show');
                    QSMAdminEmails.displayEmailEditor( $emailBlock );
                    MicroModal.close('qsm-email-page-templates');
                });

                $('.add-new-email').on('click', function (event) {
                    event.preventDefault();
                    QSMAdminEmails.newEmail();
                    let $lastEmailPage = jQuery(document).find('#qsm_emails').children().last();
                    $lastEmailPage.find(".email-show > div:not(.email-content-header):not(.qsm-email-page-template-options)").hide();
                    $lastEmailPage.find('.qsm-email-page-template-options').show();
                });
                jQuery(document).on('click', '.qsm-duplicate-email-template-button', function () {
                    let template = jQuery(this).closest("header").next("main");
                    let email_content = '';
                    if (template.find('.email-template').parent('.wp-editor-container').length > 0) {
                        email_content = wp.editor.getContent(template.find('.email-template').attr('id'));
                    } else {
                        email_content = template.find('.email-template').val()
                    }
                    let conditions = [];
                    template.find('.email-condition').each(function () {
                        conditions.push({
                            'category': jQuery(this).find('.email-condition-category').val(),
                            'extra_condition': jQuery(this).find('.email-extra-condition-category').val(),
                            'criteria': jQuery(this).find('.email-condition-criteria').val(),
                            'operator': jQuery(this).find('.email-condition-operator').val(),
                            'value': jQuery(this).find('.email-condition-value').val()
                        });
                    });
                    let to = template.find('.qsm-to-email').val();
                    let subject = template.find('.qsm-email-subject').val();
                    let content = email_content;
                    let replyTo = template.find('.reply-to').prop('checked');

                    QSMAdminEmails.addEmail(conditions, to, subject, content, replyTo);
                    jQuery('html, body').animate({ scrollTop: jQuery('.qsm-email:last-child').offset().top - 150 }, 1000);
                });
                $('.save-emails').on('click', function (event) {
                    event.preventDefault();
                    QSMAdminEmails.saveEmails();
                });
                $('#qsm_emails').on('click', '.qsm-new-condition', function (event) {
                    event.preventDefault();
                    $page = $(this).closest('.qsm-email');
                    QSMAdminEmails.newCondition($page);
                    QSMAdminEmails.updateEmailConditonCount($(this).parents('.qsm-email-when'));
                });
                $('#qsm_emails').on('click', '.qsm-delete-email-button', function (event) {
                    event.preventDefault();
                    let $email = $(this).closest('.qsm-email');
                    let asked = qsmKitConfirm({
                        title: qsm_admin_messages.email_delete_title,
                        message: qsm_admin_messages.email_delete_message,
                        button: qsm_admin_messages.email_delete_button
                    }, function () {
                        $email.remove();
                    });
                    if (!asked && confirm(qsm_admin_messages.confirmRemovePage)) {
                        $email.remove();
                    }
                });
                // Kit card header (Emails tab): keep the "to ..." summary in step with the Send to field.
                $('#qsm_emails').on('input', '.qsm-to-email', function () {
                    let $to = $(this).closest('.qsm-email').find('.qsm-ui-em-to');
                    let value = $.trim($(this).val());
                    $to.text(value ? $to.data('prefix') + ' ' + value : '');
                });
                $('#qsm_emails').on('click', '.delete-condition-button', function (event) {
                    event.preventDefault();
                    let $parent = $(this).parents('.qsm-email-when');
                    $(this).closest('.email-condition').remove();
                    QSMAdminEmails.updateEmailConditonCount($parent);
                });
            });
        }
    }  else if (jQuery('body').hasClass('qsm_page_qmn_global_settings')) {
        if (window.location.href.indexOf('tab=quiz-default-template') > 0) {
            // Load saved templates for default template context
            QSMAdminResultsAndEmail.loadMyTemplates( 'email', true );
            QSMAdminResultsAndEmail.loadMyTemplates( 'result', true );

            QSMAdminResultsAndEmail.addDefaultTemplateOptions('email');
            QSMAdminResultsAndEmail.addDefaultTemplateOptions('result');

            // Save as Template: the result also shows inside the open popover, next to the field it is about
            // (the toast alone appears in the page corner, away from the popover).
            const qsmTmplPageAlert = QSMAdmin.displayAlert;
            QSMAdmin.displayAlert = function (message, type = 'success') {
                qsmTmplPageAlert.apply(this, arguments);
                $('.qsm-ui-tmpl-pop:visible .qsm-ui-tmpl-pop-msg').text(message).toggleClass('is-error', 'error' === type);
            };
            // Kit popover: the Replace dropdown in the kit Select2 look, the field label follows New / Replace, Cancel closes.
            $('.qsm-ui-tmpl-pop .qsm-ui-tmpl-pop-select').each(function () {
                let $select = $(this);
                if (!window.QSMAdminUI?.select2 || !$select.data('select2')) {
                    return;
                }
                $select.select2('destroy');
                QSMAdminUI.select2($select, { placeholder: qsm_admin_messages.select_template, allowClear: true });
            });


            // Click handler for .qsm-view-templates-list
            $(document).on('click', '.qsm-view-templates-list', function() {
                let type = $(this).data('type');
                // Strip 'global_' prefix if present to match modal ID
                let modalType = type.replace('global_', '');
                MicroModal.show('qsm-' + modalType + '-page-templates');
                // Initialize tab state - show QSM Templates, hide My Templates
                $('.qsm-' + modalType + '-page-tmpl-header-links').removeClass('active');
                $('.qsm-' + modalType + '-page-tmpl-header-links[data-tab="page"]').addClass('active');
                $('.qsm-' + modalType + '-page-template-container').show();
                $('.qsm-' + modalType + '-my-template-container').hide();
                $('.qsm-preview-' + modalType + '-page-template-container').hide();
            });
 
            // Preview button
                jQuery(document).on('click', '.qsm-email-page-template-preview-button, .qsm-email-page-template-card-content', function (e) {
                    e.preventDefault();
                    let indexId = jQuery(this).data('indexid');
                    jQuery('.qsm-email-page-template-container').hide();
                    jQuery('.qsm-preview-email-page-template-container').show();
                    jQuery('.qsm-preview-template-image-close').show();
                    let backgroundImage = jQuery(this).parents('.qsm-email-page-template-card').data('url');
                    jQuery('.qsm-preview-template-image').attr('src', backgroundImage);
                    let scriptTemplate = (typeof qsmDefaultEmailsObject === 'undefined') ? null : qsmDefaultEmailsObject.script_tmpl[indexId];
                    let all_dependency = (typeof qsmDefaultEmailsObject === 'undefined') ? [] : qsmDefaultEmailsObject.dependency;
                    let $container = $('.qsm-email-template-dependency-addons');
                    $container.empty();
                    if (scriptTemplate?.dependency) {
                        let templateDependency = scriptTemplate.dependency;
                        if (templateDependency.trim() !== '') {
                            let dependencyIds = new Set(
                                templateDependency.split(',').map(id => Number.parseInt(id.trim()))
                            );
                            let $usedAddonsDiv = $('<div>').addClass('qsm-used-addons');
                            $usedAddonsDiv.append($('<h3>').text((typeof qsmDefaultEmailsObject === 'undefined') ? '' : qsmDefaultEmailsObject.used_addons));
                            let hasUsedAddons = false;
                            $.each(all_dependency, function(_, dependency) {
                                if (dependencyIds.has(dependency.id)) {
                                    let $anchor = $('<a>').addClass('qsm-email-template-dependency-addon').attr('href', dependency.link).attr('target', '_blank').text(dependency.name);
                                    hasUsedAddons = true;
                                    if (dependency.status === 'activated' || dependency.status === 'installed') {
                                        $anchor.addClass('qsm-email-template-dependency-addon-purple');
                                    } else {
                                        $anchor.addClass('qsm-email-template-dependency-addon-orange');
                                    }
                                    $usedAddonsDiv.append($anchor);
                                }
                            });
                            if (hasUsedAddons) {
                                $container.append($usedAddonsDiv);
                            }
                        }
                    }
                    $container.children().length > 0 ? $container.show() : $container.hide();
                });
                jQuery(document).on('click', '.qsm-email-page-template-header .qsm-email-page-tmpl-header-links', function (e) {
                    QSMAdminResultsAndEmail.headerLinks( jQuery(this), 'email' );
                });
            // Use button for templates - Only global_email handler for Quiz Default Template
                jQuery(document).on('click', '.qsm-email-page-template-use-button, .qsm-global_email-page-template-use-button', function (e) {
                    e.preventDefault();
                    let structure = jQuery(this).data('structure');
                    let indexid = jQuery(this).data('indexid');
                    let type = jQuery(this).closest('.qsm-popup').data('type');
                    let editor_id = 'default_email_template';
                    let templateValue;
                    if (structure == 'default') {
                        templateValue = (typeof qsmDefaultEmailsObject === 'undefined') ? '' : qsmDefaultEmailsObject.script_tmpl[indexid].template_content;
                    } else if (structure == 'custom') {
                        templateValue = (typeof qsmDefaultEmailsObject === 'undefined') ? '' : qsmDefaultEmailsObject.my_tmpl_data[indexid].template_content;
                    }
                    let updatedContent = templateValue.replace(/%([^%]+)%/g, '<qsmvariabletag>$1</qsmvariabletag>&nbsp;');
                    updatedContent = qsmConvertContentToShortcode(updatedContent).replace(/\\/g, '');
                    let editor = tinymce.get(editor_id);
                    if (editor) {
                        editor.setContent(updatedContent);
                    } else {
                        $('#' + editor_id).val(updatedContent);
                    }
                    MicroModal.close('qsm-' + type + '-page-templates');
                });
 
            // Tab switching
            $(document).on('click', '.qsm-page-tmpl-header-links', function() {
                let tab = $(this).data('tab');
                let type = $(this).closest('.qsm-popup').data('type');
                $('.qsm-' + type + '-page-tmpl-header-links').removeClass('active');
                $(this).addClass('active');
                if (tab === 'page') {
                    $('.qsm-' + type + '-page-template-container').show();
                    $('.qsm-' + type + '-my-template-container').hide();
                } else {
                    $('.qsm-' + type + '-page-template-container').hide();
                    $('.qsm-' + type + '-my-template-container').show();
                }
            });
 
            // Back button from preview
            $(document).on('click', '.qsm-preview-template-image-close', function() {
                let type = $(this).data('type');
                $('.qsm-preview-' + type + '-page-template-container').hide();
                $('.qsm-' + type + '-page-template-container').show();
            });
        }
    }
}(jQuery));


/**
 * QSM - Admin results pages
 */

(function ($) {
    if (jQuery('body').hasClass('admin_page_mlw_quiz_options')) {
        if (window.location.href.indexOf('tab=results-pages') > 0) {
            var QSMAdminResults;
            QSMAdminResults = {
                total: 0,
                saveResults: function () {
                    QSMAdmin.displayAlert(qsm_admin_messages.saving_results_page, 'info');
                    var pages = [];
                    var page = {};
                    var redirect_value = '';
                    let default_mark = false;
                    $('.results-page').each(function () {
                        default_mark = $(this).find('.qsm-mark-as-default:checked').length ? $(this).find('.qsm-mark-as-default:checked').val() : false;


                        page = {
                            'conditions': [],
                            'page': wp.editor.getContent($(this).find('.results-page-template').attr('id')),
                            'redirect': false,
                            default_mark: default_mark,
                            'is_updated': 1,
                        };
                        redirect_value = $(this).find('.results-page-redirect').val();
                        if ('' != redirect_value) {
                            page.redirect = redirect_value;
                        }

                        $(this).find('.results-page-condition').each(function () {
                            page.conditions.push({
                                'category': $(this).find('.results-page-condition-category').val(),
                                'extra_condition': $(this).find('.results-page-extra-condition-category').val(),
                                'criteria': $(this).find('.results-page-condition-criteria').val(),
                                'operator': $(this).find('.results-page-condition-operator').val(),
                                'value': $(this).find('.results-page-condition-value').val()
                            });
                        });
                        jQuery(document).trigger('qsm_save_result_page_before', [this, page]);
                        pages.push(page);
                    });
                    let _X_validation = false;
                    _.each(pages, function( page ) {
                        if( page.page.indexOf('_X%') != -1 ) {
                            _X_validation = true;
                        }
                    });
                    if( _X_validation ) {
                        QSMAdmin.displayAlert( qsm_admin_messages._X_validation_fails, 'error');
                        return false;
                    }
                    var data = {
                        'pages': pages,
                        'rest_nonce': qsmResultsObject.rest_user_nonce
                    }
                    $.ajax({
                        url: wpApiSettings.root + 'quiz-survey-master/v1/quizzes/' + qsmResultsObject.quizID + '/results',
                        method: 'POST',
                        data: data,
                        headers: { 'X-WP-Nonce': qsmResultsObject.nonce },
                    })
                        .done(function (results) {
                            if (results.status) {
                                jQuery(document).trigger('qsm_after_save_results');
                                QSMAdmin.displayAlert(qsm_admin_messages.results_page_saved, 'success');
                            } else {
                                QSMAdmin.displayAlert( qsm_admin_messages.results_page_save_error + ' ' + qsm_admin_messages.results_page_saved, 'error');
                            }
                        })
                        .fail(QSMAdmin.displayjQueryError);
                },
                loadResults: function () {
                    $.ajax({
                        url: wpApiSettings.root + 'quiz-survey-master/v1/quizzes/' + qsmResultsObject.quizID + '/results',
                        headers: { 'X-WP-Nonce': qsmResultsObject.nonce },
                    })
                        .done(function (pages) {
                            $('#results-pages').find('.qsm-spinner-loader').remove();
                            pages.forEach(function (page, i, pages) {
                                QSMAdminResults.addResultsPage(page.conditions, page.page, page.redirect, page.default_mark, page);
                                QSMAdminResults.updateResultConditonCount(jQuery('.results-page-when').eq(i));
                            });
                            QSMAdmin.clearAlerts();
                            jQuery(document).find('.qsm-result-my-template-container').hide();
                        })
                        .fail(QSMAdmin.displayjQueryError);
                },
                addCondition: function ($page, category, extra_condition, criteria, operator, value) {
                    var template = wp.template('results-page-condition');
                    $page.find('.results-page-when-conditions').append(template({
                        'category': category,
                        'extra_condition': extra_condition,
                        'criteria': criteria,
                        'operator': operator,
                        'value': value
                    }));
                    qsmSelectConditionCategory($page.find('.results-page-condition').last(), 'results-page-condition-category', 'results-page-extra-condition-category', category, extra_condition);
                    qsmRefreshConditionRows($page.find('.results-page-condition'), 'results-page', '.results-page-condition-operator, option.qsm-questions-criteria, option.qsm-score-criteria');
                    jQuery(document).trigger('qsm_after_add_result_condition', [$page, category, extra_condition, criteria, operator, value]);
                },
                newCondition: function ($page) {
                    QSMAdminResults.addCondition($page, 'quiz', '', 'score', 'equal', 0);
                },
                updateResultConditonCount: function ( $parent ) {
                    $parent.find('.results-page-condition').each(function (index) {
                        jQuery(this).find('.qsm-condition-collection-count').text(index + 1);
                    });
                },
                addResultsPage: function (conditions, page, redirect, default_mark = false, singlePage = {}) {
                    const parser = new DOMParser();
                    let parseRedirect = parser.parseFromString(redirect, 'text/html');
                    redirect = parseRedirect.documentElement.textContent;
                    QSMAdminResults.total += 1;
                    var template = wp.template('results-page');
                    $('#results-pages').append(template({ id: QSMAdminResults.total, page: page, redirect: redirect, default_mark: default_mark }));
                    conditions.forEach(function (condition, i, conditions) {
                        QSMAdminResults.addCondition(
                            $('.results-page:last-child'),
                            condition.category,
                            condition.extra_condition,
                            condition.criteria,
                            condition.operator,
                            condition.value
                        );
                    });
                    var settings = {
                        mediaButtons: true,
                        tinymce: {
                            plugins: "qsmslashcommands link image lists charmap colorpicker textcolor hr fullscreen wordpress",
                            forced_root_block: '',
                            toolbar1: 'formatselect,bold,italic,underline,bullist,numlist,blockquote,alignleft,aligncenter,alignright,link,fullscreen,wp_adv',
                            toolbar2: 'strikethrough,hr,forecolor,pastetext,removeformat,charmap,outdent,indent,undo,redo,wp_help,wp_code',
                            height: 200,
                        },
                        quicktags: true,
                    };
                    jQuery(document).trigger('qsm_tinyMCE_settings_after', [settings]);
                    qsmPinTextareaValue('results-page-' + QSMAdminResults.total);
                    wp.editor.initialize('results-page-' + QSMAdminResults.total, settings);
                    jQuery(document).trigger('qsm_after_add_result_block', [conditions, page, redirect, QSMAdminResults.total, singlePage]);
                    const $resultsPage = jQuery(`#results-page-${QSMAdminResults.total}`).closest('.results-page-show');
                    const $conditionalButton = $resultsPage.find('.qsm-extra-shortcode-conditional-button');
                    $resultsPage.find('.wp-media-buttons .insert-media').after($conditionalButton);

                    if (
                        singlePage &&
                        typeof singlePage === 'object' &&
                        singlePage.hasOwnProperty('redirect') &&
                        singlePage.redirect !== false &&
                        singlePage.redirect !== ''
                    ){
                        $resultsPage.find(".qsm-result-page-then-box-styles-wrap > div:not(.qsm-edit-result-view-options):not(.qsm-result-page-redirect-options)").hide();
                        $resultsPage.find('.qsm-then-redirect-to-url').prop('checked', true);
                        $resultsPage.find('.qsm-result-page-template-options').hide();
                        QSMAdminResults.hideShowResultPageSection($resultsPage);
                    } else {
                        if((typeof singlePage.redirect === 'undefined' || page == '' || !singlePage.hasOwnProperty('default_mark')) && singlePage.hasOwnProperty('is_updated') ) {
                            // New Result Page
                            $resultsPage.find(".qsm-result-page-then-box-styles-wrap > div").hide();
                            $resultsPage.find('.qsm-result-page-template-options').show();
                        } else {
                            // Default Loading Result Page
                            $resultsPage.find('.qsm-result-page-redirect-options').hide();
                            $resultsPage.find('.qsm-result-page-template-options').hide();
                        }
                    }
                    $resultsPage.find(".qsm-edit-result-input-option").removeClass("active");
                    $resultsPage.find('input[name="qsm_then_show_result_option_'+QSMAdminResults.total+'"]:checked').closest(".qsm-edit-result-input-option").addClass("active");
                    QSMAdminResults.addMyTemplateOptions($resultsPage);
                },
                addMyTemplateOptions: function ($resultsPage) {
                    var $selectBox = $resultsPage.parents('.results-page').find('.qsm-to-replace-page-template');
                    $selectBox.empty();
                    $selectBox.append('<option value="">'+qsm_admin_messages.select_template+'</option>');
                    $.each(qsmResultsObject.my_tmpl_data, function(key, value) {
                        $selectBox.append($('<option>', {
                            value: value.id,
                            text: value.template_name
                        }));
                    });
                    $selectBox.select2({
                        placeholder: qsm_admin_messages.select_template,
                        allowClear: true,
                        initSelection: function(e, cb) { }
                    });
                    // Kit popover: the Replace dropdown in the kit Select2 look.
                    if ($selectBox.hasClass('qsm-ui-tmpl-pop-select') && window.QSMAdminUI?.select2) {
                        $selectBox.select2('destroy');
                        QSMAdminUI.select2($selectBox, { placeholder: qsm_admin_messages.select_template, allowClear: true });
                    }
                },
                newResultsPage: function () {
                    QSMAdminResults.addResultsPage([], '', '', false, {is_updated: 1});
                },
                displayResultEditor: function ( $resultsPage ){
                    $resultsPage.find(".qsm-result-page-editor-options").show();
                    $resultsPage.find('.qsm-result-page-redirect-options').hide();
                    $resultsPage.find('.qsm-result-page-template-options').hide();
                    QSMAdminResults.hideShowResultPageSection($resultsPage);
                },
                hideShowResultPageSection: function ( $resultsPage ) {
                    $resultsPage.find('.qsm-result-page-common-section').each(function () {
                        let section = $(this);
                        if (section.children().length > 0) {
                            if (!section.is(':visible')) {
                                section.show();
                            }
                        }
                    });
                    if($resultsPage.find('.qsm-result-page-template-options').is(":visible")) {
                        $resultsPage.find('.qsm-result-page-common-section').hide();
                    }
                }
            };
            // Kit notifications on this tab: saving shows on the Save button, results as kit toasts, and a
            // Save as Template result also inside the open popover, next to the field it is about.
            const qsmResultsLegacyAlert = QSMAdmin.displayAlert;
            QSMAdmin.displayAlert = function (message, type = 'success') {
                // qsm-admin-ui.js loads after this file, so check for the kit when the alert fires.
                if (!(window.QSMAdminUI && QSMAdminUI.toast)) {
                    return qsmResultsLegacyAlert.apply(this, arguments);
                }
                let $save = $('.save-pages');
                if ('info' === type && message === qsm_admin_messages.saving_results_page) {
                    QSMAdminUI.loading($save, true);
                    return;
                }
                QSMAdminUI.loading($save, false);
                let isError = 'error' === type || 'warning' === type;
                QSMAdminUI.toast(message, isError ? { type: 'error' } : {});
                $('.qsm-ui-tmpl-pop:visible .qsm-ui-tmpl-pop-msg').text(message).toggleClass('is-error', isError);
            };
            $(function () {
                QSMAdminResults.loadResults();
                QSMAdminResultsAndEmail.loadMyTemplates( 'result', false );
                jQuery(document).on('click', '.qsm-start-with-template', function (e) {
                    e.preventDefault();
                    let resultPageIndex = jQuery(this).parents('.results-page-show').data('result-page');
                    jQuery("#qsm-result-page-templates-content").attr('data-result-page', resultPageIndex);
                    MicroModal.show('qsm-result-page-templates',{
                        onClose: function () {
                            jQuery("#qsm-result-page-templates-content").attr('data-result-page', '');
                        }
                    });
                });

                jQuery(document).on('click', '.qsm-start-with-canvas', function (e) {
                    e.preventDefault();
                    let $resultsPage = jQuery(this).parents('.results-page-show');
                    let resultPageIndex = $resultsPage.data('result-page');
                    let editor = tinymce.get('results-page-' + (resultPageIndex));
                    let updatedContent = qsmResultsObject.default_result_template.replaceAll(/%([^%]+)%/g, '&nbsp;<qsmvariabletag>$1</qsmvariabletag>&nbsp;');
                    editor.setContent('');
                    editor.execCommand('mceInsertContent', false, updatedContent);
                    QSMAdminResults.displayResultEditor( $resultsPage );
                });

                jQuery(document).on('click', '.qsm-result-page-template-preview-button, .qsm-result-page-template-card-content', function (e) {
                    e.preventDefault();
                    let indexId = jQuery(this).data('indexid');
                    jQuery('.qsm-result-page-template-container').hide();
                    jQuery('.qsm-preview-result-page-template-container').show();
                    jQuery('.qsm-preview-template-image-close').show();
                    let backgroundImage = jQuery(this).parents('.qsm-result-page-template-card').data('url');
                    jQuery('.qsm-preview-template-image').attr('src', backgroundImage);
                    let scriptTemplate = qsmResultsObject.script_tmpl[indexId];
                    let all_dependency = qsmResultsObject.dependency;
                    let $container = $('.qsm-result-template-dependency-addons');
                    $container.empty();
                    if (scriptTemplate?.dependency) {
                        let templateDependency = scriptTemplate.dependency;
                        if (templateDependency.trim() !== '') {
                            let dependencyIds = new Set(
                                templateDependency.split(',').map(id => Number.parseInt(id.trim()))
                            );
                            let $usedAddonsDiv = $('<div>').addClass('qsm-used-addons');
                            $usedAddonsDiv.append($('<h3>').text(qsmResultsObject.used_addons));
                            let hasUsedAddons = false;
                            $.each(all_dependency, function(_, dependency) {
                                if (dependencyIds.has(dependency.id)) {
                                    let $anchor = $('<a>').addClass('qsm-result-template-dependency-addon').attr('href', dependency.link).attr('target', '_blank').text(dependency.name);
                                    hasUsedAddons = true;
                                    if (dependency.status === 'activated' || dependency.status === 'installed') {
                                        $anchor.addClass('qsm-result-template-dependency-addon-purple');
                                    } else {
                                        $anchor.addClass('qsm-result-template-dependency-addon-orange');
                                    }
                                    $usedAddonsDiv.append($anchor);
                                }
                            });
                            if (hasUsedAddons) {
                                $container.append($usedAddonsDiv);
                            }
                        }
                    }
                    $container.children().length > 0 ? $container.show() : $container.hide();
                });

                jQuery(document).on('click', '.qsm-result-page-template-header .qsm-result-page-tmpl-header-links', function (e) {
                    QSMAdminResultsAndEmail.headerLinks( jQuery(this), 'result' );
                });

                jQuery(document).on('click', '.qsm-result-page-template-use-button', function (e) {
                    let structure = jQuery(this).data('structure');
                    let result_index = jQuery("#qsm-result-page-templates-content").attr('data-result-page');
                    let editor = tinymce.get('results-page-' + (result_index));
                    let templateValue;
                    if (structure == 'default') {
                        templateValue = qsmResultsObject.script_tmpl[jQuery(this).attr('data-indexid')].template_content;
                    } else if (structure == 'custom') {
                        templateValue = qsmResultsObject.my_tmpl_data[jQuery(this).attr('data-indexid')].template_content;
                    }
                    let updatedContent = templateValue.replace(/%([^%]+)%/g, '<qsmvariabletag>$1</qsmvariabletag>&nbsp;');
                    updatedContent = qsmConvertContentToShortcode(updatedContent).replace(/\\/g, '');
                    updatedContent = updatedContent + "<p></p>";
                    editor.setContent('');
                    editor.execCommand('mceInsertContent', false, updatedContent);
                    const $resultsPage = jQuery(`#results-page-${result_index}`).closest('.results-page-show');
                    QSMAdminResults.displayResultEditor( $resultsPage );
                    QSMAdminResultsAndEmail.closePreviewModel('qsm-result-page-templates');
                });

                jQuery(document).on('change', '.results-page-show .qsm-then-show-result, .results-page-show .qsm-then-redirect-to-url', function () {
                    // Show/Hide content
                    let $this = jQuery(this);
                    let $parent = $this.parents('.results-page-show');

                    if ($this.val() === "1") {
                        let editor = tinymce.get('results-page-' + ($parent.data('result-page')));
                        let content = editor.getContent().trim();
                        if (content === "") {
                            console.log("Content is empty.");
                            $parent.find(".qsm-result-page-template-options").show();
                        } else {
                            $parent.find(".qsm-result-page-template-options").hide();
                            $parent.find(".qsm-result-page-editor-options").show();
                        }

                        $parent.find(".qsm-result-page-redirect-options").hide();
                    } else if ($this.val() === "2") {
                        $parent.find(".qsm-result-page-template-options").hide();
                        $parent.find(".qsm-result-page-editor-options").hide();
                        $parent.find(".qsm-result-page-redirect-options").show();
                    }

                    QSMAdminResults.hideShowResultPageSection($parent);

                    $parent.find(".qsm-edit-result-input-option").removeClass("active");
                    $this.closest(".qsm-edit-result-input-option").addClass("active");
                });
                $('.add-new-page').on('click', function (event) {
                    event.preventDefault();
                    QSMAdminResults.newResultsPage();
                    QSMAdminResults.updateResultConditonCount(jQuery('.results-page-when').last());
                });
                jQuery(document).on('click', '.qsm-duplicate-result-page-button', function () {
                    let result_page = jQuery(this).closest("header").next("main");
                    let conditions = [];
                    let redirect_value = result_page.find('.results-page-redirect').val();
                    let page = wp.editor.getContent(result_page.find('.results-page-template').attr('id'));
                    result_page.find('.results-page-condition').each(function () {
                        conditions.push({
                            'category': $(this).find('.results-page-condition-category').val(),
                            'extra_condition': $(this).find('.results-page-extra-condition-category').val(),
                            'criteria': $(this).find('.results-page-condition-criteria').val(),
                            'operator': $(this).find('.results-page-condition-operator').val(),
                            'value': $(this).find('.results-page-condition-value').val()
                        });
                    });
                    QSMAdminResults.addResultsPage(conditions, page, redirect_value);
                    jQuery('html, body').animate({ scrollTop: jQuery('.results-page:last-child').offset().top - 150 }, 1000);
                    QSMAdminResults.updateResultConditonCount(jQuery('.results-page-when').last());
                });
                $('.save-pages').on('click', function (event) {
                    event.preventDefault();
                    QSMAdminResults.saveResults();
                });
                $('#results-pages').on('click', '.qsm-new-condition', function (event) {
                    event.preventDefault();
                    $page = $(this).closest('.results-page');
                    QSMAdminResults.newCondition($page);
                    QSMAdminResults.updateResultConditonCount($(this).parents('.results-page-when'));
                });
                $('#results-pages').on('click', '.qsm-delete-result-button', function (event) {
                    event.preventDefault();
                    let $page = $(this).closest('.results-page');
                    let asked = qsmKitConfirm({
                        title: qsm_admin_messages.result_page_delete_title,
                        message: qsm_admin_messages.result_page_delete_message,
                        button: qsm_admin_messages.result_page_delete_button
                    }, function () {
                        $page.remove();
                    });
                    if (!asked && confirm(qsm_admin_messages.confirmRemovePage)) {
                        $page.remove();
                    }
                });
                $('#results-pages').on('click', '.delete-condition-button', function (event) {
                    event.preventDefault();
                    let $parent = $(this).parents('.results-page-when');
                    console.log($parent);
                    $(this).closest('.results-page-condition').remove();
                    QSMAdminResults.updateResultConditonCount($parent);
                });
            });
        }
    } else if (jQuery('body').hasClass('qsm_page_qmn_global_settings')) {
        if (window.location.href.indexOf('tab=quiz-default-template') > 0) {
            // Click handler for .qsm-view-templates-list
            $(document).on('click', '.qsm-view-templates-list', function() {
                let type = $(this).data('type');
                // Strip 'global_' prefix if present to match modal ID
                let modalType = type.replace('global_', '');
                MicroModal.show('qsm-' + modalType + '-page-templates');
                // Initialize tab state - show QSM Templates, hide My Templates
                $('.qsm-' + modalType + '-page-tmpl-header-links').removeClass('active');
                $('.qsm-' + modalType + '-page-tmpl-header-links[data-tab="page"]').addClass('active');
                $('.qsm-' + modalType + '-page-template-container').show();
                $('.qsm-' + modalType + '-my-template-container').hide();
                $('.qsm-preview-' + modalType + '-page-template-container').hide();
            });
 
            // Preview button
                jQuery(document).on('click', '.qsm-result-page-template-preview-button, .qsm-result-page-template-card-content', function (e) {
                    e.preventDefault();
                    let indexId = jQuery(this).data('indexid');
                    jQuery('.qsm-result-page-template-container').hide();
                    jQuery('.qsm-preview-result-page-template-container').show();
                    jQuery('.qsm-preview-template-image-close').show();
                    let backgroundImage = jQuery(this).parents('.qsm-result-page-template-card').data('url');
                    jQuery('.qsm-preview-template-image').attr('src', backgroundImage);
                    let scriptTemplate = (typeof qsmDefaultResultsObject === 'undefined') ? null : qsmDefaultResultsObject.script_tmpl[indexId];
                    let all_dependency = (typeof qsmDefaultResultsObject === 'undefined') ? [] : qsmDefaultResultsObject.dependency;
                    let $container = $('.qsm-result-template-dependency-addons');
                    $container.empty();
                    if (scriptTemplate?.dependency) {
                        let templateDependency = scriptTemplate.dependency;
                        if (templateDependency.trim() !== '') {
                            let dependencyIds = new Set(
                                templateDependency.split(',').map(id => Number.parseInt(id.trim()))
                            );
                            let $usedAddonsDiv = $('<div>').addClass('qsm-used-addons');
                            $usedAddonsDiv.append($('<h3>').text((typeof qsmDefaultResultsObject === 'undefined') ? '' : qsmDefaultResultsObject.used_addons));
                            let hasUsedAddons = false;
                            $.each(all_dependency, function(_, dependency) {
                                if (dependencyIds.has(dependency.id)) {
                                    let $anchor = $('<a>').addClass('qsm-result-template-dependency-addon').attr('href', dependency.link).attr('target', '_blank').text(dependency.name);
                                    hasUsedAddons = true;
                                    if (dependency.status === 'activated' || dependency.status === 'installed') {
                                        $anchor.addClass('qsm-result-template-dependency-addon-purple');
                                    } else {
                                        $anchor.addClass('qsm-result-template-dependency-addon-orange');
                                    }
                                    $usedAddonsDiv.append($anchor);
                                }
                            });
                            if (hasUsedAddons) {
                                $container.append($usedAddonsDiv);
                            }
                        }
                    }
                    $container.children().length > 0 ? $container.show() : $container.hide();
                });
                jQuery(document).on('click', '.qsm-result-page-template-header .qsm-result-page-tmpl-header-links', function (e) {
                    QSMAdminResultsAndEmail.headerLinks( jQuery(this), 'result' );
                });
            // Use button for templates - Only global_result handler for Quiz Default Template
                jQuery(document).on('click', '.qsm-result-page-template-use-button, .qsm-global_result-page-template-use-button', function (e) {
                    e.preventDefault();
                    let structure = jQuery(this).data('structure');
                    let indexid = jQuery(this).data('indexid');
                    let type = jQuery(this).closest('.qsm-popup').data('type');
                    let editor_id = 'default_result_template';
                    let templateValue;
                    if (structure == 'default') {
                        templateValue = (typeof qsmDefaultResultsObject !== 'undefined') ? qsmDefaultResultsObject.script_tmpl[indexid].template_content : '';
                    } else if (structure == 'custom') {
                        templateValue = (typeof qsmDefaultResultsObject !== 'undefined') ? qsmDefaultResultsObject.my_tmpl_data[indexid].template_content : '';
                    }
                    let updatedContent = templateValue.replace(/%([^%]+)%/g, '<qsmvariabletag>$1</qsmvariabletag>&nbsp;');
                    updatedContent = qsmConvertContentToShortcode(updatedContent).replace(/\\/g, '');
                    let editor = tinymce.get(editor_id);
                    if (editor) {
                        editor.setContent(updatedContent);
                    } else {
                        $('#' + editor_id).val(updatedContent);
                    }
                    MicroModal.close('qsm-' + type + '-page-templates');
                });
 
            // Tab switching
            $(document).on('click', '.qsm-page-tmpl-header-links', function() {
                let tab = $(this).data('tab');
                let type = $(this).closest('.qsm-popup').data('type');
                $('.qsm-' + type + '-page-tmpl-header-links').removeClass('active');
                $(this).addClass('active');
                if (tab === 'page') {
                    $('.qsm-' + type + '-page-template-container').show();
                    $('.qsm-' + type + '-my-template-container').hide();
                } else {
                    $('.qsm-' + type + '-page-template-container').hide();
                    $('.qsm-' + type + '-my-template-container').show();
                }
            });
 
            // Back button from preview
            $(document).on('click', '.qsm-preview-template-image-close', function() {
                let type = $(this).data('type');
                $('.qsm-preview-' + type + '-page-template-container').hide();
                $('.qsm-' + type + '-page-template-container').show();
            });
        }
    } 

    // Kit template library popups (qsm_result_and_email_popups_for_templates( ..., true )): Global Settings >
    // Default Templates and the quiz Emails tab. Delegated and scoped to .qsm-ui-tmpl-popup, so legacy popups are untouched.
        // Kit template popups: the preview is its own view (tabs hidden, "Use this template" in the footer);
        // the tabs, Back and reopening the popup always return to the list.
        function qsmTmplPopupList($popup) {
            $popup.removeClass('is-previewing');
            $popup.find('.qsm-ui-tmpl-preview, .qsm-preview-template-image-close').hide();
            $popup.find('.qsm-ui-tmpl-preview-meta').prop('hidden', true).empty();
            $popup.find('.qsm-popup__title').each(function () {
                if ($(this).attr('data-list-title')) {
                    $(this).text($(this).attr('data-list-title'));
                }
            });
        }
        // Preview header: the template name, then "Requires:" and the add-ons it uses (active ones ticked).
        function qsmTmplPreviewHeader($popup, indexId) {
            // Global Settings localizes qsmDefault*Object, the quiz tabs qsm*Object (same shape).
            let data = $popup.is('#qsm-email-page-templates') ? (window.qsmDefaultEmailsObject || window.qsmEmailsObject) : (window.qsmDefaultResultsObject || window.qsmResultsObject);
            let tmpl = data?.script_tmpl?.[indexId] ?? null;
            let $title = $popup.find('.qsm-popup__title');
            let $meta = $popup.find('.qsm-ui-tmpl-preview-meta').empty();
            if (!$title.attr('data-list-title')) {
                $title.attr('data-list-title', $title.text().trim());
            }
            if (tmpl?.template_name) {
                $title.text(tmpl.template_name);
            }
            let ids = tmpl?.dependency ? String(tmpl.dependency).split(',').map(id => Number.parseInt(id.trim(), 10)) : [];
            let deps = (data?.dependency ?? []).filter(dep => ids.includes(Number(dep.id)));
            if (deps.length) {
                $meta.append($('<span>').addClass('qsm-ui-tmpl-req-label').text($meta.attr('data-label')));
                deps.forEach(function (dep) {
                    let active = 'activated' === dep.status;
                    let $chip = $('<a>').addClass('qsm-ui-tmpl-req').toggleClass('is-active', active).attr({ href: dep.link, target: '_blank', rel: 'noopener noreferrer' });
                    $chip.append($popup.find('.qsm-ui-tmpl-req-icon').html()).append($('<span>').text(dep.name));
                    if (active) {
                        $chip.append($popup.find('.qsm-ui-tmpl-req-check').html());
                    }
                    $meta.append($chip);
                });
            } else {
                $meta.append($('<span>').addClass('qsm-ui-tmpl-req-label').text($meta.attr('data-none')));
            }
            $meta.prop('hidden', false);
        }
        $(document).on('click', '.qsm-ui-tmpl-popup .qsm-email-page-template-preview-button, .qsm-ui-tmpl-popup .qsm-email-page-template-card-content, .qsm-ui-tmpl-popup .qsm-result-page-template-preview-button, .qsm-ui-tmpl-popup .qsm-result-page-template-card-content', function () {
            let $popup = $(this).closest('.qsm-ui-tmpl-popup');
            let indexId = $(this).data('indexid');
            $popup.addClass('is-previewing');
            $popup.find('.qsm-ui-tmpl-mine').hide();
            qsmTmplPreviewHeader($popup, indexId);
            $popup.find('[data-qsm-tmpl-preview-use]').attr('data-indexid', indexId).data('indexid', indexId);
            $popup.find('.qsm-popup__content').scrollTop(0);
        });
        $(document).on('click', '.qsm-ui-tmpl-popup .qsm-preview-template-image-close, .qsm-ui-tmpl-popup .qsm-ui-tmpl-tabs a', function () {
            qsmTmplPopupList($(this).closest('.qsm-ui-tmpl-popup'));
        });
        $(document).on('click', '.qsm-ui-tmpl-popup .qsm-preview-template-image-close', function () {
            let $popup = $(this).closest('.qsm-ui-tmpl-popup');
            $popup.find('.qsm-ui-tmpl-tabs a').removeClass('active').filter('[data-tab="page"]').addClass('active');
            $popup.find('.qsm-ui-tmpl-mine').hide();
            $popup.find('.qsm-ui-tmpl-grid').show();
        });
        // Opening the popup always starts on QSM Templates, whatever view it was closed in (preview, My Templates).
        $(document).on('click', '.qsm-view-templates-list, .qsm-start-with-template', function () {
            let $popup = $('.qsm-ui-tmpl-popup');
            qsmTmplPopupList($popup);
            $popup.find('.qsm-ui-tmpl-tabs a').removeClass('active').filter('[data-tab="page"]').addClass('active');
            $popup.find('.qsm-ui-tmpl-mine').hide();
            $popup.find('.qsm-ui-tmpl-grid').show();
        });
        // Save as Template popover (kit): Global Settings > Default Templates and the quiz Emails tab.
        $(document).on('click', '.qsm-ui-tmpl-save', function () {
            $(this).siblings('.qsm-ui-tmpl-pop').find('.qsm-ui-tmpl-pop-msg').text('').removeClass('is-error');
        });
        $(document).on('change', '.qsm-ui-tmpl-pop .qsm-insert-template-action', function () {
            let isReplace = 'replace' === $(this).val();
            $(this).closest('.qsm-ui-tmpl-pop').find('.qsm-ui-tmpl-pop-label').each(function () {
                $(this).text($(this).attr(isReplace ? 'data-replace' : 'data-new'));
                $(this).attr('for', isReplace ? '' : $(this).siblings('.qsm-insert-page-template-title').attr('id'));
            });
            $('.qsm-ui-tmpl-pop-msg').text('').removeClass('is-error');
        });
        $(document).on('click', '.qsm-ui-tmpl-pop-cancel', function () {
            let $pop = $(this).closest('.qsm-ui-tmpl-pop');
            // After the click reaches the popover's wrapper, which opens the popover.
            setTimeout(function () {
                $pop.hide().find('.qsm-ui-tmpl-pop-msg').text('').removeClass('is-error');
            }, 0);
        });
        $(document).on('input change', '.qsm-ui-tmpl-pop .qsm-insert-page-template-title, .qsm-ui-tmpl-pop .qsm-ui-tmpl-pop-select', function () {
            $(this).closest('.qsm-ui-tmpl-pop').find('.qsm-ui-tmpl-pop-msg').text('').removeClass('is-error');
        });

    jQuery(document).on('click', '.qsm-toggle-result-page-button, .qsm-toggle-email-template-button', function () {
        let $main = jQuery(this).closest("header").next("main");
        // Kit header (Emails tab): the chevron turns with aria-expanded.
        jQuery(this).attr('aria-expanded', $main.is(':visible') ? 'false' : 'true');
        $main.slideToggle();
        let $img = jQuery(this).find('img');
        let currentSrc = $img.attr('src');
        let arrowUpImage = qsm_admin_messages.arrow_up_image;
        let arrowDownImage = qsm_admin_messages.arrow_down_image;

        // Toggle the image
        if (currentSrc === arrowUpImage) {
            $img.attr('src', arrowDownImage);
        } else {
            $img.attr('src', arrowUpImage);
        }
    });
    jQuery(document).on('click', '.qsm-settings-box-result-button, .qsm-settings-box-email-button, .qsm-settings-box-default-template-button', function () {
        jQuery('.qsm-more-settings-box-details, .qsm-insert-template-wrap').hide();
        jQuery('.qsm-settings-box-details').not(jQuery(this).parents('.qsm-template-btn-group').find('.qsm-settings-box-details')).hide();
        jQuery(this).parents('.qsm-template-btn-group').find('.qsm-settings-box-details').toggle();
    });

    jQuery(document).on('click', '.qsm-more-settings-box-result-button, .qsm-more-settings-box-email-button, .qsm-more-settings-box-default-template-button', function () {
        jQuery('.qsm-settings-box-details, .qsm-insert-template-wrap').hide();
        jQuery('.qsm-more-settings-box-details').not(jQuery(this).parents('.qsm-template-btn-group').find('.qsm-more-settings-box-details')).hide();
        jQuery(this).parents('.qsm-template-btn-group').find('.qsm-more-settings-box-details').toggle();
    });

    jQuery(document).on('click', function (e) {
        // Check if the click was outside .qsm-template-btn-group
        if (!jQuery(e.target).closest('.qsm-template-btn-group').length) {
            jQuery('.qsm-settings-box-details, .qsm-more-settings-box-details, .qsm-insert-template-wrap').hide();
        }
        // Clicks inside an email's or a results page's content area keep the "/" variable picker open.
        if (!$(e.target).closest('.email-show, .results-page-show').length) {
            let autocomplete =  jQuery(document).find('.qsm-autocomplete');
            autocomplete.remove();
        }
    });

    $(document).on('click', '.qsm_global_settings .qsm-generate-api-key', function (event) {
        event.preventDefault();
        if (!$(this).hasClass('confirmation') || confirm(qsm_api_object.confirmation_message)) {
            $.ajax({
                type: "POST",
                url: ajaxurl,
                data: {
                    action: 'regenerate_api_key',
                    nonce: qsm_api_object.nonce
                },
                success: function (response) {
                    $(".qsm_global_settings .qsm-api-key-input").val(response.data);
                },
                error: function (xhr, status, error) {
                    alert("Error: " + error);
                }
            });
        }
    });

    jQuery(document).on('click', '.qsm-mark-as-default', function () {
        jQuery('.qsm-mark-as-default').not(jQuery(this)).prop('checked', false);
    })
    jQuery(document).on('click', '.qsm-upgrade-popup-advanced-assessment-variable', function () {
        MicroModal.show('modal-advanced-assessment');
    });
    function qsmHandleConditionChange(containerClass, extraCategoryClass, operatorClass, criteriaClass, defaultValueClass) {
        jQuery(document).on('change', '.' + containerClass + '-category', function () {
            let container = jQuery(this).closest('.' + containerClass);
            let extraCategory = container.find('.' + extraCategoryClass);
            container.find('.' + extraCategoryClass + '-container .qsm-extra-condition-label').html( container.find('.' + containerClass + '-category option:selected' ).text());
            if ('quiz' == jQuery(this).val() || '' == jQuery(this).val()) {
                extraCategory.closest('.' + extraCategoryClass + '-container').hide();
                container.find('.' + operatorClass).closest('.' + operatorClass + '-container').show();
                container.find('.' + operatorClass).prev('label').text(qsm_admin_messages.condition);
                container.find('.' + criteriaClass).closest('.' + criteriaClass + '-container').show();
                container.find('.' + defaultValueClass).closest('.' + defaultValueClass + '-container').show();
                container.find('.' + operatorClass + ' option').hide().prop("selected", false);
                container.find('.' + operatorClass + ' option.default_operator').show().prop("selected", true);
                container.find('option.qsm-score-criteria').show();
                container.find('.' + criteriaClass + ' option.qsm-points-criteria').prop("selected", true);
            } else if ('category' == jQuery(this).val()) {
                extraCategory.closest('.' + extraCategoryClass + '-container').show();
                container.find('.' + criteriaClass).closest('.' + criteriaClass + '-container').show();
                container.find('.' + operatorClass).prev('label').text(qsm_admin_messages.condition);
                container.find('.' + operatorClass).closest('.' + operatorClass + '-container').show();
                extraCategory.find('option').prop("selected", false).hide();
                extraCategory.find('.qsm-condition-category').show();
                container.find('.' + defaultValueClass).closest('.' + defaultValueClass + '-container').show();
                container.find('.' + criteriaClass + ' option.qsm-points-criteria').prop("selected", true);
                extraCategory.find('option:visible:first').prop("selected", true);
                container.find('.' + operatorClass + ' option').hide().prop("selected", true);
                container.find('.' + operatorClass + ' option.default_operator').show().prop("selected", true);
                container.find('option.qsm-score-criteria').show();
            } else if ('option-pro' == jQuery(this).val() || 'label-pro' == jQuery(this).val()) {
                jQuery(this).val('quiz');
                MicroModal.show('modal-advanced-assessment');
            }
        });
    }

    function qsmHandleOperatorChange(containerClass, defaultValueClass) {
        jQuery(document).on('change', '.' + containerClass + '-operator', function () {
            let selectedOption = jQuery(this).find('option:selected');
            if (selectedOption.hasClass('default_operator')) {
                jQuery(this).closest('.' + containerClass).find('.' + defaultValueClass + '-container').show();
            }
        });
    }

    // Usage
    qsmHandleConditionChange('results-page-condition', 'results-page-extra-condition-category', 'results-page-condition-operator', 'results-page-condition-criteria', 'condition-default-value');
    qsmHandleOperatorChange('results-page-condition', 'condition-default-value');
    qsmHandleConditionChange('email-condition', 'email-extra-condition-category', 'email-condition-operator', 'email-condition-criteria', 'condition-default-value');
    qsmHandleOperatorChange('email-condition', 'condition-default-value');

}(jQuery));

function qsm_check_email_sent_option() {
    if (jQuery('input[name="send_email"]').prop('checked') === true) {
        jQuery('#check_already_sent_email input[name="check_already_sent_email"]').prop( 'disabled', false );
        jQuery('#check_already_sent_email').show();
    } else {
        jQuery('#check_already_sent_email input[name="check_already_sent_email"]').prop( 'disabled', true );
        jQuery('#check_already_sent_email').hide();
    }
}
/**
 * QSM - failed submission data table action
 */
(function ($) {
    qsm_check_email_sent_option();
    $(document).on('change', 'input[name="send_email"]', function (event) {
        event.preventDefault();
        qsm_check_email_sent_option();
    });
    function submit_failed_submission_action_notice( res ) {
        if ( 'object' !== typeof res || null === res || undefined === res.message  ) {
            return false;
        }
       let noticeEl = $( '#qmn-failed-submission-table-message' );
       if ( 0 < noticeEl.length ) {
            let remove_notice_type_class = 'success' === res.status ? 'notice-error' : 'notice-success';
            noticeEl.removeClass( remove_notice_type_class );
            noticeEl.addClass( 'notice-'+res.status );
            noticeEl.find( '.notice-message' ).text(
                res.message
            );
            noticeEl.removeClass( 'display-none-notice' );
       }
    }

    function submit_failed_submission_action_form( formData, ) {

        // check for required data
        if ( undefined === formData || null === formData || -1 == formData.quiz_action || 0 === formData.post_ids.length ) {
            submit_failed_submission_action_notice( {
                status:"error",
                message:"Missing form action or data"
            } );
            return false;
        }

        // quiz action
        formData.action = 'qsm_action_failed_submission_table';

        // Disable conatiner for further any action
        let containerDiv = $("#qmn-failed-submission-conatiner");
            containerDiv.toggleClass('qsm-pointer-events-none');

        // Actiion one by one
        formData.post_ids.forEach( post_id => {
            formData.post_id = post_id;
            let action_link_wrap = $( '#action-link-'+post_id );
            let action_link_html = action_link_wrap.html();
            action_link_wrap.html( 'processing...');
            $.ajax({
                type: 'POST',
                url: ajaxurl,
                data: formData,
                success: function (response) {
                    // notice.
                    submit_failed_submission_action_notice( response.data );

                    // enable click pointer
                    containerDiv.removeClass('qsm-pointer-events-none');

                    // add success icon
                    if ( response.success ) {
                        action_link_wrap.html( '<span class="qsm-ui-badge is-success">' + qsm_admin_messages.qsm_fs_processed + '</span>' );
                    } else {
                        action_link_wrap.html( '<span class="qsm-ui-badge is-danger">' + qsm_admin_messages.qsm_fs_failed + '</span>' );
                    }

                    // Remove row if trashed
                    if ( 'trash' === formData.quiz_action ) {
                        $( '#qsm-submission-row-'+post_id ).remove();
                    }

                },
                error: function ( jqXHR, textStatus, errorThrown ) {
                    // undo action link
                    action_link_wrap.html( action_link_html );

                    // enable click pointer
                    containerDiv.removeClass('qsm-pointer-events-none');

                    // error notice
                    submit_failed_submission_action_notice( {
                        status:"error",
                        message:errorThrown
                    } );
                }
            });
        });

    }

    // Submit Form. Delete asks in the kit confirm popup first.
    let qsmFailedSubmissionDeleteConfirmed = false;
    $( document ).on( 'click', '.qsm-failed-submission-delete-confirm', function( e ) {
        e.preventDefault();
        qsmFailedSubmissionDeleteConfirmed = true;
        if ( 'undefined' !== typeof MicroModal ) {
            MicroModal.close( 'qsm-failed-submission-delete-popup' );
        }
        $( '#failed-submission-action-form' ).trigger( 'submit' );
    });
    $( document ).on( 'submit', '#failed-submission-action-form', function( e ) {
        e.preventDefault();
        let bulkAction = $( '#failed-submission-action-form #bulk-action-selector-top' ).val();
        if ( 'trash' === bulkAction && ! qsmFailedSubmissionDeleteConfirmed && 'undefined' !== typeof MicroModal && $( '#qsm-failed-submission-delete-popup' ).length && $( '#failed-submission-action-form input[name="post_id[]"]:checked' ).length ) {
            MicroModal.show( 'qsm-failed-submission-delete-popup' );
            return;
        }
        qsmFailedSubmissionDeleteConfirmed = false;
        let formData = {
            qmnnonce: $('#failed-submission-action-form input[name="qmnnonce"]').val(),
            post_ids: [],
            quiz_action: $('#failed-submission-action-form #bulk-action-selector-top').val()
        };
         // Select all checkboxes with the name attribute 'post_id[]'
         let checkedCheckboxes = $('#failed-submission-action-form input[type="checkbox"][name="post_id[]"]:checked');

         // Iterate over each checked checkbox
         checkedCheckboxes.each(function() {
            formData.post_ids.push( $(this).val() );
         });

         submit_failed_submission_action_form( formData );
    } );

    // Dismiss notification
    $( document ).on( 'click', '#qmn-failed-submission-table-message .notice-dismiss', function( e ) {
        e.preventDefault();
        $(this).parent().addClass( 'display-none-notice' );
    });

    // On click retrieve link
    $( document ).on( 'click', '.qmn-retrieve-failed-submission-link', function( e ) {
        e.preventDefault();

        submit_failed_submission_action_form( {
            qmnnonce: $('#failed-submission-action-form input[name="qmnnonce"]').val(),
            post_ids: [ $(this).attr('post-id') ],
            quiz_action:'retrieve'
        } );
    } );

    // Run failed ALTER TABLE query via ajax on notification button click
    $( document ).on( 'click', '.qsm-check-db-fix-btn', function( e ) {
        e.preventDefault();
        let dbFixBtn = $( this );
        let formData = {
            action: 'qsm_check_fix_db',
            qmnnonce: $( this ).data( 'nonce' ),
            query: $( this ).data( 'query' ),
        };
        dbFixBtn.attr( 'disabled', true ).addClass( 'is-loading' );
        $.ajax({
            type: 'POST',
            url: ajaxurl,
            data: formData,
            success: function (response) {
                if ( response.success ) {
                    QSMAdmin.displayAlert(response.data.message, 'success');
                    let $table = dbFixBtn.closest('table');
                    dbFixBtn.parents('tr').remove();
                    // Failed Database Queries page: keep the count badge in step, and show the empty state once the last query has run.
                    if ( $table.hasClass('qsm-ui-fdq-table') ) {
                        const left = $table.find('tbody tr').length;
                        $('.qsm-ui-fdq-count .qsm-ui-badge').text(left).toggleClass('is-warning', left > 0).toggleClass('is-success', 0 === left);
                        if ( ! left ) {
                            $table.closest('.qsm-ui-table-wrap').remove();
                            $('.qsm-ui-fdq-empty').prop('hidden', false);
                        }
                    }
                } else {
                    QSMAdmin.displayAlert(response.data.message, 'error');
                }
                dbFixBtn.attr( 'disabled', false ).removeClass( 'is-loading' );
            },
            error: function (jqXHR) {
                QSMAdmin.displayAlert(jqXHR.responseText, 'error');
                dbFixBtn.attr( 'disabled', false ).removeClass( 'is-loading' );
            }
        });
    } );

}(jQuery));

jQuery(document).ready(function() {
    jQuery(document).on('input', '.question-title', function() {
        this.style.height = 'auto';
        this.style.height = (this.scrollHeight) + 'px';
    });
});

/* Template Variables popup (#show-all-variable): live search over the variable cards. */
jQuery(function ($) {
    $(document).on('input', '#qsm-ui-cp-vars-search-input', function () {
        const term = $.trim($(this).val()).toLowerCase();
        const $popup = $(this).closest('#show-all-variable');
        let shown = 0;
        $popup.find('.qsm-ui-cp-var').each(function () {
            const match = !term || $(this).text().toLowerCase().indexOf(term) !== -1;
            $(this).prop('hidden', !match);
            if (match) { shown++; }
        });
        $popup.find('.qsm-ui-cp-vars-grid').each(function () {
            const group = $(this).attr('data-qsm-vars-group');
            const empty = !$(this).children('.qsm-ui-cp-var:not([hidden])').length;
            $(this).prop('hidden', empty);
            $popup.find('.qsm-ui-cp-vars-group-head[data-qsm-vars-group="' + group + '"]').prop('hidden', empty);
        });
        $popup.find('.qsm-ui-cp-vars-none').prop('hidden', shown > 0);
    });
});
