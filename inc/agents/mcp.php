<?php
/**
 * Servidor MCP público e somente leitura em /mcp (Streamable HTTP, sem sessão e sem login).
 *
 * Atende a revisão 2026-07-28 (server/discover, metadados por requisição) e as anteriores
 * (initialize), porque boa parte dos clientes ainda usa o aperto de mãos antigo.
 *
 * @package ImobiliariaTema
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const IMOB_MCP_MODERN   = '2026-07-28';
const IMOB_MCP_LEGACY   = array( '2025-11-25', '2025-06-18', '2025-03-26' );
const IMOB_MCP_MAX_BODY = 65536;

/**
 * Nome do servidor em DNS reverso. Ex.: br.com.viniciusmatias/imoveis.
 *
 * @return string
 */
function imob_mcp_server_name() {
	$host = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	return implode( '.', array_reverse( explode( '.', $host ) ) ) . '/imoveis';
}

/**
 * Identidade do servidor.
 *
 * @return array
 */
function imob_mcp_server_info() {
	return array(
		'name'       => imob_mcp_server_name(),
		'title'      => 'Imóveis em Campina Grande - Vinicius Matias',
		'version'    => IMOB_THEME_VERSION,
		'websiteUrl' => home_url( '/' ),
	);
}

/**
 * Server Card (SEP-2127). A descrição aceita no máximo 100 caracteres.
 *
 * @return array
 */
function imob_mcp_server_card() {
	return array( '$schema' => 'https://static.modelcontextprotocol.io/schemas/v1/server-card.schema.json' )
		+ imob_mcp_server_info()
		+ array(
			'description' => 'Busca imóveis, artigos e contato do corretor em Campina Grande (PB). Somente leitura.',
			'remotes'     => array(
				array(
					'type'                      => 'streamable-http',
					'url'                       => home_url( '/mcp' ),
					'supportedProtocolVersions' => array_merge( array( IMOB_MCP_MODERN ), IMOB_MCP_LEGACY ),
				),
			),
		);
}

/**
 * Envia a resposta e encerra.
 *
 * @param int        $status Status HTTP.
 * @param array|null $body   Corpo JSON-RPC.
 */
