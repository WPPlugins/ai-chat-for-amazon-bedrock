<?php
/**
 * Internationalization support.
 *
 * @package AI_Chat_Bedrock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AI_Chat_Bedrock_i18n {
	public function load_plugin_textdomain() {
		load_plugin_textdomain(
			'ai-chat-for-amazon-bedrock',
			false,
			dirname( plugin_basename( AI_CHAT_BEDROCK_PLUGIN_DIR . 'ai-chat-for-amazon-bedrock.php' ) ) . '/languages/'
		);
	}
}
