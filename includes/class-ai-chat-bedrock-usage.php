<?php
/**
 * Request and token usage accounting with an optional daily cap.
 *
 * Usage records contain counters only. Prompts, responses, user identities and
 * IP addresses are never stored.
 *
 * @package AI_Chat_Bedrock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AI_Chat_Bedrock_Usage {

	const OPTION         = 'ai_chat_bedrock_usage';
	const RETENTION_DAYS = 30;

	/**
	 * Record one completed Bedrock invocation.
	 *
	 * @param array $usage Token usage reported by Bedrock.
	 * @return void
	 */
	public static function record( $usage = array() ) {
		$usage  = is_array( $usage ) ? $usage : array();
		$today  = self::today();
		$totals = self::all();

		if ( ! isset( $totals[ $today ] ) || ! is_array( $totals[ $today ] ) ) {
			$totals[ $today ] = array( 'requests' => 0, 'input_tokens' => 0, 'output_tokens' => 0 );
		}

		$totals[ $today ]['requests']      = (int) $totals[ $today ]['requests'] + 1;
		$totals[ $today ]['input_tokens']  = (int) $totals[ $today ]['input_tokens'] + ( isset( $usage['input_tokens'] ) ? (int) $usage['input_tokens'] : 0 );
		$totals[ $today ]['output_tokens'] = (int) $totals[ $today ]['output_tokens'] + ( isset( $usage['output_tokens'] ) ? (int) $usage['output_tokens'] : 0 );

		update_option( self::OPTION, self::prune( $totals ), false );
	}

	/**
	 * Whether the configured daily request cap has been reached.
	 *
	 * @param array $options Plugin options.
	 * @return bool
	 */
	public static function daily_limit_reached( $options = null ) {
		$limit = self::daily_limit( $options );
		if ( $limit <= 0 ) {
			return false;
		}
		return self::requests_today() >= $limit;
	}

	/**
	 * Configured daily request cap. Zero means unlimited.
	 *
	 * @param array $options Plugin options.
	 * @return int
	 */
	public static function daily_limit( $options = null ) {
		if ( ! is_array( $options ) ) {
			$options = get_option( 'ai_chat_bedrock_settings', array() );
			$options = is_array( $options ) ? $options : array();
		}
		$limit = isset( $options['daily_request_limit'] ) ? absint( $options['daily_request_limit'] ) : 0;
		return (int) apply_filters( 'ai_chat_bedrock_daily_request_limit', min( 100000, $limit ) );
	}

	/**
	 * Requests recorded today.
	 *
	 * @return int
	 */
	public static function requests_today() {
		$totals = self::all();
		$today  = self::today();
		return isset( $totals[ $today ]['requests'] ) ? (int) $totals[ $today ]['requests'] : 0;
	}

	/**
	 * Totals for today.
	 *
	 * @return array
	 */
	public static function today_totals() {
		$totals = self::all();
		$today  = self::today();
		$entry  = isset( $totals[ $today ] ) && is_array( $totals[ $today ] ) ? $totals[ $today ] : array();

		return array(
			'requests'      => isset( $entry['requests'] ) ? (int) $entry['requests'] : 0,
			'input_tokens'  => isset( $entry['input_tokens'] ) ? (int) $entry['input_tokens'] : 0,
			'output_tokens' => isset( $entry['output_tokens'] ) ? (int) $entry['output_tokens'] : 0,
		);
	}

	/**
	 * Aggregate totals over a number of days.
	 *
	 * @param int $days Days to include, including today.
	 * @return array
	 */
	public static function totals( $days = 7 ) {
		$days   = max( 1, min( self::RETENTION_DAYS, absint( $days ) ) );
		$totals = self::all();
		$result = array( 'requests' => 0, 'input_tokens' => 0, 'output_tokens' => 0, 'days' => $days );

		for ( $offset = 0; $offset < $days; $offset++ ) {
			$day = gmdate( 'Y-m-d', time() - ( $offset * DAY_IN_SECONDS ) );
			if ( ! isset( $totals[ $day ] ) || ! is_array( $totals[ $day ] ) ) {
				continue;
			}
			$result['requests']      += isset( $totals[ $day ]['requests'] ) ? (int) $totals[ $day ]['requests'] : 0;
			$result['input_tokens']  += isset( $totals[ $day ]['input_tokens'] ) ? (int) $totals[ $day ]['input_tokens'] : 0;
			$result['output_tokens'] += isset( $totals[ $day ]['output_tokens'] ) ? (int) $totals[ $day ]['output_tokens'] : 0;
		}
		return $result;
	}

	/**
	 * Delete all usage counters.
	 */
	public static function reset() {
		delete_option( self::OPTION );
	}

	private static function all() {
		$totals = get_option( self::OPTION, array() );
		return is_array( $totals ) ? $totals : array();
	}

	private static function prune( $totals ) {
		$cutoff = gmdate( 'Y-m-d', time() - ( self::RETENTION_DAYS * DAY_IN_SECONDS ) );
		$clean  = array();

		foreach ( $totals as $day => $entry ) {
			if ( ! is_string( $day ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) || $day < $cutoff ) {
				continue;
			}
			$clean[ $day ] = array(
				'requests'      => isset( $entry['requests'] ) ? (int) $entry['requests'] : 0,
				'input_tokens'  => isset( $entry['input_tokens'] ) ? (int) $entry['input_tokens'] : 0,
				'output_tokens' => isset( $entry['output_tokens'] ) ? (int) $entry['output_tokens'] : 0,
			);
		}
		return $clean;
	}

	private static function today() {
		return gmdate( 'Y-m-d' );
	}
}
