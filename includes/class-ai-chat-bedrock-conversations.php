<?php
/**
 * Optional conversation logging.
 *
 * Disabled by default. When a site owner enables it, question and answer text is
 * stored so conversations can be reviewed for quality and moderation. Retention is
 * bounded by both age and row count, entries can be deleted at any time, and the
 * behaviour is disclosed in the plugin readme so administrators can inform users.
 *
 * @package AI_Chat_Bedrock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AI_Chat_Bedrock_Conversations {

	const OPTION_LOG       = 'ai_chat_bedrock_conversations';
	const OPTION_ENABLED   = 'ai_chat_bedrock_log_conversations';
	const OPTION_RETENTION = 'ai_chat_bedrock_log_retention_days';

	const MAX_ENTRIES      = 200;
	const MAX_TEXT         = 2000;
	const DEFAULT_DAYS     = 14;
	const MAX_DAYS         = 90;

	/**
	 * Whether conversation logging is enabled.
	 *
	 * @return bool
	 */
	public static function enabled() {
		$enabled = (bool) get_option( self::OPTION_ENABLED, false );
		return (bool) apply_filters( 'ai_chat_bedrock_log_conversations', $enabled );
	}

	/**
	 * Retention window in days.
	 *
	 * @return int
	 */
	public static function retention_days() {
		$days = absint( get_option( self::OPTION_RETENTION, self::DEFAULT_DAYS ) );
		$days = 0 === $days ? self::DEFAULT_DAYS : $days;
		return (int) max( 1, min( self::MAX_DAYS, $days ) );
	}

	/**
	 * Record one exchange.
	 *
	 * @param string $question Visitor message.
	 * @param string $answer   Model answer.
	 * @param array  $context  Optional usage, source and model details.
	 * @return void
	 */
	public static function record( $question, $answer, $context = array() ) {
		if ( ! self::enabled() ) {
			return;
		}

		$question = trim( (string) $question );
		$answer   = trim( (string) $answer );
		if ( '' === $question && '' === $answer ) {
			return;
		}

		$context = is_array( $context ) ? $context : array();
		$usage   = isset( $context['usage'] ) && is_array( $context['usage'] ) ? $context['usage'] : array();
		$source  = isset( $context['source'] ) ? sanitize_key( $context['source'] ) : 'chat';
		$model    = isset( $context['model'] ) ? sanitize_text_field( (string) $context['model'] ) : '';

		$entry = array(
			'time'          => time(),
			'user'          => get_current_user_id(),
			'source'        => in_array( $source, array( 'chat', 'stream', 'editor', 'ability' ), true ) ? $source : 'chat',
			'model'         => AI_Chat_Bedrock_Security::string_substr( $model, 0, 120 ),
			'question'      => AI_Chat_Bedrock_Security::string_substr( wp_strip_all_tags( $question ), 0, self::MAX_TEXT ),
			'answer'        => AI_Chat_Bedrock_Security::string_substr( wp_strip_all_tags( $answer ), 0, self::MAX_TEXT ),
			'input_tokens'  => isset( $usage['input_tokens'] ) ? (int) $usage['input_tokens'] : 0,
			'output_tokens' => isset( $usage['output_tokens'] ) ? (int) $usage['output_tokens'] : 0,
		);

		$entries   = self::all();
		$entries[] = $entry;
		update_option( self::OPTION_LOG, self::prune( $entries ), false );
	}

	/**
	 * Stored entries, newest first.
	 *
	 * @param int $limit Maximum entries.
	 * @return array
	 */
	public static function recent( $limit = 50 ) {
		$entries = array_reverse( self::all() );
		return array_slice( $entries, 0, max( 1, min( self::MAX_ENTRIES, absint( $limit ) ) ) );
	}

	/**
	 * Totals for the admin summary.
	 *
	 * @return array
	 */
	public static function summary() {
		$entries = self::all();
		$input   = 0;
		$output  = 0;
		foreach ( $entries as $entry ) {
			$input  += isset( $entry['input_tokens'] ) ? (int) $entry['input_tokens'] : 0;
			$output += isset( $entry['output_tokens'] ) ? (int) $entry['output_tokens'] : 0;
		}
		return array(
			'count'         => count( $entries ),
			'input_tokens'  => $input,
			'output_tokens' => $output,
			'oldest'        => isset( $entries[0]['time'] ) ? (int) $entries[0]['time'] : 0,
		);
	}

	/**
	 * Delete all stored conversations.
	 */
	public static function clear() {
		delete_option( self::OPTION_LOG );
	}

	/**
	 * Remove entries for one user, for privacy requests.
	 *
	 * @param int $user_id User ID.
	 * @return int Number of removed entries.
	 */
	public static function forget_user( $user_id ) {
		$user_id = absint( $user_id );
		if ( $user_id < 1 ) {
			return 0;
		}

		$entries = self::all();
		$kept    = array();
		foreach ( $entries as $entry ) {
			if ( isset( $entry['user'] ) && (int) $entry['user'] === $user_id ) {
				continue;
			}
			$kept[] = $entry;
		}

		$removed = count( $entries ) - count( $kept );
		if ( $removed > 0 ) {
			update_option( self::OPTION_LOG, $kept, false );
		}
		return $removed;
	}

	/**
	 * Apply retention rules.
	 */
	public static function enforce_retention() {
		$entries = self::all();
		$pruned  = self::prune( $entries );
		if ( count( $pruned ) !== count( $entries ) ) {
			update_option( self::OPTION_LOG, $pruned, false );
		}
	}

	private static function all() {
		$entries = get_option( self::OPTION_LOG, array() );
		return is_array( $entries ) ? array_values( $entries ) : array();
	}

	private static function prune( $entries ) {
		$cutoff = time() - ( self::retention_days() * DAY_IN_SECONDS );
		$clean  = array();

		foreach ( $entries as $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['time'] ) || (int) $entry['time'] < $cutoff ) {
				continue;
			}
			$clean[] = array(
				'time'          => (int) $entry['time'],
				'user'          => isset( $entry['user'] ) ? (int) $entry['user'] : 0,
				'source'        => isset( $entry['source'] ) ? sanitize_key( $entry['source'] ) : 'chat',
				'model'         => isset( $entry['model'] ) ? (string) $entry['model'] : '',
				'question'      => isset( $entry['question'] ) ? (string) $entry['question'] : '',
				'answer'        => isset( $entry['answer'] ) ? (string) $entry['answer'] : '',
				'input_tokens'  => isset( $entry['input_tokens'] ) ? (int) $entry['input_tokens'] : 0,
				'output_tokens' => isset( $entry['output_tokens'] ) ? (int) $entry['output_tokens'] : 0,
			);
		}

		if ( count( $clean ) > self::MAX_ENTRIES ) {
			$clean = array_slice( $clean, -self::MAX_ENTRIES );
		}
		return $clean;
	}
}
