<?php
/**
 * Amazon Bedrock Runtime client using WordPress HTTP APIs and AWS SigV4.
 *
 * @package AI_Chat_Bedrock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AI_Chat_Bedrock_AWS {
	private $region;
	private $access_key;
	private $secret_key;
	private $session_token;
	private $debug;

	public function __construct() {
		$options             = get_option( 'ai_chat_bedrock_settings', array() );
		$this->region        = isset( $options['aws_region'] ) ? sanitize_key( $options['aws_region'] ) : 'us-east-1';
		$this->access_key    = $this->credential( 'AI_CHAT_BEDROCK_AWS_ACCESS_KEY', $options, 'aws_access_key' );
		$this->secret_key    = $this->credential( 'AI_CHAT_BEDROCK_AWS_SECRET_KEY', $options, 'aws_secret_key' );
		$this->session_token = $this->credential( 'AI_CHAT_BEDROCK_AWS_SESSION_TOKEN', $options, 'aws_session_token' );
		$this->debug         = isset( $options['debug_mode'] ) && 'on' === $options['debug_mode'];
	}

	/**
	 * Send a conversation to the configured Bedrock model.
	 *
	 * @param array $message_data Request data containing messages and optional tools.
	 * @return array WordPress AJAX-compatible response data.
	 */
	public function handle_chat_message( $message_data ) {
		if ( '' === $this->access_key || '' === $this->secret_key ) {
			return $this->error( __( 'Amazon Bedrock credentials are not configured.', 'ai-chat-for-amazon-bedrock' ) );
		}
		if ( ! preg_match( '/^[a-z]{2}(?:-gov)?-[a-z]+-\d$/', $this->region ) ) {
			return $this->error( __( 'The configured AWS region is invalid.', 'ai-chat-for-amazon-bedrock' ) );
		}

		$options     = get_option( 'ai_chat_bedrock_settings', array() );
		$model_id    = isset( $options['model_id'] ) ? sanitize_text_field( $options['model_id'] ) : 'anthropic.claude-3-haiku-20240307-v1:0';
		$max_tokens  = max( 100, min( 4000, isset( $options['max_tokens'] ) ? absint( $options['max_tokens'] ) : 1000 ) );
		$temperature = max( 0, min( 1, isset( $options['temperature'] ) ? (float) $options['temperature'] : 0.7 ) );
		if ( ! preg_match( '/^[A-Za-z0-9._:-]{1,200}$/', $model_id ) ) {
			return $this->error( __( 'The configured model ID is invalid.', 'ai-chat-for-amazon-bedrock' ) );
		}

		$payload = $this->format_payload_for_model( $model_id, $message_data, $max_tokens, $temperature );
		if ( is_wp_error( $payload ) ) {
			return $this->error( $payload->get_error_message() );
		}
		return $this->invoke_model( $payload, $model_id );
	}

	private function format_payload_for_model( $model_id, $message_data, $max_tokens, $temperature ) {
		$messages = isset( $message_data['messages'] ) && is_array( $message_data['messages'] ) ? $message_data['messages'] : array();
		$system   = '';
		$chat     = array();
		foreach ( $messages as $message ) {
			if ( ! is_array( $message ) || ! isset( $message['role'], $message['content'] ) || ! is_string( $message['content'] ) ) {
				continue;
			}
			$role    = sanitize_key( $message['role'] );
			$content = $message['content'];
			if ( 'system' === $role ) {
				$system .= ( '' === $system ? '' : "\n\n" ) . $content;
			} elseif ( in_array( $role, array( 'user', 'assistant' ), true ) && '' !== trim( $content ) ) {
				$chat[] = array( 'role' => $role, 'content' => $content );
			}
		}
		if ( empty( $chat ) ) {
			return new WP_Error( 'empty_conversation', __( 'No valid chat messages were supplied.', 'ai-chat-for-amazon-bedrock' ) );
		}

		if ( false !== strpos( $model_id, 'anthropic.claude' ) ) {
			$payload = array(
				'anthropic_version' => 'bedrock-2023-05-31',
				'max_tokens'        => $max_tokens,
				'temperature'       => $temperature,
				'messages'          => $this->normalize_claude_messages( $chat ),
			);
			if ( '' !== $system ) {
				$payload['system'] = $system;
			}
			if ( ! empty( $message_data['tools'] ) && is_array( $message_data['tools'] ) ) {
				$payload['tools']       = array_slice( $message_data['tools'], 0, 50 );
				$payload['tool_choice'] = array( 'type' => 'auto' );
			}
			return $payload;
		}

		if ( false !== strpos( $model_id, 'amazon.nova' ) ) {
			$nova_messages = array();
			foreach ( $chat as $message ) {
				$nova_messages[] = array( 'role' => $message['role'], 'content' => array( array( 'text' => $message['content'] ) ) );
			}
			$payload = array( 'messages' => $nova_messages, 'inferenceConfig' => array( 'maxTokens' => $max_tokens, 'temperature' => $temperature ) );
			if ( '' !== $system ) {
				$payload['system'] = array( array( 'text' => $system ) );
			}
			return $payload;
		}

		$prompt = '' !== $system ? $system . "\n\n" : '';
		foreach ( $chat as $message ) {
			$prompt .= ( 'user' === $message['role'] ? 'User: ' : 'Assistant: ' ) . $message['content'] . "\n";
		}
		$prompt .= 'Assistant: ';

		if ( false !== strpos( $model_id, 'amazon.titan' ) ) {
			return array( 'inputText' => $prompt, 'textGenerationConfig' => array( 'maxTokenCount' => $max_tokens, 'temperature' => $temperature ) );
		}
		if ( false !== strpos( $model_id, 'meta.llama' ) ) {
			return array( 'prompt' => $prompt, 'max_gen_len' => $max_tokens, 'temperature' => $temperature );
		}
		return array( 'prompt' => $prompt, 'max_tokens' => $max_tokens, 'temperature' => $temperature );
	}

	private function normalize_claude_messages( $messages ) {
		$normalized = array();
		foreach ( $messages as $message ) {
			$last = count( $normalized ) - 1;
			if ( $last >= 0 && $normalized[ $last ]['role'] === $message['role'] ) {
				$normalized[ $last ]['content'] .= "\n\n" . $message['content'];
			} else {
				$normalized[] = $message;
			}
		}
		if ( 'user' !== $normalized[0]['role'] ) {
			array_unshift( $normalized, array( 'role' => 'user', 'content' => 'Continue the conversation.' ) );
		}
		return $normalized;
	}

	private function invoke_model( $payload, $model_id ) {
		$endpoint = 'https://bedrock-runtime.' . $this->region . '.amazonaws.com/model/' . rawurlencode( $model_id ) . '/invoke';
		$body     = wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( false === $body ) {
			return $this->error( __( 'The Bedrock request could not be encoded.', 'ai-chat-for-amazon-bedrock' ) );
		}

		$headers = $this->signed_headers( $endpoint, $body );
		$timeout = (int) apply_filters( 'ai_chat_bedrock_http_timeout', 120 );
		$this->log_debug( 'Sending request', array( 'model' => $model_id, 'region' => $this->region, 'payload_bytes' => strlen( $body ) ) );
		$response = wp_safe_remote_post(
			$endpoint,
			array(
				'timeout'            => max( 10, min( 300, $timeout ) ),
				'redirection'        => 0,
				'httpversion'        => '1.1',
				'reject_unsafe_urls' => true,
				'headers'            => $headers,
				'body'               => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->log_debug( 'Transport error', array( 'code' => $response->get_error_code() ) );
			return $this->error( __( 'Amazon Bedrock could not be reached.', 'ai-chat-for-amazon-bedrock' ) );
		}
		$status     = (int) wp_remote_retrieve_response_code( $response );
		$request_id = wp_remote_retrieve_header( $response, 'x-amzn-requestid' );
		$this->log_debug( 'Response received', array( 'status' => $status, 'request_id' => sanitize_text_field( $request_id ) ) );
		if ( $status < 200 || $status >= 300 ) {
			return $this->error( sprintf( __( 'Amazon Bedrock returned HTTP %d. Check the model access and IAM permissions.', 'ai-chat-for-amazon-bedrock' ), $status ) );
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			return $this->error( __( 'Amazon Bedrock returned an invalid response.', 'ai-chat-for-amazon-bedrock' ) );
		}
		return $this->parse_model_response( $data, $model_id );
	}

	private function signed_headers( $endpoint, $body ) {
		$service    = 'bedrock';
		$host       = wp_parse_url( $endpoint, PHP_URL_HOST );
		$path       = wp_parse_url( $endpoint, PHP_URL_PATH );
		$now        = new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
		$amz_date   = $now->format( 'Ymd\THis\Z' );
		$date_stamp = $now->format( 'Ymd' );
		$canonical  = array(
			'content-type' => 'application/json',
			'host'         => $host,
			'x-amz-date'   => $amz_date,
		);
		if ( '' !== $this->session_token ) {
			$canonical['x-amz-security-token'] = $this->session_token;
		}
		ksort( $canonical );
		$canonical_headers = '';
		foreach ( $canonical as $name => $value ) {
			$canonical_headers .= $name . ':' . trim( preg_replace( '/\s+/', ' ', $value ) ) . "\n";
		}
		$signed_headers    = implode( ';', array_keys( $canonical ) );
		$canonical_request = "POST\n" . $this->canonical_uri( $path ) . "\n\n{$canonical_headers}\n{$signed_headers}\n" . hash( 'sha256', $body );
		$scope             = $date_stamp . '/' . $this->region . '/' . $service . '/aws4_request';
		$string_to_sign    = "AWS4-HMAC-SHA256\n{$amz_date}\n{$scope}\n" . hash( 'sha256', $canonical_request );
		$signature         = hash_hmac( 'sha256', $string_to_sign, $this->signature_key( $date_stamp, $service ) );

		$headers = array(
			'Content-Type'  => 'application/json',
			'X-Amz-Date'    => $amz_date,
			'Authorization' => 'AWS4-HMAC-SHA256 Credential=' . $this->access_key . '/' . $scope . ', SignedHeaders=' . $signed_headers . ', Signature=' . $signature,
		);
		if ( '' !== $this->session_token ) {
			$headers['X-Amz-Security-Token'] = $this->session_token;
		}
		return $headers;
	}

	private function canonical_uri( $path ) {
		$segments = explode( '/', trim( (string) $path, '/' ) );
		$segments = array_map(
			function ( $segment ) {
				return rawurlencode( rawurldecode( $segment ) );
			},
			$segments
		);
		return '/' . implode( '/', $segments );
	}

	private function signature_key( $date_stamp, $service ) {
		$date    = hash_hmac( 'sha256', $date_stamp, 'AWS4' . $this->secret_key, true );
		$region  = hash_hmac( 'sha256', $this->region, $date, true );
		$service = hash_hmac( 'sha256', $service, $region, true );
		return hash_hmac( 'sha256', 'aws4_request', $service, true );
	}

	private function parse_model_response( $data, $model_id ) {
		$content    = '';
		$tool_calls = array();
		if ( false !== strpos( $model_id, 'anthropic.claude' ) && isset( $data['content'] ) && is_array( $data['content'] ) ) {
			foreach ( $data['content'] as $block ) {
				if ( isset( $block['type'] ) && 'text' === $block['type'] && isset( $block['text'] ) ) {
					$content .= $block['text'];
				} elseif ( isset( $block['type'], $block['name'] ) && 'tool_use' === $block['type'] ) {
					$tool_calls[] = array( 'id' => isset( $block['id'] ) ? $block['id'] : '', 'name' => $block['name'], 'parameters' => isset( $block['input'] ) ? $block['input'] : array() );
				}
			}
		} elseif ( isset( $data['results'][0]['outputText'] ) ) {
			$content = $data['results'][0]['outputText'];
		} elseif ( isset( $data['output']['message']['content'] ) && is_array( $data['output']['message']['content'] ) ) {
			foreach ( $data['output']['message']['content'] as $block ) {
				$content .= isset( $block['text'] ) ? $block['text'] : '';
			}
		} elseif ( isset( $data['generation'] ) ) {
			$content = $data['generation'];
		} elseif ( isset( $data['outputs'][0]['text'] ) ) {
			$content = $data['outputs'][0]['text'];
		} elseif ( isset( $data['choices'][0]['message']['content'] ) ) {
			$content = $data['choices'][0]['message']['content'];
		} elseif ( isset( $data['choices'][0]['text'] ) ) {
			$content = $data['choices'][0]['text'];
		}

		if ( '' === trim( (string) $content ) && empty( $tool_calls ) ) {
			return $this->error( __( 'Amazon Bedrock returned no usable content.', 'ai-chat-for-amazon-bedrock' ) );
		}
		$result = array( 'success' => true, 'data' => array( 'message' => (string) $content ) );
		if ( ! empty( $tool_calls ) ) {
			$result['tool_calls'] = $tool_calls;
		}
		return $result;
	}

	private function credential( $constant, $options, $key ) {
		if ( defined( $constant ) ) {
			return trim( (string) constant( $constant ) );
		}
		return isset( $options[ $key ] ) ? AI_Chat_Bedrock_Security::decrypt_secret( $options[ $key ] ) : '';
	}

	private function error( $message ) {
		return array( 'success' => false, 'data' => array( 'message' => $message ) );
	}

	private function log_debug( $event, $context = array() ) {
		if ( ! $this->debug ) {
			return;
		}
		$allowed = array();
		foreach ( (array) $context as $key => $value ) {
			if ( in_array( $key, array( 'model', 'region', 'payload_bytes', 'status', 'request_id', 'code' ), true ) && is_scalar( $value ) ) {
				$allowed[ $key ] = sanitize_text_field( (string) $value );
			}
		}
		error_log( 'AI Chat Bedrock: ' . sanitize_text_field( $event ) . ' ' . wp_json_encode( $allowed ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
}
