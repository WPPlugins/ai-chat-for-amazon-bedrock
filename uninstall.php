<?php
/**
 * Plugin uninstall cleanup.
 *
 * @package AI_Chat_Bedrock
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

foreach ( array( 'ai_chat_bedrock_settings', 'ai_chat_bedrock_enable_mcp', 'ai_chat_bedrock_mcp_public_access', 'ai_chat_bedrock_mcp_servers', 'ai_chat_bedrock_db_version' ) as $option ) {
	delete_option( $option );
}

delete_transient( 'ai_chat_bedrock_cache' );

global $wpdb;
$legacy_table = esc_sql( $wpdb->prefix . 'ai_chat_bedrock_history' );
$wpdb->query( "DROP TABLE IF EXISTS `{$legacy_table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange

$pattern = $wpdb->esc_like( '_transient_aicfab_rl_' ) . '%';
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $pattern ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
$timeout_pattern = $wpdb->esc_like( '_transient_timeout_aicfab_rl_' ) . '%';
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $timeout_pattern ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
