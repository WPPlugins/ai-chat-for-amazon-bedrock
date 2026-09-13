<?php
/** Conversation log view. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! current_user_can( 'manage_options' ) ) {
	return;
}

$enabled  = AI_Chat_Bedrock_Conversations::enabled();
$summary  = AI_Chat_Bedrock_Conversations::summary();
$entries  = AI_Chat_Bedrock_Conversations::recent( 50 );
$settings = admin_url( 'admin.php?page=ai-chat-for-amazon-bedrock-settings' );
?>
<div class="wrap aicfab-dashboard">
	<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

	<?php if ( ! $enabled ) : ?>
		<div class="notice notice-info">
			<p>
				<?php esc_html_e( 'Conversation logging is disabled, so no chat content is stored. Enable it in the settings if you need to review answers for quality or moderation.', 'ai-chat-for-amazon-bedrock' ); ?>
				<a href="<?php echo esc_url( $settings ); ?>"><?php esc_html_e( 'Open settings', 'ai-chat-for-amazon-bedrock' ); ?></a>
			</p>
		</div>
	<?php else : ?>
		<p class="aicfab-lede">
			<?php
			printf(
				/* translators: 1: number of stored entries, 2: retention in days. */
				esc_html__( 'Storing the most recent %1$d exchanges for up to %2$d days. Inform your visitors that chat content is recorded.', 'ai-chat-for-amazon-bedrock' ),
				(int) $summary['count'],
				(int) AI_Chat_Bedrock_Conversations::retention_days()
			);
			?>
		</p>
	<?php endif; ?>

	<div class="aicfab-cards">
		<div class="aicfab-card">
			<h2><?php esc_html_e( 'Stored exchanges', 'ai-chat-for-amazon-bedrock' ); ?></h2>
			<div class="aicfab-metrics">
				<div><span class="aicfab-metric"><?php echo esc_html( number_format_i18n( $summary['count'] ) ); ?></span><span class="aicfab-metric-label"><?php esc_html_e( 'entries', 'ai-chat-for-amazon-bedrock' ); ?></span></div>
				<div><span class="aicfab-metric"><?php echo esc_html( number_format_i18n( $summary['input_tokens'] ) ); ?></span><span class="aicfab-metric-label"><?php esc_html_e( 'input tokens', 'ai-chat-for-amazon-bedrock' ); ?></span></div>
				<div><span class="aicfab-metric"><?php echo esc_html( number_format_i18n( $summary['output_tokens'] ) ); ?></span><span class="aicfab-metric-label"><?php esc_html_e( 'output tokens', 'ai-chat-for-amazon-bedrock' ); ?></span></div>
			</div>
			<?php if ( $summary['oldest'] ) : ?>
				<p class="aicfab-card-detail">
					<?php
					printf(
						/* translators: %s: date of the oldest stored entry. */
						esc_html__( 'Oldest entry: %s', 'ai-chat-for-amazon-bedrock' ),
						esc_html( wp_date( 'Y-m-d H:i', (int) $summary['oldest'] ) )
					);
					?>
				</p>
			<?php endif; ?>
		</div>
	</div>

	<?php if ( ! empty( $entries ) ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin: 12px 0 18px;">
			<?php wp_nonce_field( 'ai_chat_bedrock_clear_conversations' ); ?>
			<input type="hidden" name="action" value="ai_chat_bedrock_clear_conversations">
			<button type="submit" class="button"><?php esc_html_e( 'Delete all stored conversations', 'ai-chat-for-amazon-bedrock' ); ?></button>
		</form>

		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Time', 'ai-chat-for-amazon-bedrock' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Source', 'ai-chat-for-amazon-bedrock' ); ?></th>
					<th scope="col"><?php esc_html_e( 'User', 'ai-chat-for-amazon-bedrock' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Question', 'ai-chat-for-amazon-bedrock' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Answer', 'ai-chat-for-amazon-bedrock' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Tokens', 'ai-chat-for-amazon-bedrock' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $entries as $entry ) : ?>
					<?php $user = $entry['user'] ? get_userdata( (int) $entry['user'] ) : null; ?>
					<tr>
						<td><?php echo esc_html( wp_date( 'Y-m-d H:i', (int) $entry['time'] ) ); ?></td>
						<td><?php echo esc_html( $entry['source'] ); ?></td>
						<td><?php echo esc_html( $user ? $user->display_name : __( 'Guest', 'ai-chat-for-amazon-bedrock' ) ); ?></td>
						<td><?php echo esc_html( wp_trim_words( $entry['question'], 22 ) ); ?></td>
						<td><?php echo esc_html( wp_trim_words( $entry['answer'], 28 ) ); ?></td>
						<td><?php echo esc_html( (int) $entry['input_tokens'] . ' / ' . (int) $entry['output_tokens'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php elseif ( $enabled ) : ?>
		<p class="aicfab-tool-log-empty"><?php esc_html_e( 'No conversations recorded yet.', 'ai-chat-for-amazon-bedrock' ); ?></p>
	<?php endif; ?>
</div>
