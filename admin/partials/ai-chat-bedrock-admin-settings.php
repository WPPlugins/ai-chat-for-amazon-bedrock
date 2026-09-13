<?php
/** Settings view. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap">
	<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
	<?php settings_errors( 'ai_chat_bedrock_settings' ); ?>
	<form method="post" action="options.php">
		<?php
		settings_fields( 'ai_chat_bedrock_settings' );
		do_settings_sections( 'ai_chat_bedrock_settings' );
		submit_button();
		?>
	</form>
	<div class="ai-chat-bedrock-settings-info">
		<h2><?php esc_html_e( 'Production guidance', 'ai-chat-for-amazon-bedrock' ); ?></h2>
		<ul>
			<li><?php esc_html_e( 'Use a dedicated least-privilege IAM identity with only bedrock:InvokeModel for the selected models.', 'ai-chat-for-amazon-bedrock' ); ?></li>
			<li><?php esc_html_e( 'Prefer credentials defined in wp-config.php constants so secrets are not stored in the database.', 'ai-chat-for-amazon-bedrock' ); ?></li>
			<li><?php esc_html_e( 'Guest chat is disabled by default because every request can incur AWS charges.', 'ai-chat-for-amazon-bedrock' ); ?></li>
			<li><?php esc_html_e( 'Rotate AWS credentials immediately if database or WordPress administrator access is compromised.', 'ai-chat-for-amazon-bedrock' ); ?></li>
		</ul>
	</div>
</div>
