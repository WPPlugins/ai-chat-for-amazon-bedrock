<?php
/**
 * Administration screens and settings.
 *
 * @package AI_Chat_Bedrock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AI_Chat_Bedrock_Admin {
	private $plugin_name;
	private $version;

	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;
	}

	public function enqueue_styles( $hook_suffix ) {
		if ( ! $this->is_plugin_screen( $hook_suffix ) ) {
			return;
		}
		wp_enqueue_style( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'css/ai-chat-bedrock-admin.css', array(), $this->version );
		if ( false !== strpos( $hook_suffix, $this->plugin_name . '-mcp' ) ) {
			wp_enqueue_style( $this->plugin_name . '-mcp', plugin_dir_url( __FILE__ ) . 'css/ai-chat-bedrock-mcp.css', array(), $this->version );
		}
	}

	public function enqueue_scripts( $hook_suffix ) {
		if ( ! $this->is_plugin_screen( $hook_suffix ) ) {
			return;
		}
		wp_enqueue_script( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'js/ai-chat-bedrock-admin.js', array( 'jquery' ), $this->version, true );
		wp_localize_script(
			$this->plugin_name,
			'ai_chat_bedrock_admin',
			array(
				'ajax_url'  => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'ai_chat_bedrock_nonce' ),
				'mcp_nonce' => wp_create_nonce( 'ai_chat_bedrock_mcp_nonce' ),
				'i18n'      => array(
					'settings_saved'       => __( 'Setting saved.', 'ai-chat-for-amazon-bedrock' ),
					'ajax_error'           => __( 'The request could not be completed.', 'ai-chat-for-amazon-bedrock' ),
					'no_servers'           => __( 'No MCP servers registered.', 'ai-chat-for-amazon-bedrock' ),
					'missing_fields'        => __( 'A server name and HTTPS URL are required.', 'ai-chat-for-amazon-bedrock' ),
					'adding'                => __( 'Adding…', 'ai-chat-for-amazon-bedrock' ),
					'add_server'             => __( 'Add server', 'ai-chat-for-amazon-bedrock' ),
					'removing'               => __( 'Removing…', 'ai-chat-for-amazon-bedrock' ),
					'remove'                 => __( 'Remove', 'ai-chat-for-amazon-bedrock' ),
					'refreshing'             => __( 'Refreshing…', 'ai-chat-for-amazon-bedrock' ),
					'refresh'                => __( 'Refresh', 'ai-chat-for-amazon-bedrock' ),
					'loading_tools'           => __( 'Loading tools…', 'ai-chat-for-amazon-bedrock' ),
					'no_tools'                => __( 'No tools found.', 'ai-chat-for-amazon-bedrock' ),
					'no_parameters'           => __( 'No parameters required.', 'ai-chat-for-amazon-bedrock' ),
					'available'               => __( 'Available', 'ai-chat-for-amazon-bedrock' ),
					'unavailable'             => __( 'Unavailable', 'ai-chat-for-amazon-bedrock' ),
					'confirm_remove_server'   => __( 'Remove this MCP server?', 'ai-chat-for-amazon-bedrock' ),
					'view_tools'              => __( 'View tools', 'ai-chat-for-amazon-bedrock' ),
					'parameters'              => __( 'Parameters', 'ai-chat-for-amazon-bedrock' ),
				),
			)
		);
		if ( false !== strpos( $hook_suffix, $this->plugin_name . '-mcp' ) ) {
			wp_enqueue_script( $this->plugin_name . '-mcp', plugin_dir_url( __FILE__ ) . 'js/ai-chat-bedrock-mcp.js', array( 'jquery', $this->plugin_name ), $this->version, true );
		}
	}

	public function add_plugin_admin_menu() {
		add_menu_page( __( 'AI Chat for Amazon Bedrock', 'ai-chat-for-amazon-bedrock' ), __( 'AI Chat Bedrock', 'ai-chat-for-amazon-bedrock' ), 'manage_options', $this->plugin_name, array( $this, 'display_plugin_admin_page' ), 'dashicons-format-chat', 100 );
		add_submenu_page( $this->plugin_name, __( 'Settings', 'ai-chat-for-amazon-bedrock' ), __( 'Settings', 'ai-chat-for-amazon-bedrock' ), 'manage_options', $this->plugin_name . '-settings', array( $this, 'display_plugin_admin_settings_page' ) );
		add_submenu_page( $this->plugin_name, __( 'Test Chat', 'ai-chat-for-amazon-bedrock' ), __( 'Test Chat', 'ai-chat-for-amazon-bedrock' ), 'manage_options', $this->plugin_name . '-test', array( $this, 'display_plugin_admin_test_page' ) );
		add_submenu_page( $this->plugin_name, __( 'MCP Settings', 'ai-chat-for-amazon-bedrock' ), __( 'MCP Settings', 'ai-chat-for-amazon-bedrock' ), 'manage_options', $this->plugin_name . '-mcp', array( $this, 'display_plugin_admin_mcp_page' ) );
	}

	public function register_settings() {
		register_setting( 'ai_chat_bedrock_settings', 'ai_chat_bedrock_settings', array( 'type' => 'array', 'sanitize_callback' => array( $this, 'validate_settings' ), 'default' => array() ) );
		add_settings_section( 'aicfab_aws', __( 'AWS authentication', 'ai-chat-for-amazon-bedrock' ), array( $this, 'aws_settings_section_callback' ), 'ai_chat_bedrock_settings' );
		$this->field( 'aws_region', __( 'AWS Region', 'ai-chat-for-amazon-bedrock' ), 'aws_region_render', 'aicfab_aws' );
		$this->field( 'aws_access_key', __( 'AWS Access Key ID', 'ai-chat-for-amazon-bedrock' ), 'aws_access_key_render', 'aicfab_aws' );
		$this->field( 'aws_secret_key', __( 'AWS Secret Access Key', 'ai-chat-for-amazon-bedrock' ), 'aws_secret_key_render', 'aicfab_aws' );
		$this->field( 'aws_session_token', __( 'AWS Session Token', 'ai-chat-for-amazon-bedrock' ), 'aws_session_token_render', 'aicfab_aws' );

		add_settings_section( 'aicfab_model', __( 'Model', 'ai-chat-for-amazon-bedrock' ), '__return_false', 'ai_chat_bedrock_settings' );
		$this->field( 'model_id', __( 'Model', 'ai-chat-for-amazon-bedrock' ), 'model_id_render', 'aicfab_model' );
		$this->field( 'max_tokens', __( 'Maximum output tokens', 'ai-chat-for-amazon-bedrock' ), 'max_tokens_render', 'aicfab_model' );
		$this->field( 'temperature', __( 'Temperature', 'ai-chat-for-amazon-bedrock' ), 'temperature_render', 'aicfab_model' );

		add_settings_section( 'aicfab_chat', __( 'Chat security and presentation', 'ai-chat-for-amazon-bedrock' ), '__return_false', 'ai_chat_bedrock_settings' );
		$this->field( 'system_prompt', __( 'System prompt', 'ai-chat-for-amazon-bedrock' ), 'system_prompt_render', 'aicfab_chat' );
		$this->field( 'chat_title', __( 'Chat title', 'ai-chat-for-amazon-bedrock' ), 'chat_title_render', 'aicfab_chat' );
		$this->field( 'welcome_message', __( 'Welcome message', 'ai-chat-for-amazon-bedrock' ), 'welcome_message_render', 'aicfab_chat' );
		$this->field( 'allow_public_chat', __( 'Guest access', 'ai-chat-for-amazon-bedrock' ), 'allow_public_chat_render', 'aicfab_chat' );
		$this->field( 'rate_limit_per_minute', __( 'Requests per visitor per minute', 'ai-chat-for-amazon-bedrock' ), 'rate_limit_render', 'aicfab_chat' );
		$this->field( 'debug_mode', __( 'Debug logging', 'ai-chat-for-amazon-bedrock' ), 'debug_mode_render', 'aicfab_chat' );
	}

	public function display_plugin_admin_page() {
		include plugin_dir_path( __FILE__ ) . 'partials/ai-chat-bedrock-admin-display.php';
	}
	public function display_plugin_admin_settings_page() {
		include plugin_dir_path( __FILE__ ) . 'partials/ai-chat-bedrock-admin-settings.php';
	}
	public function display_plugin_admin_test_page() {
		include plugin_dir_path( __FILE__ ) . 'partials/ai-chat-bedrock-admin-test.php';
	}
	public function display_plugin_admin_mcp_page() {
		include plugin_dir_path( __FILE__ ) . 'partials/ai-chat-bedrock-admin-mcp-tab.php';
	}

	public function aws_settings_section_callback() {
		echo '<p>' . esc_html__( 'Prefer wp-config.php constants. Database credentials are encrypted with WordPress salts and are never displayed after saving.', 'ai-chat-for-amazon-bedrock' ) . '</p>';
		echo '<p><code>AI_CHAT_BEDROCK_AWS_ACCESS_KEY</code>, <code>AI_CHAT_BEDROCK_AWS_SECRET_KEY</code>, <code>AI_CHAT_BEDROCK_AWS_SESSION_TOKEN</code></p>';
	}

	public function aws_region_render() {
		$this->select( 'aws_region', $this->regions(), 'us-east-1' );
	}
	public function aws_access_key_render() {
		$this->credential_input( 'aws_access_key', false );
	}
	public function aws_secret_key_render() {
		$this->credential_input( 'aws_secret_key', true );
	}
	public function aws_session_token_render() {
		$this->credential_input( 'aws_session_token', true );
		echo '<p class="description">' . esc_html__( 'Required only for temporary AWS credentials.', 'ai-chat-for-amazon-bedrock' ) . '</p>';
	}
	public function model_id_render() {
		$this->select( 'model_id', $this->models(), 'anthropic.claude-3-haiku-20240307-v1:0' );
	}
	public function max_tokens_render() {
		$value = $this->option( 'max_tokens', 1000 );
		echo '<input type="number" name="ai_chat_bedrock_settings[max_tokens]" value="' . esc_attr( $value ) . '" min="100" max="4000" step="100">';
	}
	public function temperature_render() {
		$value = $this->option( 'temperature', 0.7 );
		echo '<input type="number" name="ai_chat_bedrock_settings[temperature]" value="' . esc_attr( $value ) . '" min="0" max="1" step="0.1">';
	}
	public function system_prompt_render() {
		echo '<textarea name="ai_chat_bedrock_settings[system_prompt]" rows="5" class="large-text" maxlength="8000">' . esc_textarea( $this->option( 'system_prompt', 'You are a helpful AI assistant powered by Amazon Bedrock.' ) ) . '</textarea>';
	}
	public function chat_title_render() {
		$this->text_input( 'chat_title', 'Chat with AI', 120 );
	}
	public function welcome_message_render() {
		$this->text_input( 'welcome_message', 'Hello! How can I help you today?', 500 );
	}
	public function allow_public_chat_render() {
		$checked = ! empty( $this->option( 'allow_public_chat', false ) );
		echo '<label><input type="checkbox" name="ai_chat_bedrock_settings[allow_public_chat]" value="1" ' . checked( $checked, true, false ) . '> ' . esc_html__( 'Allow unauthenticated visitors to use paid Bedrock requests', 'ai-chat-for-amazon-bedrock' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'Disabled by default. Enabling this can incur AWS charges even with rate limiting.', 'ai-chat-for-amazon-bedrock' ) . '</p>';
	}
	public function rate_limit_render() {
		$value = $this->option( 'rate_limit_per_minute', 5 );
		echo '<input type="number" name="ai_chat_bedrock_settings[rate_limit_per_minute]" value="' . esc_attr( $value ) . '" min="1" max="60">';
	}
	public function debug_mode_render() {
		$checked = 'on' === $this->option( 'debug_mode', 'off' );
		echo '<label><input type="checkbox" name="ai_chat_bedrock_settings[debug_mode]" value="1" ' . checked( $checked, true, false ) . '> ' . esc_html__( 'Log redacted request metadata', 'ai-chat-for-amazon-bedrock' ) . '</label>';
	}

	public function validate_settings( $input ) {
		$input   = is_array( $input ) ? $input : array();
		$current = get_option( 'ai_chat_bedrock_settings', array() );
		$output  = array();
		$regions = $this->regions();
		$models  = $this->models();
		$region  = isset( $input['aws_region'] ) ? sanitize_key( $input['aws_region'] ) : 'us-east-1';
		$model   = isset( $input['model_id'] ) ? sanitize_text_field( $input['model_id'] ) : 'anthropic.claude-3-haiku-20240307-v1:0';
		$output['aws_region'] = isset( $regions[ $region ] ) ? $region : 'us-east-1';
		$output['model_id']   = isset( $models[ $model ] ) ? $model : 'anthropic.claude-3-haiku-20240307-v1:0';

		foreach ( array( 'aws_access_key', 'aws_secret_key', 'aws_session_token' ) as $key ) {
			$new_value = isset( $input[ $key ] ) ? trim( sanitize_text_field( $input[ $key ] ) ) : '';
			if ( '' === $new_value ) {
				$output[ $key ] = isset( $current[ $key ] ) ? $current[ $key ] : '';
				continue;
			}
			$encrypted = AI_Chat_Bedrock_Security::encrypt_secret( $new_value );
			if ( '' === $encrypted ) {
				add_settings_error( 'ai_chat_bedrock_settings', 'credential_encryption', __( 'The credential could not be encrypted; the existing value was preserved.', 'ai-chat-for-amazon-bedrock' ) );
				$output[ $key ] = isset( $current[ $key ] ) ? $current[ $key ] : '';
			} else {
				$output[ $key ] = $encrypted;
			}
		}

		$output['max_tokens']            = max( 100, min( 4000, isset( $input['max_tokens'] ) ? absint( $input['max_tokens'] ) : 1000 ) );
		$output['temperature']           = max( 0, min( 1, isset( $input['temperature'] ) ? (float) $input['temperature'] : 0.7 ) );
		$output['system_prompt']         = isset( $input['system_prompt'] ) ? AI_Chat_Bedrock_Security::string_substr( sanitize_textarea_field( $input['system_prompt'] ), 0, 8000 ) : '';
		$output['chat_title']            = isset( $input['chat_title'] ) ? sanitize_text_field( $input['chat_title'] ) : 'Chat with AI';
		$output['welcome_message']       = isset( $input['welcome_message'] ) ? sanitize_text_field( $input['welcome_message'] ) : 'Hello! How can I help you today?';
		$output['allow_public_chat']     = ! empty( $input['allow_public_chat'] );
		$output['rate_limit_per_minute'] = max( 1, min( 60, isset( $input['rate_limit_per_minute'] ) ? absint( $input['rate_limit_per_minute'] ) : 5 ) );
		$output['enable_streaming']      = 'off';
		$output['debug_mode']            = ! empty( $input['debug_mode'] ) ? 'on' : 'off';
		return $output;
	}

	private function is_plugin_screen( $hook_suffix ) {
		return false !== strpos( (string) $hook_suffix, $this->plugin_name );
	}
	private function field( $id, $title, $callback, $section ) {
		add_settings_field( $id, $title, array( $this, $callback ), 'ai_chat_bedrock_settings', $section );
	}
	private function option( $key, $default = '' ) {
		$options = get_option( 'ai_chat_bedrock_settings', array() );
		return isset( $options[ $key ] ) ? $options[ $key ] : $default;
	}
	private function text_input( $key, $default, $maxlength ) {
		echo '<input type="text" class="regular-text" name="ai_chat_bedrock_settings[' . esc_attr( $key ) . ']" value="' . esc_attr( $this->option( $key, $default ) ) . '" maxlength="' . absint( $maxlength ) . '">';
	}
	private function credential_input( $key, $password ) {
		$constants = array(
			'aws_access_key'    => 'AI_CHAT_BEDROCK_AWS_ACCESS_KEY',
			'aws_secret_key'    => 'AI_CHAT_BEDROCK_AWS_SECRET_KEY',
			'aws_session_token' => 'AI_CHAT_BEDROCK_AWS_SESSION_TOKEN',
		);
		$configured = ( isset( $constants[ $key ] ) && defined( $constants[ $key ] ) ) || '' !== $this->option( $key, '' );
		echo '<input type="' . ( $password ? 'password' : 'text' ) . '" class="regular-text" name="ai_chat_bedrock_settings[' . esc_attr( $key ) . ']" value="" autocomplete="new-password" placeholder="' . esc_attr( $configured ? __( 'Configured — enter a value to replace', 'ai-chat-for-amazon-bedrock' ) : '' ) . '">';
	}
	private function select( $key, $values, $default ) {
		$current = $this->option( $key, $default );
		echo '<select name="ai_chat_bedrock_settings[' . esc_attr( $key ) . ']">';
		foreach ( $values as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( $current, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}
	private function regions() {
		return array( 'us-east-1' => 'US East (N. Virginia)', 'us-east-2' => 'US East (Ohio)', 'us-west-1' => 'US West (N. California)', 'us-west-2' => 'US West (Oregon)', 'eu-west-1' => 'Europe (Ireland)', 'eu-central-1' => 'Europe (Frankfurt)', 'ap-northeast-1' => 'Asia Pacific (Tokyo)', 'ap-southeast-1' => 'Asia Pacific (Singapore)' );
	}
	private function models() {
		return array(
			'anthropic.claude-3-haiku-20240307-v1:0' => 'Claude 3 Haiku',
			'anthropic.claude-3-sonnet-20240229-v1:0' => 'Claude 3 Sonnet',
			'anthropic.claude-3-opus-20240229-v1:0' => 'Claude 3 Opus',
			'us.anthropic.claude-3-5-sonnet-20241022-v2:0' => 'Claude 3.5 Sonnet',
			'us.anthropic.claude-3-7-sonnet-20250219-v1:0' => 'Claude 3.7 Sonnet',
			'amazon.titan-text-express-v1' => 'Amazon Titan Text Express',
			'amazon.titan-text-premier-v1:0' => 'Amazon Titan Text Premier',
			'amazon.nova-text-v1:0' => 'Amazon Nova Text',
			'meta.llama3-8b-instruct-v1:0' => 'Meta Llama 3 8B',
			'meta.llama3-70b-instruct-v1:0' => 'Meta Llama 3 70B',
			'mistral.mistral-7b-instruct-v0:2' => 'Mistral 7B',
			'mistral.mixtral-8x7b-instruct-v0:1' => 'Mixtral 8x7B',
			'us.deepseek.r1-v1:0' => 'DeepSeek R1',
		);
	}
}
