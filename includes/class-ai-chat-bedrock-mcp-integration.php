<?php
/**
 * MCP integration.
 *
 * @package AI_Chat_Bedrock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AI_Chat_Bedrock_MCP_Integration {
	private $mcp_client;

	public function __construct() {
		$this->mcp_client = new AI_Chat_Bedrock_MCP_Client();
	}

	public function register_hooks( $loader ) {
		$loader->add_action( 'wp_ajax_ai_chat_bedrock_save_option', $this, 'ajax_save_boolean_option' );
		$loader->add_action( 'wp_ajax_ai_chat_bedrock_register_mcp_server', $this, 'ajax_register_mcp_server' );
		$loader->add_action( 'wp_ajax_ai_chat_bedrock_unregister_mcp_server', $this, 'ajax_unregister_mcp_server' );
		$loader->add_action( 'wp_ajax_ai_chat_bedrock_get_mcp_servers', $this, 'ajax_get_mcp_servers' );
		$loader->add_action( 'wp_ajax_ai_chat_bedrock_discover_mcp_tools', $this, 'ajax_discover_mcp_tools' );
		$loader->add_filter( 'ai_chat_bedrock_message_payload', $this, 'add_mcp_tools_to_payload', 10, 2 );
		$loader->add_filter( 'ai_chat_bedrock_process_response', $this, 'process_mcp_tool_calls', 10, 2 );
	}

	public function ajax_save_boolean_option() {
		$this->authorize_admin_request( 'ai_chat_bedrock_nonce' );
		$name    = isset( $_POST['option_name'] ) ? sanitize_key( wp_unslash( $_POST['option_name'] ) ) : '';
		$allowed = array( 'ai_chat_bedrock_enable_mcp', 'ai_chat_bedrock_mcp_public_access' );
		if ( ! in_array( $name, $allowed, true ) ) {
			wp_send_json_error( array( 'message' => __( 'This setting cannot be changed here.', 'ai-chat-for-amazon-bedrock' ) ), 400 );
		}
		$value = ! empty( $_POST['option_value'] ) && '0' !== (string) wp_unslash( $_POST['option_value'] );
		update_option( $name, $value, false );
		wp_send_json_success( array( 'message' => __( 'Setting saved.', 'ai-chat-for-amazon-bedrock' ) ) );
	}

	public function ajax_register_mcp_server() {
		$this->authorize_admin_request();
		$name = isset( $_POST['server_name'] ) ? sanitize_key( wp_unslash( $_POST['server_name'] ) ) : '';
		$url  = isset( $_POST['server_url'] ) ? esc_url_raw( wp_unslash( $_POST['server_url'] ), array( 'https' ) ) : '';
		if ( '' === $name || '' === $url ) {
			wp_send_json_error( array( 'message' => __( 'A server name and HTTPS URL are required.', 'ai-chat-for-amazon-bedrock' ) ), 400 );
		}
		if ( ! $this->mcp_client->register_server( $name, $url ) ) {
			wp_send_json_error( array( 'message' => __( 'The MCP server could not be registered. Verify that it uses a public HTTPS URL.', 'ai-chat-for-amazon-bedrock' ) ), 400 );
		}
		wp_send_json_success( array( 'message' => __( 'MCP server registered.', 'ai-chat-for-amazon-bedrock' ), 'server' => $this->mcp_client->get_server( $name ) ) );
	}

	public function ajax_unregister_mcp_server() {
		$this->authorize_admin_request();
		$name = isset( $_POST['server_name'] ) ? sanitize_key( wp_unslash( $_POST['server_name'] ) ) : '';
		if ( ! $this->mcp_client->unregister_server( $name ) ) {
			wp_send_json_error( array( 'message' => __( 'MCP server not found.', 'ai-chat-for-amazon-bedrock' ) ), 404 );
		}
		wp_send_json_success( array( 'message' => __( 'MCP server removed.', 'ai-chat-for-amazon-bedrock' ) ) );
	}

	public function ajax_get_mcp_servers() {
		$this->authorize_admin_request();
		$servers = $this->mcp_client->get_servers();
		foreach ( $servers as $name => &$server ) {
			$server['available'] = $this->mcp_client->is_server_available( $name );
		}
		unset( $server );
		wp_send_json_success( array( 'servers' => $servers ) );
	}

	public function ajax_discover_mcp_tools() {
		$this->authorize_admin_request();
		$name  = isset( $_POST['server_name'] ) ? sanitize_key( wp_unslash( $_POST['server_name'] ) ) : '';
		$tools = $this->mcp_client->discover_server_tools( $name );
		if ( empty( $tools ) ) {
			wp_send_json_error( array( 'message' => __( 'No valid tools were discovered.', 'ai-chat-for-amazon-bedrock' ) ), 400 );
		}
		wp_send_json_success( array( 'message' => __( 'Tools refreshed.', 'ai-chat-for-amazon-bedrock' ), 'tools' => $tools ) );
	}

	public function add_mcp_tools_to_payload( $payload, $message ) {
		if ( ! get_option( 'ai_chat_bedrock_enable_mcp', false ) ) {
			return $payload;
		}
		if ( ! is_user_logged_in() && ! apply_filters( 'ai_chat_bedrock_allow_guest_mcp', false ) ) {
			return $payload;
		}
		$tools = array();
		foreach ( $this->mcp_client->get_all_tools() as $tool ) {
			$tools[] = array(
				'name'         => $tool['name'],
				'description'  => $tool['description'],
				'input_schema' => $tool['parameters'],
			);
		}
		if ( ! empty( $tools ) ) {
			$payload['tools'] = $tools;
		}
		return $payload;
	}

	public function process_mcp_tool_calls( $response, $message ) {
		if ( ! is_array( $response ) ) {
			return $response;
		}
		$calls = isset( $response['tool_calls'] ) && is_array( $response['tool_calls'] ) ? $response['tool_calls'] : array();
		if ( isset( $response['content'] ) && is_array( $response['content'] ) ) {
			foreach ( $response['content'] as $item ) {
				if ( is_array( $item ) && isset( $item['type'], $item['name'] ) && 'tool_use' === $item['type'] ) {
					$calls[] = array( 'id' => isset( $item['id'] ) ? sanitize_key( $item['id'] ) : wp_generate_uuid4(), 'name' => $item['name'], 'parameters' => isset( $item['input'] ) ? $item['input'] : array() );
				}
			}
		}
		$response['tool_calls'] = array();
		foreach ( array_slice( $calls, 0, 5 ) as $call ) {
			if ( ! is_array( $call ) || empty( $call['name'] ) || false === strpos( $call['name'], '___' ) ) {
				continue;
			}
			$parsed = $this->mcp_client->parse_tool_name( $call['name'] );
			$result = $this->mcp_client->call_tool( $parsed['server_name'], $parsed['tool_name'], isset( $call['parameters'] ) ? $call['parameters'] : array() );
			$clean  = array( 'id' => isset( $call['id'] ) ? sanitize_key( $call['id'] ) : wp_generate_uuid4(), 'name' => $parsed['server_name'] . '___' . $parsed['tool_name'] );
			if ( is_wp_error( $result ) ) {
				$clean['error'] = array( 'code' => $result->get_error_code(), 'message' => $result->get_error_message() );
			} else {
				$clean['result'] = $result;
			}
			$response['tool_calls'][] = $clean;
		}
		return $response;
	}

	public function get_mcp_client() {
		return $this->mcp_client;
	}

	private function authorize_admin_request( $nonce_action = 'ai_chat_bedrock_mcp_nonce' ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'ai-chat-for-amazon-bedrock' ) ), 403 );
		}
		$nonce = isset( $_REQUEST['nonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, $nonce_action ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'ai-chat-for-amazon-bedrock' ) ), 403 );
		}
	}
}
