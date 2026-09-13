<?php
/**
 * Multi-round tool conversation runner.
 *
 * A model answer may request tools, and the tool results may lead to more tool
 * requests. Rounds are capped by the site policy, tool output is always framed as
 * untrusted data, and every round is subject to the same permission checks.
 *
 * @package AI_Chat_Bedrock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AI_Chat_Bedrock_Tool_Runner {

	/**
	 * Run a conversation to completion, executing tool rounds as required.
	 *
	 * @param AI_Chat_Bedrock_AWS $aws      Bedrock client.
	 * @param array               $messages Conversation messages.
	 * @param string              $message  Original visitor message.
	 * @param callable|null       $on_delta Streaming delta callback, or null for buffered mode.
	 * @param callable|null       $on_round Called with the round number when a tool round starts.
	 * @return array Final response array.
	 */
	public static function run( $aws, $messages, $message, $on_delta = null, $on_round = null ) {
		$max_rounds = class_exists( 'AI_Chat_Bedrock_Tool_Policy' ) ? AI_Chat_Bedrock_Tool_Policy::max_rounds() : 1;
		$payload    = apply_filters( 'ai_chat_bedrock_message_payload', array( 'messages' => $messages ), $message );
		$response   = self::invoke( $aws, $payload, $on_delta );
		$usage      = self::usage( array(), $response );

		for ( $round = 1; $round <= $max_rounds; $round++ ) {
			if ( empty( $response['success'] ) ) {
				return self::with_usage( $response, $usage );
			}

			$response['tool_round'] = $round;
			$response               = apply_filters( 'ai_chat_bedrock_process_response', $response, $message );

			if ( empty( $response['tool_calls'] ) ) {
				return self::with_usage( $response, $usage );
			}

			if ( is_callable( $on_round ) ) {
				call_user_func( $on_round, $round, count( (array) $response['tool_calls'] ) );
			}

			$messages = AI_Chat_Bedrock_Chat_Request::tool_followup_messages( $messages, $response['tool_calls'] );
			$payload  = apply_filters( 'ai_chat_bedrock_message_payload', array( 'messages' => $messages ), $message );

			if ( $round === $max_rounds ) {
				unset( $payload['tools'] );
			}

			$response = self::invoke( $aws, $payload, $on_delta );
			$usage    = self::usage( $usage, $response );
		}

		if ( ! empty( $response['success'] ) ) {
			unset( $response['tool_calls'] );
		}
		return self::with_usage( $response, $usage );
	}

	private static function invoke( $aws, $payload, $on_delta ) {
		if ( is_callable( $on_delta ) ) {
			return $aws->stream_chat_message( $payload, $on_delta );
		}
		return $aws->handle_chat_message( $payload );
	}

	private static function usage( $usage, $response ) {
		$usage = is_array( $usage ) ? $usage : array();
		if ( ! is_array( $response ) || empty( $response['usage'] ) || ! is_array( $response['usage'] ) ) {
			return $usage;
		}
		foreach ( $response['usage'] as $key => $value ) {
			if ( ! is_numeric( $value ) ) {
				continue;
			}
			$key           = sanitize_key( (string) $key );
			$usage[ $key ] = isset( $usage[ $key ] ) ? (int) $usage[ $key ] + (int) $value : (int) $value;
		}
		return $usage;
	}

	private static function with_usage( $response, $usage ) {
		if ( is_array( $response ) && ! empty( $usage ) ) {
			$response['usage'] = $usage;
		}
		if ( is_array( $response ) ) {
			unset( $response['tool_round'] );
		}
		return $response;
	}
}
