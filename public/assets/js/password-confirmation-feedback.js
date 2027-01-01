(function () {
    'use strict';

    var MATCH_MESSAGE = 'Passwords match';
    var MISMATCH_MESSAGE = 'Passwords do not match';

    function ensureStyles() {
        if (document.getElementById('password-match-feedback-styles')) {
            return;
        }

        var style = document.createElement('style');
        style.id = 'password-match-feedback-styles';
        style.textContent = [
            '.password-match-feedback{display:none;margin-top:8px;font-size:14px;font-weight:500;}',
            '.password-match-feedback.is-visible{display:block;}',
            '.password-match-feedback.is-match{color:#198754;}',
            '.password-match-feedback.is-mismatch{color:#dc3545;}',
            '[data-theme="dark"] .password-match-feedback.is-match{color:#86efac;}',
            '[data-theme="dark"] .password-match-feedback.is-mismatch{color:#fca5a5;}'
        ].join('');
        document.head.appendChild(style);
    }

    function groupId(feedback) {
        return feedback.getAttribute('data-password-match-feedback') || feedback.id || '';
    }

    function updateFeedback(passwordInput, confirmationInput, feedback) {
        var passwordValue = passwordInput.value;
        var confirmationValue = confirmationInput.value;

        if (passwordValue.length === 0 || confirmationValue.length === 0) {
            feedback.textContent = '';
            feedback.hidden = true;
            feedback.classList.remove('is-visible', 'is-match', 'is-mismatch');
            return;
        }

        var matches = passwordValue === confirmationValue;
        feedback.hidden = false;
        feedback.textContent = matches ? MATCH_MESSAGE : MISMATCH_MESSAGE;
        feedback.classList.add('is-visible');
        feedback.classList.toggle('is-match', matches);
        feedback.classList.toggle('is-mismatch', !matches);
    }

    function inputsFor(feedback) {
        var id = groupId(feedback);

        if (!id) {
            return null;
        }

        var passwordInput = document.querySelector('[data-password-match-password="' + id + '"]');
        var confirmationInput = document.querySelector('[data-password-match-confirmation="' + id + '"]');

        if (!passwordInput || !confirmationInput) {
            return null;
        }

        return {
            passwordInput: passwordInput,
            confirmationInput: confirmationInput
        };
    }

    function bindFeedback(feedback) {
        var inputs = inputsFor(feedback);

        if (!inputs) {
            return;
        }

        var update = function () {
            updateFeedback(inputs.passwordInput, inputs.confirmationInput, feedback);
        };

        inputs.passwordInput.addEventListener('input', update);
        inputs.confirmationInput.addEventListener('input', update);
        update();
    }

    function refreshAll() {
        document.querySelectorAll('[data-password-match-feedback]').forEach(function (feedback) {
            var inputs = inputsFor(feedback);

            if (inputs) {
                updateFeedback(inputs.passwordInput, inputs.confirmationInput, feedback);
            }
        });
    }

    function init() {
        ensureStyles();
        document.querySelectorAll('[data-password-match-feedback]').forEach(bindFeedback);
    }

    window.refreshPasswordConfirmationFeedback = refreshAll;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
