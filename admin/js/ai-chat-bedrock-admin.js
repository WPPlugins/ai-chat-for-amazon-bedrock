(function ($) {
    'use strict';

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
        }
    };

    window.AIChatBedrockAdmin = AIChatBedrockAdmin;
})(jQuery);
