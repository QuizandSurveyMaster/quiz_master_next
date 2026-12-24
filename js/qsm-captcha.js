/**
 * Captcha question type.
 *
 * The code is issued and checked by the server (php/classes/class-qsm-captcha.php). This
 * script fetches a challenge, draws it on the #mlw_captcha canvas, stores its token in the
 * hidden #mlw_code_captcha input, and checks the typed answer with the server so a typo is
 * reported inline before the quiz is submitted. Used by the legacy and the new renderer.
 */
// Globals on window: other scripts and add-ons read them. window.mlw_code is kept for
// back-compat and holds the code only when the server cannot draw images (no GD).
window.mlw_code = undefined;
window.qsmCaptcha = {
	token: '',
	checkedValue: null,
	valid: false,
	request: null,

	normalize: function (value) {
		return String(value || '').trim().toUpperCase();
	},

	load: function () {
		let $token = jQuery('#mlw_code_captcha');
		if (!$token.length || typeof qsm_captcha_object === 'undefined') {
			return;
		}
		let quizId = $token.closest('form').find('input[name="qmn_quiz_id"]').val() || jQuery('.qmn_quiz_id').first().val();
		qsmCaptcha.token = '';
		qsmCaptcha.checkedValue = null;
		qsmCaptcha.valid = false;
		window.mlw_code = undefined;
		$token.val('');
		jQuery('#mlw_captcha_text').val('');
		jQuery.post(qsm_captcha_object.ajaxurl, { action: 'qsm_get_captcha', quiz_id: quizId }, function (response) {
			if (!response?.success || !response.data?.token) {
				return;
			}
			qsmCaptcha.token = response.data.token;
			$token.val(response.data.token);
			let canvas = document.getElementById('mlw_captcha');
			if (!canvas?.getContext) {
				return;
			}
			let ctx = canvas.getContext('2d');
			ctx.clearRect(0, 0, canvas.width, canvas.height);
			if (response.data.image) {
				let img = new Image();
				img.onload = function () {
					ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
				};
				img.src = response.data.image;
			} else if (response.data.code) {
				window.mlw_code = response.data.code;
				let rtl = 'rtl' === (window.getComputedStyle(canvas).direction || 'ltr');
				ctx.font = 'normal 24px Verdana';
				ctx.strokeStyle = '#000000';
				ctx.textAlign = rtl ? 'right' : 'left';
				ctx.strokeText(window.mlw_code, rtl ? canvas.width - 10 : 10, canvas.height / 2);
			}
		});
	},

	/**
	 * Asks the server whether the typed answer is right. Does not use up the challenge.
	 */
	check: function (value, sync) {
		let answer = qsmCaptcha.normalize(value);
		if (!qsmCaptcha.token || '' === answer || answer === qsmCaptcha.checkedValue) {
			return;
		}
		if (qsmCaptcha.request) {
			qsmCaptcha.request.abort();
		}
		qsmCaptcha.request = jQuery.ajax({
			url: qsm_captcha_object.ajaxurl,
			type: 'POST',
			async: !sync,
			data: { action: 'qsm_check_captcha', token: qsmCaptcha.token, code: answer },
			success: function (response) {
				let data = response?.data || {};
				if (data.expired) {
					qsmCaptcha.load();
					return;
				}
				if (qsmCaptcha.normalize(jQuery('#mlw_captcha_text').val()) !== answer) {
					return;
				}
				qsmCaptcha.checkedValue = answer;
				qsmCaptcha.valid = !!data.valid;
				if (qsmCaptcha.valid) {
					jQuery('#mlw_captcha_text').closest('.qmn_error').removeClass('qmn_error');
				}
			}
		});
	},

	/**
	 * Check used by quiz validation: true only when the server accepted this answer.
	 *
	 * The answer is normally checked while it is typed. When it was not (Enter pressed right
	 * after the last key, autofill, paste), validation is synchronous, so ask the server
	 * synchronously here rather than reject a correct answer.
	 */
	isValid: function (value) {
		let answer = qsmCaptcha.normalize(value);
		if ('' === answer) {
			return false;
		}
		if (answer !== qsmCaptcha.checkedValue) {
			qsmCaptcha.check(answer, true);
		}
		return answer === qsmCaptcha.checkedValue && qsmCaptcha.valid;
	}
};

jQuery(function () {
	qsmCaptcha.load();
	// New renderer: a Captcha on a lazy-loaded page arrives after DOM ready.
	jQuery(document).on('qsm_after_lazy_load', function (e, quizId, pageNumber, $page) {
		if ($page?.find('#mlw_code_captcha').length && !qsmCaptcha.token) {
			qsmCaptcha.load();
		}
	});
	// Something may refill the form after the challenge loaded (the User Dashboard
	// "edit responses" prefill does); always submit the token this page was issued.
	jQuery(document).on('qsm_before_validation', function () {
		if (qsmCaptcha.token) {
			jQuery('#mlw_code_captcha').val(qsmCaptcha.token);
		}
	});
	jQuery(document).on('input change', '#mlw_captcha_text', function (e) {
		let value = qsmCaptcha.normalize(this.value);
		if ('change' === e.type || value.length >= 5) {
			qsmCaptcha.check(value);
		}
	});
});
