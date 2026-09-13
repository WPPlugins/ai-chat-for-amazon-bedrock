<?php
/**
 * Read-only WordPress MCP server.
 *
 * @package AI_Chat_Bedrock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AI_Chat_Bedrock_WP_MCP_Server {
	private $tools = array();

	public function __construct() {
		$this->init_tools();
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	private function init_tools() {
		$this->tools = array(
			'search_posts'  => $this->tool( 'search_posts', 'Search published WordPress posts.', array( 'query' => 'string', 'category' => 'string', 'tag' => 'string', 'author' => 'string', 'limit' => 'integer' ) ),
			'get_post'      => $this->tool( 'get_post', 'Get a published WordPress post by ID or slug.', array( 'id' => 'integer', 'slug' => 'string' ) ),
			'get_categories'=> $this->tool( 'get_categories', 'List WordPress categories.', array( 'hide_empty' => 'boolean', 'limit' => 'integer' ) ),
			'get_tags'      => $this->tool( 'get_tags', 'List WordPress tags.', array( 'hide_empty' => 'boolean', 'limit' => 'integer' ) ),
			'get_site_info' => $this->tool( 'get_site_info', 'Get public WordPress site information.', array() ),
		);
	}

	private function tool( $name, $description, $properties ) {
		$schema = array();
		foreach ( $properties as $property => $type ) {
			$schema[ $property ] = array( 'type' => $type );
		}
		return array( 'name' => $name, 'description' => $description, 'parameters' => array( 'type' => 'object', 'properties' => empty( $schema ) ? new stdClass() : $schema, 'required' => array() ) );
	}

	public function register_routes() {
		register_rest_route( 'ai-chat-bedrock/v1/mcp', '/discover', array( 'methods' => 'GET', 'callback' => array( $this, 'handle_discover' ), 'permission_callback' => array( $this, 'check_permission' ) ) );
		register_rest_route( 'ai-chat-bedrock/v1/mcp', '/health', array( 'methods' => 'GET', 'callback' => array( $this, 'handle_health' ), 'permission_callback' => array( $this, 'check_permission' ) ) );
		foreach ( $this->tools as $name => $tool ) {
			register_rest_route( 'ai-chat-bedrock/v1/mcp/tools', '/' . $name, array( 'methods' => 'POST', 'callback' => array( $this, 'handle_tool_' . $name ), 'permission_callback' => array( $this, 'check_permission' ) ) );
		}
	}

	public function check_permission( $request ) {
		if ( current_user_can( 'read' ) ) {
			return true;
		}
		if ( ! get_option( 'ai_chat_bedrock_mcp_public_access', false ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Authentication is required for the MCP endpoint.', 'ai-chat-for-amazon-bedrock' ), array( 'status' => 401 ) );
		}
		if ( ! AI_Chat_Bedrock_Security::check_rate_limit( 'mcp-rest', 30 ) ) {
			return new WP_Error( 'rest_rate_limited', __( 'MCP request limit exceeded.', 'ai-chat-for-amazon-bedrock' ), array( 'status' => 429 ) );
		}
		return true;
	}

	public function handle_discover( $request ) {
		return rest_ensure_response( array( 'name' => 'WordPress MCP Server', 'description' => 'Read-only tools for public WordPress content.', 'version' => AI_CHAT_BEDROCK_VERSION, 'tools' => array_values( $this->tools ) ) );
	}

	public function handle_health( $request ) {
		return rest_ensure_response( array( 'status' => 'ok', 'version' => AI_CHAT_BEDROCK_VERSION ) );
	}

	public function handle_tool_search_posts( $request ) {
		$params = $this->params( $request );
		$limit  = isset( $params['limit'] ) ? max( 1, min( 20, absint( $params['limit'] ) ) ) : 5;
		$args   = array( 'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => $limit, 'ignore_sticky_posts' => true );
		if ( ! empty( $params['query'] ) ) {
			$args['s'] = sanitize_text_field( $params['query'] );
		}
		if ( ! empty( $params['category'] ) ) {
			$category = sanitize_text_field( $params['category'] );
			$args[ is_numeric( $category ) ? 'cat' : 'category_name' ] = is_numeric( $category ) ? absint( $category ) : sanitize_title( $category );
		}
		if ( ! empty( $params['tag'] ) ) {
			$tag = sanitize_text_field( $params['tag'] );
			$args[ is_numeric( $tag ) ? 'tag_id' : 'tag' ] = is_numeric( $tag ) ? absint( $tag ) : sanitize_title( $tag );
		}
		if ( ! empty( $params['author'] ) ) {
			$author = sanitize_text_field( $params['author'] );
			$args[ is_numeric( $author ) ? 'author' : 'author_name' ] = is_numeric( $author ) ? absint( $author ) : sanitize_user( $author );
		}
		$query = new WP_Query( $args );
		$posts = array_map( array( $this, 'format_post' ), $query->posts );
		return rest_ensure_response( array( 'posts' => $posts, 'total' => (int) $query->found_posts ) );
	}

	public function handle_tool_get_post( $request ) {
		$params = $this->params( $request );
		$post   = null;
		if ( ! empty( $params['id'] ) ) {
			$post = get_post( absint( $params['id'] ) );
		} elseif ( ! empty( $params['slug'] ) ) {
			$posts = get_posts( array( 'name' => sanitize_title( $params['slug'] ), 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => 1 ) );
			$post  = empty( $posts ) ? null : $posts[0];
		}
		if ( ! $post || 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
			return new WP_Error( 'post_not_found', __( 'Published post not found.', 'ai-chat-for-amazon-bedrock' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( array( 'post' => $this->format_post( $post, true ) ) );
	}

	public function handle_tool_get_categories( $request ) {
		return rest_ensure_response( array( 'categories' => $this->format_terms( get_categories( $this->term_args( $request ) ) ) ) );
	}

	public function handle_tool_get_tags( $request ) {
		return rest_ensure_response( array( 'tags' => $this->format_terms( get_tags( $this->term_args( $request ) ) ) ) );
	}

	public function handle_tool_get_site_info( $request ) {
		return rest_ensure_response( array( 'site_info' => array( 'name' => get_bloginfo( 'name' ), 'description' => get_bloginfo( 'description' ), 'url' => home_url( '/' ), 'language' => get_bloginfo( 'language' ), 'post_count' => (int) wp_count_posts()->publish ) ) );
	}

	public function format_post( $post, $include_content = false ) {
		$author = get_userdata( $post->post_author );
		$data   = array(
			'id' => (int) $post->ID,
			'title' => get_the_title( $post ),
			'slug' => $post->post_name,
			'date' => get_the_date( 'c', $post ),
			'excerpt' => wp_strip_all_tags( get_the_excerpt( $post ) ),
			'author' => $author ? $author->display_name : '',
			'url' => get_permalink( $post ),
		);
		if ( $include_content ) {
			$data['content'] = wp_strip_all_tags( strip_shortcodes( apply_filters( 'the_content', $post->post_content ) ) );
		}
		return $data;
	}

	private function params( $request ) {
		$params = $request->get_json_params();
		return is_array( $params ) ? $params : array();
	}

	private function term_args( $request ) {
		$params = $this->params( $request );
		return array( 'hide_empty' => ! empty( $params['hide_empty'] ), 'number' => isset( $params['limit'] ) ? max( 1, min( 100, absint( $params['limit'] ) ) ) : 20 );
	}

	private function format_terms( $terms ) {
		$output = array();
		if ( is_wp_error( $terms ) ) {
			return $output;
		}
		foreach ( $terms as $term ) {
			$output[] = array( 'id' => (int) $term->term_id, 'name' => $term->name, 'slug' => $term->slug, 'description' => wp_strip_all_tags( $term->description ), 'count' => (int) $term->count );
		}
		return $output;
	}
}
