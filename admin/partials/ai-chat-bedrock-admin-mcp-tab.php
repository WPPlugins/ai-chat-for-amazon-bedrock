<?php
/** MCP settings view. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap">
	<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
	<div class="ai-chat-bedrock-mcp-settings">
		<h2><?php esc_html_e( 'Model Context Protocol (MCP)', 'ai-chat-for-amazon-bedrock' ); ?></h2>
		<p class="description"><?php esc_html_e( 'External tools can expose data and perform remote actions. Register only servers you operate or trust. Outbound servers must use a public HTTPS URL.', 'ai-chat-for-amazon-bedrock' ); ?></p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="ai_chat_bedrock_enable_mcp"><?php esc_html_e( 'Enable MCP tools', 'ai-chat-for-amazon-bedrock' ); ?></label></th>
				<td><input type="checkbox" id="ai_chat_bedrock_enable_mcp" value="1" <?php checked( get_option( 'ai_chat_bedrock_enable_mcp', false ) ); ?>></td>
			</tr>
			<tr>
				<th scope="row"><label for="ai_chat_bedrock_mcp_public_access"><?php esc_html_e( 'Public WordPress MCP REST access', 'ai-chat-for-amazon-bedrock' ); ?></label></th>
				<td>
					<input type="checkbox" id="ai_chat_bedrock_mcp_public_access" value="1" <?php checked( get_option( 'ai_chat_bedrock_mcp_public_access', false ) ); ?>>
					<p class="description"><?php esc_html_e( 'Disabled by default. When disabled, WordPress authentication is required. Public access exposes read-only published content and is rate limited.', 'ai-chat-for-amazon-bedrock' ); ?></p>
				</td>
			</tr>
		</table>

		<div id="ai-chat-bedrock-mcp-servers-section" class="<?php echo esc_attr( get_option( 'ai_chat_bedrock_enable_mcp', false ) ? '' : 'hidden' ); ?>">
			<h3><?php esc_html_e( 'External MCP servers', 'ai-chat-for-amazon-bedrock' ); ?></h3>
			<div class="ai-chat-bedrock-mcp-add-server">
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="ai_chat_bedrock_mcp_server_name"><?php esc_html_e( 'Server name', 'ai-chat-for-amazon-bedrock' ); ?></label></th><td><input type="text" id="ai_chat_bedrock_mcp_server_name" class="regular-text" maxlength="64" placeholder="my-server"></td></tr>
					<tr><th scope="row"><label for="ai_chat_bedrock_mcp_server_url"><?php esc_html_e( 'HTTPS base URL', 'ai-chat-for-amazon-bedrock' ); ?></label></th><td><input type="url" id="ai_chat_bedrock_mcp_server_url" class="regular-text" placeholder="https://mcp.example.com/api" pattern="https://.*"></td></tr>
				</table>
				<p><button type="button" id="ai_chat_bedrock_add_mcp_server" class="button button-primary"><?php esc_html_e( 'Add server', 'ai-chat-for-amazon-bedrock' ); ?></button></p>
			</div>
			<table class="widefat" id="ai-chat-bedrock-mcp-servers-table">
				<thead><tr><th><?php esc_html_e( 'Name', 'ai-chat-for-amazon-bedrock' ); ?></th><th><?php esc_html_e( 'URL', 'ai-chat-for-amazon-bedrock' ); ?></th><th><?php esc_html_e( 'Status', 'ai-chat-for-amazon-bedrock' ); ?></th><th><?php esc_html_e( 'Tools', 'ai-chat-for-amazon-bedrock' ); ?></th><th><?php esc_html_e( 'Actions', 'ai-chat-for-amazon-bedrock' ); ?></th></tr></thead>
				<tbody><tr class="no-items"><td colspan="5"><?php esc_html_e( 'No MCP servers registered.', 'ai-chat-for-amazon-bedrock' ); ?></td></tr></tbody>
			</table>
		</div>

		<div id="ai-chat-bedrock-mcp-tools-modal" class="ai-chat-bedrock-modal" role="dialog" aria-modal="true" aria-labelledby="aicfab-mcp-tools-title" style="display:none">
			<div class="ai-chat-bedrock-modal-content"><button type="button" class="ai-chat-bedrock-modal-close" aria-label="<?php esc_attr_e( 'Close', 'ai-chat-for-amazon-bedrock' ); ?>">&times;</button><h3 id="aicfab-mcp-tools-title"><?php esc_html_e( 'MCP tools', 'ai-chat-for-amazon-bedrock' ); ?></h3><div id="ai-chat-bedrock-mcp-tools-list"></div></div>
		</div>
	</div>
</div>
