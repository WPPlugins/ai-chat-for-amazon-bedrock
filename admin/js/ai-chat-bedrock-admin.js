(function ($) {
    'use strict';

    const settings = window.ai_chat_bedrock_admin || {};
    const i18n = settings.i18n || {};

    const AIChatBedrockAdmin = {
        showNotice: function (message, type) {
            const allowed = ['success', 'error', 'warning', 'info'];
            type = allowed.indexOf(type) === -1 ? 'info' : type;
            const $notice = $('<div>', { 'class': 'notice notice-' + type + ' is-dismissible' });
            $notice.append($('<p>').text(String(message || '')));
            const $button = $('<button>', { type: 'button', 'class': 'notice-dismiss' });
            $button.append($('<span>', { 'class': 'screen-reader-text', text: 'Dismiss this notice.' }));
            $notice.append($button);
            $('.wrap h1').first().after($notice);
            $button.on('click', function () { $notice.remove(); });
        },

        post: function (action, data) {
            return $.ajax({
                url: settings.ajax_url,
                method: 'POST',
                dataType: 'json',
                data: $.extend({ action: action, nonce: settings.nonce }, data || {})
            });
        },

        errorMessage: function (xhr) {
            const response = xhr && xhr.responseJSON;
            if (response && response.data && response.data.message) {
                return response.data.message;
            }
            return i18n.ajax_error || 'The request could not be completed.';
        }
    };

    function bindModelRefresh() {
        const $button = $('#aicfab-refresh-models');
        if (!$button.length) {
            return;
        }
        const $status = $('#aicfab-refresh-models-status');

        $button.on('click', function () {
            $button.prop('disabled', true);
            $status.text(i18n.refreshing || 'Refreshing…');

            AIChatBedrockAdmin.post('ai_chat_bedrock_refresh_models').done(function (response) {
                if (response && response.success && response.data && response.data.message) {
                    $status.text(response.data.message);
                    AIChatBedrockAdmin.showNotice(response.data.message, 'success');
                } else {
                    $status.text('');
                    AIChatBedrockAdmin.showNotice(i18n.ajax_error || 'The request could not be completed.', 'error');
                }
            }).fail(function (xhr) {
                $status.text('');
                AIChatBedrockAdmin.showNotice(AIChatBedrockAdmin.errorMessage(xhr), 'error');
            }).always(function () {
                $button.prop('disabled', false);
            });
        });
    }

    function statusLabel(status) {
        if ('pass' === status) {
            return i18n.status_pass || 'Pass';
        }
        if ('fail' === status) {
            return i18n.status_fail || 'Action required';
        }
        return i18n.status_warn || 'Review';
    }

    function renderChecks(checks) {
        const $tbody = $('#aicfab-diagnostics-table tbody');
        if (!$tbody.length) {
            return;
        }
        $tbody.empty();

        checks.forEach(function (check) {
            const status = String(check.status || 'warn');
            const $row = $('<tr>', { 'data-check': String(check.id || '') });
            $row.append($('<td>').text(String(check.label || '')));
            $row.append($('<td>', { 'class': 'aicfab-status aicfab-status-' + status }).text(statusLabel(status)));
            $row.append($('<td>').text(String(check.message || '')));
            $tbody.append($row);
        });
    }

    function bindDiagnostics() {
        const $button = $('#aicfab-run-diagnostics');
        if (!$button.length) {
            return;
        }
        const $status = $('#aicfab-diagnostics-status');

        $button.on('click', function () {
            $button.prop('disabled', true);
            $status.text(i18n.testing || 'Testing…');

            AIChatBedrockAdmin.post('ai_chat_bedrock_run_diagnostics').done(function (response) {
                if (response && response.success && response.data && Array.isArray(response.data.checks)) {
                    renderChecks(response.data.checks);
                    $status.text('');
                } else {
                    $status.text('');
                    AIChatBedrockAdmin.showNotice(i18n.ajax_error || 'The request could not be completed.', 'error');
                }
            }).fail(function (xhr) {
                $status.text('');
                AIChatBedrockAdmin.showNotice(AIChatBedrockAdmin.errorMessage(xhr), 'error');
            }).always(function () {
                $button.prop('disabled', false);
            });
        });
    }

    $(function () {
        bindModelRefresh();
        bindDiagnostics();
    });

    window.AIChatBedrockAdmin = AIChatBedrockAdmin;
})(jQuery);
