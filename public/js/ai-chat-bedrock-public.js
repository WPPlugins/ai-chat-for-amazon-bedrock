(function ($) {
    'use strict';

    function escapeHtml(value) {
        return $('<div>').text(String(value == null ? '' : value)).html();
    }

    function formatMessage(value) {
        let text = escapeHtml(value);
        text = text.replace(/```([\s\S]*?)```/g, '<pre><code>$1</code></pre>');
        text = text.replace(/`([^`]+)`/g, '<code>$1</code>');
        text = text.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>');
        text = text.replace(/\*([^*]+)\*/g, '<em>$1</em>');
        return text.replace(/\n/g, '<br>');
    }

    function avatar(isUser) {
        return $('<div>', {
            'class': 'ai-chat-bedrock-avatar',
            'aria-hidden': 'true',
            text: isUser ? 'You' : 'AI'
        });
    }

    $('.ai-chat-bedrock-container').each(function () {
        const $container = $(this);
        const $messages = $container.find('.ai-chat-bedrock-messages');
        const $textarea = $container.find('.ai-chat-bedrock-textarea');
        const $submit = $container.find('.ai-chat-bedrock-submit');
        const $clear = $container.find('.ai-chat-bedrock-clear');
        const $form = $container.find('.ai-chat-bedrock-form');
        let history = [];
        let pending = false;

        function scrollToBottom() {
            $messages.scrollTop($messages.prop('scrollHeight'));
        }

        function addMessage(content, isUser) {
            const $content = $('<div>', { 'class': 'ai-chat-bedrock-message-content' }).html(formatMessage(content));
            const $message = $('<div>', { 'class': 'ai-chat-bedrock-message ' + (isUser ? 'user-message' : 'ai-message') });
            $message.append(avatar(isUser), $content);
            $messages.find('.ai-chat-bedrock-welcome-message').remove();
            $messages.append($message);
            history.push({ role: isUser ? 'user' : 'assistant', content: String(content) });
            history = history.slice(-12);
            scrollToBottom();
        }

        function showError(message) {
            const $error = $('<div>', { 'class': 'ai-chat-bedrock-error', role: 'alert' }).text(message);
            $messages.append($error);
            scrollToBottom();
        }

        function setPending(value) {
            pending = value;
            $textarea.prop('disabled', value);
            $submit.prop('disabled', value);
            $container.attr('aria-busy', value ? 'true' : 'false');
        }

        function submitMessage(event) {
            if (event) {
                event.preventDefault();
            }
            if (pending) {
                return;
            }
            const message = String($textarea.val() || '').trim();
            if (!message) {
                return;
            }
            if (message.length > Number(ai_chat_bedrock_params.max_message_chars || 4000)) {
                showError(ai_chat_bedrock_params.i18n.too_long);
                return;
            }

            const requestHistory = history.slice(-12);
            addMessage(message, true);
            $textarea.val('');
            setPending(true);
            const $typing = $('<div>', { 'class': 'ai-chat-bedrock-message ai-message ai-chat-bedrock-typing', text: '…' });
            $messages.append($typing);

            $.ajax({
                url: ai_chat_bedrock_params.ajax_url,
                method: 'POST',
                dataType: 'json',
                data: {
                    action: 'ai_chat_bedrock_message',
                    nonce: ai_chat_bedrock_params.nonce,
                    message: message,
                    history: JSON.stringify(requestHistory)
                }
            }).done(function (response) {
                $typing.remove();
                if (response && response.success && response.data && typeof response.data.message === 'string') {
                    addMessage(response.data.message, false);
                } else {
                    showError(response && response.data && response.data.message ? response.data.message : ai_chat_bedrock_params.i18n.generic_error);
                }
            }).fail(function (xhr) {
                $typing.remove();
                const response = xhr.responseJSON;
                showError(response && response.data && response.data.message ? response.data.message : ai_chat_bedrock_params.i18n.generic_error);
            }).always(function () {
                setPending(false);
                $textarea.trigger('focus');
            });
        }

        $form.on('submit', submitMessage);
        $submit.on('click', submitMessage);
        $textarea.on('keydown', function (event) {
            if ('Enter' === event.key && !event.shiftKey) {
                submitMessage(event);
            }
        });
        $clear.on('click', function () {
            if (!window.confirm(ai_chat_bedrock_params.i18n.clear_confirm)) {
                return;
            }
            history = [];
            $messages.empty();
            const $welcome = $('<div>', { 'class': 'ai-chat-bedrock-welcome-message' });
            const $message = $('<div>', { 'class': 'ai-chat-bedrock-message ai-message' });
            $message.append(avatar(false), $('<div>', { 'class': 'ai-chat-bedrock-message-content' }).text(ai_chat_bedrock_params.welcome_message));
            $messages.append($welcome.append($message));
        });
    });
})(jQuery);