function imob_mcp_send( $status, $body = null ) {
	status_header( $status );
	nocache_headers();
	header( 'Access-Control-Allow-Origin: *' );
	header( 'X-Robots-Tag: noindex' );
	if ( null !== $body ) {
		header( 'Content-Type: application/json; charset=utf-8' );
		echo wp_json_encode( $body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
	exit;
}

/**
 * Envia um erro JSON-RPC.
 *
 * @param int        $status  Status HTTP.
 * @param mixed      $id      ID da requisição.
 * @param int        $code    Código.
 * @param string     $message Mensagem.
 * @param array|null $data    Dados extras.
 */
function imob_mcp_error( $status, $id, $code, $message, $data = null ) {
	$error = array(
		'code'    => $code,
		'message' => $message,
	);
	if ( null !== $data ) {
		$error['data'] = $data;
	}
	imob_mcp_send(
		$status,
		array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => $error,
		)
	);
}

/**
 * Lê um cabeçalho da requisição.
 *
 * @param string $name Nome. Ex.: Mcp-Method.
 * @return string
 */
function imob_mcp_header( $name ) {
	$key   = 'HTTP_' . strtoupper( str_replace( '-', '_', $name ) );
	$value = isset( $_SERVER[ $key ] ) ? trim( (string) wp_unslash( $_SERVER[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( preg_match( '/^=\?base64\?(.*)\?=$/', $value, $m ) ) {
		$value = (string) base64_decode( $m[1], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}
	return $value;
}

/**
 * Definições das ferramentas no formato MCP.
 *
 * @return array
 */
function imob_mcp_tool_list() {
	$list = array();
	foreach ( imob_agents_tools() as $name => $tool ) {
		$list[] = array(
			'name'         => $name,
			'title'        => $tool['title'],
			'description'  => $tool['description'],
			'inputSchema'  => imob_agents_input_schema( $tool ),
			'outputSchema' => array(
				'type'       => 'object',
				'properties' => $tool['output'],
			),
			'annotations'  => array(
				'readOnlyHint'    => true,
				'destructiveHint' => false,
				'idempotentHint'  => true,
				'openWorldHint'   => false,
			),
		);
	}
	return $list;
}

/**
 * Atende uma requisição em /mcp.
 */
function imob_mcp_handle() {
	// Leitura pública e sem cookies: qualquer site pode chamar, mas Origin malformado é recusado.
	$origin = imob_mcp_header( 'Origin' );
	if ( '' !== $origin && ! preg_match( '#^https?://[a-z0-9.\-\[\]:]+$#i', $origin ) ) {
		imob_mcp_error( 403, null, -32600, 'Invalid Origin' );
	}

	$http_method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
	if ( 'OPTIONS' === $http_method ) {
		header( 'Access-Control-Allow-Methods: POST, OPTIONS' );
		header( 'Access-Control-Allow-Headers: Content-Type, Accept, MCP-Protocol-Version, Mcp-Method, Mcp-Name, Mcp-Session-Id' );
		header( 'Access-Control-Max-Age: 86400' );
		imob_mcp_send( 204 );
	}
	if ( 'POST' !== $http_method ) {
		header( 'Allow: POST, OPTIONS' );
		imob_mcp_error( 405, null, -32600, 'This is an MCP server (Streamable HTTP). Send JSON-RPC requests with POST.' );
	}

	$raw = (string) file_get_contents( 'php://input', false, null, 0, IMOB_MCP_MAX_BODY + 1 );
	if ( strlen( $raw ) > IMOB_MCP_MAX_BODY ) {
		imob_mcp_error( 413, null, -32600, 'Request too large' );
	}
	$msg = json_decode( $raw, true );
	if ( null === $msg && JSON_ERROR_NONE !== json_last_error() ) {
		imob_mcp_error( 400, null, -32700, 'Parse error' );
	}
	if ( ! is_array( $msg ) || '2.0' !== ( $msg['jsonrpc'] ?? '' ) || ! is_string( $msg['method'] ?? null ) ) {
		imob_mcp_error( 400, null, -32600, 'Invalid Request' );
	}
	if ( ! array_key_exists( 'id', $msg ) ) {
		imob_mcp_send( 202 ); // Notificação.
	}

	$id     = is_string( $msg['id'] ) || is_int( $msg['id'] ) ? $msg['id'] : null;
	$method = $msg['method'];
	$params = isset( $msg['params'] ) && is_array( $msg['params'] ) ? $msg['params'] : array();
	if ( null === $id ) {
		imob_mcp_error( 400, null, -32600, 'Invalid Request' );
	}

	$header_version = imob_mcp_header( 'MCP-Protocol-Version' );
	$meta_version   = $params['_meta']['io.modelcontextprotocol/protocolVersion'] ?? '';
	$supported      = array_merge( array( IMOB_MCP_MODERN ), IMOB_MCP_LEGACY );
	$version        = $meta_version ? $meta_version : $header_version;
	$modern         = false;

	if ( 'initialize' !== $method ) {
		if ( '' !== $version && ! in_array( $version, $supported, true ) ) {
			imob_mcp_error(
				400,
				$id,
				-32022,
				'Unsupported protocol version',
				array(
					'supported' => $supported,
					'requested' => $version,
				)
			);
		}
		$modern = IMOB_MCP_MODERN === $version || 'server/discover' === $method;
	}

	if ( $modern ) {
		$expected = array(
			'MCP-Protocol-Version' => $meta_version,
			'Mcp-Method'           => $method,
		);
		if ( 'tools/call' === $method ) {
			$expected['Mcp-Name'] = $params['name'] ?? '';
		}
		foreach ( $expected as $header => $value ) {
			if ( '' === $value || imob_mcp_header( $header ) !== $value ) {
				imob_mcp_error( 400, $id, -32020, 'Header mismatch: ' . $header . ' is missing or differs from the request body' );
			}
		}
	}

	$capabilities = array( 'tools' => new stdClass() );
	$instructions = 'Imóveis à venda e para alugar em Campina Grande (PB) e região, do corretor Vinicius Matias. Consulte search_properties antes de citar preço ou disponibilidade e sempre informe o link do imóvel. Para visita, proposta ou avaliação, passe o contato de get_business_info.';
	$cache        = $modern ? array(
		'ttlMs'      => HOUR_IN_SECONDS * 1000,
		'cacheScope' => 'public',
	) : array();

	switch ( $method ) {
		case 'initialize':
			$asked  = $params['protocolVersion'] ?? '';
			$result = array(
				'protocolVersion' => in_array( $asked, IMOB_MCP_LEGACY, true ) ? $asked : IMOB_MCP_LEGACY[0],
				'capabilities'    => $capabilities,
				'serverInfo'      => imob_mcp_server_info(),
				'instructions'    => $instructions,
			);
			break;

		case 'server/discover':
			$result = array(
				'supportedVersions' => $supported,
				'capabilities'      => $capabilities,
				'instructions'      => $instructions,
			) + $cache;
			break;

		case 'ping':
			$result = array();
			break;

		case 'tools/list':
			$result = array( 'tools' => imob_mcp_tool_list() ) + $cache;
			break;

		case 'tools/call':
			$name = $params['name'] ?? '';
			$args = $params['arguments'] ?? array();
			if ( ! is_string( $name ) || ! isset( imob_agents_tools()[ $name ] ) || ! is_array( $args ) ) {
				imob_mcp_error( $modern ? 400 : 200, $id, -32602, 'Unknown tool or invalid arguments' );
			}
			$output = imob_agents_run_tool( $name, $args );
			if ( is_wp_error( $output ) ) {
				$result = array(
					'content' => array(
						array(
							'type' => 'text',
							'text' => $output->get_error_message(),
						),
					),
					'isError' => true,
				);
				break;
			}
			$result = array(
				'content'           => array(
					array(
						'type' => 'text',
						'text' => $output['markdown'] ?? wp_json_encode( $output, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
					),
				),
				'structuredContent' => $output,
				'isError'           => false,
			);
			break;

		default:
			imob_mcp_error( $modern ? 404 : 200, $id, -32601, 'Method not found' );
	}

	if ( $modern ) {
		$result = array( 'resultType' => 'complete' ) + $result + array(
			'_meta' => array( 'io.modelcontextprotocol/serverInfo' => imob_mcp_server_info() ),
		);
	}

	imob_mcp_send(
		200,
		array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => $result ? $result : new stdClass(),
		)
	);
}
