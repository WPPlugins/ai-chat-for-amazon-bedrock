<?php
/**
 * Secure MCP client.
 *
 * @package AI_Chat_Bedrock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AI_Chat_Bedrock_MCP_Client {
	private $timeout;
	private $servers = array();

	public function __construct( $base_url = '', $timeout = 10 ) {
		$this->timeout = max( 2, min( 20, absint( $timeout ) ) );
		$saved         = get_option( 'ai_chat_bedrock_mcp_servers', array() );
		$this->servers = is_array( $saved ) ? $saved : array();
	}

	private function save_servers() {
		update_option( 'ai_chat_bedrock_mcp_servers', $this->servers, false );
	}

	public function register_server( $server_name, $server_url ) {
		$server_name = sanitize_key( $server_name );
		$server_url  = untrailingslashit( esc_url_raw( $server_url, array( 'https' ) ) );
		if ( '' === $server_name || strlen( $server_name ) > 64 || isset( $this->servers[ $server_name ] ) || ! AI_Chat_Bedrock_Security::is_safe_mcp_url( $server_url ) ) {
			return false;
		}

		$this->servers[ $server_name ] = array( 'url' => $server_url, 'tools' => array() );
		$this->save_servers();
		$this->discover_server_tools( $server_name );
		return true;
	}

	public function unregister_server( $server_name ) {
		$server_name = sanitize_key( $server_name );
		if ( ! isset( $this->servers[ $server_name ] ) ) {
			return false;
		}
		unset( $this->servers[ $server_name ] );
		$this->save_servers();
		return true;
	}

	public function discover_server_tools( $server_name ) {
		if ( ! isset( $this->servers[ $server_name ] ) || ! $this->server_is_safe( $server_name ) ) {
			return array();
		}
		$response = wp_safe_remote_get(
			trailingslashit( $this->servers[ $server_name ]['url'] ) . 'mcp/discover',
			$this->request_args()
		);
		$data = $this->decode_response( $response );
		if ( is_wp_error( $data ) || empty( $data['tools'] ) || ! is_array( $data['tools'] ) ) {
			return array();
		}

		$tools = array();
		foreach ( array_slice( $data['tools'], 0, 50 ) as $tool ) {
			$clean = $this->sanitize_tool( $tool );
			if ( ! empty( $clean ) ) {
				$tools[] = $clean;
			}
		}
		$this->servers[ $server_name ]['tools'] = $tools;
		$this->save_servers();
		return $tools;
	}

	public function get_servers() {
		return $this->servers;
	}

	public function get_server( $server_name ) {
		return isset( $this->servers[ $server_name ] ) ? $this->servers[ $server_name ] : null;
	}

	public function call_tool( $server_name, $tool_name, $parameters = array() ) {
		if ( ! isset( $this->servers[ $server_name ] ) || ! $this->server_is_safe( $server_name ) ) {
			return new WP_Error( 'invalid_server', __( 'Invalid MCP server.', 'ai-chat-for-amazon-bedrock' ) );
		}
		$tool_name = sanitize_key( $tool_name );
		$allowed   = false;
		foreach ( (array) $this->servers[ $server_name ]['tools'] as $tool ) {
			if ( isset( $tool['name'] ) && $tool_name === $tool['name'] ) {
				$allowed = true;
				break;
			}
		}
		if ( ! $allowed ) {
			return new WP_Error( 'invalid_tool', __( 'Invalid MCP tool.', 'ai-chat-for-amazon-bedrock' ) );
		}

		$body = wp_json_encode( is_array( $parameters ) ? $parameters : array() );
		if ( strlen( $body ) > 65536 ) {
			return new WP_Error( 'payload_too_large', __( 'MCP tool input is too large.', 'ai-chat-for-amazon-bedrock' ) );
		}
		$args            = $this->request_args();
		$args['headers'] = array( 'Accept' => 'application/json', 'Content-Type' => 'application/json' );
		$args['body']    = $body;
		$response        = wp_safe_remote_post(
			trailingslashit( $this->servers[ $server_name ]['url'] ) . 'mcp/tools/' . rawurlencode( $tool_name ),
			$args
		);
		return $this->decode_response( $response );
	}

	public function get_all_tools() {
		$all = array();
		foreach ( $this->servers as $server_name => $server ) {
			foreach ( isset( $server['tools'] ) ? (array) $server['tools'] : array() as $tool ) {
				$tool['name'] = $server_name . '___' . $tool['name'];
				$all[]        = $tool;
			}
		}
		return $all;
	}

	public function parse_tool_name( $name ) {
		$parts = explode( '___', $name, 2 );
		return array(
			'server_name' => 2 === count( $parts ) ? sanitize_key( $parts[0] ) : '',
			'tool_name'   => 2 === count( $parts ) ? sanitize_key( $parts[1] ) : '',
		);
	}

	public function is_server_available( $server_name ) {
		if ( ! isset( $this->servers[ $server_name ] ) || ! $this->server_is_safe( $server_name ) ) {
			return false;
		}
		$args            = $this->request_args();
		$args['timeout'] = 5;
		$response        = wp_safe_remote_get( trailingslashit( $this->servers[ $server_name ]['url'] ) . 'mcp/health', $args );
		return ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response );
	}

	private function request_args() {
		return array(
			'timeout'             => $this->timeout,
			'redirection'         => 0,
			'reject_unsafe_urls'  => true,
			'limit_response_size' => 1048576,
			'headers'             => array( 'Accept' => 'application/json' ),
			'user-agent'          => 'AI-Chat-Bedrock/' . AI_CHAT_BEDROCK_VERSION,
		);
	}

	private function decode_response( $response ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( $status < 200 || $status >= 300 ) {
			return new WP_Error( 'mcp_http_error', sprintf( __( 'MCP server returned HTTP %d.', 'ai-chat-for-amazon-bedrock' ), $status ) );
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		return is_array( $data ) ? $data : new WP_Error( 'invalid_response', __( 'MCP server returned invalid JSON.', 'ai-chat-for-amazon-bedrock' ) );
	}

	private function server_is_safe( $server_name ) {
		return AI_Chat_Bedrock_Security::is_safe_mcp_url( $this->servers[ $server_name ]['url'] );
	}

	private function sanitize_tool( $tool ) {
		if ( ! is_array( $tool ) || empty( $tool['name'] ) ) {
			return array();
		}
		$name = sanitize_key( $tool['name'] );
		if ( '' === $name || strlen( $name ) > 64 ) {
			return array();
		}
		$schema     = isset( $tool['parameters'] ) && is_array( $tool['parameters'] ) ? $tool['parameters'] : array();
		$properties = array();
		foreach ( isset( $schema['properties'] ) && is_array( $schema['properties'] ) ? array_slice( $schema['properties'], 0, 50, true ) : array() as $key => $property ) {
			$key = sanitize_key( $key );
			if ( '' === $key || ! is_array( $property ) ) {
				continue;
			}
			$type = isset( $property['type'] ) && in_array( $property['type'], array( 'string', 'number', 'integer', 'boolean', 'array', 'object' ), true ) ? $property['type'] : 'string';
			$properties[ $key ] = array(
				'type'        => $type,
				'description' => isset( $property['description'] ) ? sanitize_text_field( $property['description'] ) : '',
			);
		}
		$required = array();
		foreach ( isset( $schema['required'] ) ? (array) $schema['required'] : array() as $key ) {
			$key = sanitize_key( $key );
			if ( isset( $properties[ $key ] ) ) {
				$required[] = $key;
			}
		}
		return array(
			'name'        => $name,
			'description' => isset( $tool['description'] ) ? sanitize_text_field( $tool['description'] ) : '',
			'parameters'  => array( 'type' => 'object', 'properties' => empty( $properties ) ? new stdClass() : $properties, 'required' => $required ),
		);
	}
}
