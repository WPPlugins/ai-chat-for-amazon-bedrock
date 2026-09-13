<?php
/** Admin overview. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap">
	<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
	<div class="ai-chat-bedrock-admin-content">
		<h2><?php esc_html_e( 'AI Chat for Amazon Bedrock', 'ai-chat-for-amazon-bedrock' ); ?></h2>
		<p><?php esc_html_e( 'Add a rate-limited Amazon Bedrock chat to WordPress with optional, authenticated MCP tools.', 'ai-chat-for-amazon-bedrock' ); ?></p>
		<ol>
			<li><?php esc_html_e( 'Configure least-privilege AWS credentials and select a model.', 'ai-chat-for-amazon-bedrock' ); ?></li>
			<li><?php esc_html_e( 'Test the chat while signed in.', 'ai-chat-for-amazon-bedrock' ); ?></li>
			<li><?php esc_html_e( 'Add [ai_chat_bedrock] to a page.', 'ai-chat-for-amazon-bedrock' ); ?></li>
			<li><?php esc_html_e( 'Enable guest access only after reviewing AWS budgets and rate limits.', 'ai-chat-for-amazon-bedrock' ); ?></li>
		</ol>
		<p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $this->plugin_name . '-settings' ) ); ?>"><?php esc_html_e( 'Configure settings', 'ai-chat-for-amazon-bedrock' ); ?></a> <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $this->plugin_name . '-test' ) ); ?>"><?php esc_html_e( 'Test chat', 'ai-chat-for-amazon-bedrock' ); ?></a></p>
		<p><a href="https://docs.aws.amazon.com/bedrock/latest/userguide/security-iam.html" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Amazon Bedrock IAM documentation', 'ai-chat-for-amazon-bedrock' ); ?></a></p>
	</div>
</div>
