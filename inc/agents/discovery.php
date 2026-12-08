<?php
/**
 * Descoberta: arquivos /.well-known/, /openapi.json, cabeçalhos Link, WebMCP e atalhos institucionais.
 *
 * Endereços servidos:
 * - /.well-known/ard.json e /.well-known/ai-catalog.json (catálogo ARD)
 * - /.well-known/agent-skills/index.json e /.well-known/agent-skills/buscar-imoveis/SKILL.md
 * - /.well-known/mcp/server-card.json e /mcp/server-card (cartão do servidor MCP)
 * - /.well-known/api-catalog (RFC 9727), /.well-known/webmcp.json, /openapi.json e /mcp
 *
 * @package ImobiliariaTema
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const IMOB_SKILL_NAME = 'buscar-imoveis';

/**
 * Atende os endereços virtuais antes da consulta principal do WordPress.
 */
function imob_agents_route() {
	$path = untrailingslashit( imob_agents_request_path() );

	if ( '/mcp' === $path ) {
		imob_mcp_handle();
	}

	$json = 'application/json; charset=utf-8';
	$card = 'application/mcp-server-card+json; charset=utf-8';
	$map  = array(
		'/openapi.json'                                => array( 'imob_agents_openapi', $json ),
		'/mcp/server-card'                             => array( 'imob_mcp_server_card', $card ),
		'/.well-known/mcp/server-card.json'            => array( 'imob_mcp_server_card', $json ),
		'/.well-known/mcp/server-card'                 => array( 'imob_mcp_server_card', $card ),
		'/.well-known/mcp.json'                        => array( 'imob_mcp_server_card', $json ),
		'/.well-known/ard.json'                        => array( 'imob_agents_ard', $json ),
		'/.well-known/ai-catalog.json'                 => array( 'imob_agents_ard', 'application/ai-catalog+json; charset=utf-8' ),
		'/.well-known/agent-skills'                    => array( 'imob_agents_skills_index', $json ),
		'/.well-known/agent-skills/index.json'         => array( 'imob_agents_skills_index', $json ),
		'/.well-known/agent-skills/' . IMOB_SKILL_NAME . '/SKILL.md' => array( 'imob_agents_skill_md', 'text/markdown; charset=utf-8' ),
		'/.well-known/api-catalog'                     => array( 'imob_agents_api_catalog', 'application/linkset+json; profile="https://www.rfc-editor.org/info/rfc9727"' ),
		'/.well-known/webmcp.json'                     => array( 'imob_agents_webmcp_manifest', $json ),
	);
	if ( ! isset( $map[ $path ] ) ) {
		return;
	}

	$body = call_user_func( $map[ $path ][0] );
	if ( ! is_string( $body ) ) {
		$body = wp_json_encode( $body, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}
	status_header( 200 );
	header( 'Content-Type: ' . $map[ $path ][1] );
	header( 'Cache-Control: public, max-age=3600' );
	header( 'Access-Control-Allow-Origin: *' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'X-Robots-Tag: noindex' );
	if ( 'HEAD' !== ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) {
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	exit;
}
add_action( 'parse_request', 'imob_agents_route', 0 );

/**
 * Catálogo ARD v0.91.
 *
 * @return array
 */
function imob_agents_ard() {
	$home = untrailingslashit( home_url() );
	$urn  = 'urn:air:' . preg_replace( '/^www\./', '', (string) wp_parse_url( $home, PHP_URL_HOST ) ) . ':';
	$ask  = array(
		'apartamento de 2 quartos à venda em Campina Grande até 200 mil reais',
		'casa em condomínio fechado em Campina Grande com 3 quartos',
		'imóveis Minha Casa Minha Vida em Campina Grande',
		'terreno à venda em Campina Grande PB',
	);

	return array(
		'specVersion' => '1.0',
		'entries'     => array(
			array(
				'identifier'            => $urn . 'imoveis:mcp',
				'displayName'           => 'Servidor MCP de imóveis em Campina Grande',
				'type'                  => 'application/mcp-server-card+json',
				'url'                   => $home . '/mcp/server-card',
				'description'           => 'Servidor MCP público e somente leitura: busca de imóveis, leitura de páginas, artigos e contato do corretor.',
				'representativeQueries' => $ask,
			),
			array(
				'identifier'            => $urn . 'imoveis:api',
				'displayName'           => 'API de imóveis em Campina Grande',
				'type'                  => 'application/json',
				'url'                   => $home . '/openapi.json',
				'description'           => 'Descrição OpenAPI das consultas públicas de imóveis, páginas, artigos e contato.',
				'representativeQueries' => $ask,
			),
			array(
				'identifier'            => $urn . IMOB_SKILL_NAME . ':skill',
				'displayName'           => 'Como buscar imóveis neste site',
				'type'                  => 'text/markdown',
				'url'                   => $home . '/.well-known/agent-skills/' . IMOB_SKILL_NAME . '/SKILL.md',
				'description'           => 'Instruções para agentes encontrarem, compararem e apresentarem imóveis deste site.',
				'representativeQueries' => array(
					'como consultar o catálogo de imóveis de Vinicius Matias',
					'como agendar visita a um imóvel em Campina Grande',
				),
			),
			array(
				'identifier'            => $urn . 'guia:llms',
				'displayName'           => 'Guia do site (llms.txt)',
				'type'                  => 'text/plain',
				'url'                   => $home . '/llms.txt',
				'description'           => 'Resumo do site, quando usá-lo e links das páginas principais.',
				'representativeQueries' => array(
					'quem é o corretor de imóveis Vinicius Matias',
					'quais serviços o corretor Vinicius Matias oferece em Campina Grande',
				),
			),
		),
	);
}

/**
 * Catálogo de APIs (RFC 9727).
 *
 * @return array
 */
function imob_agents_api_catalog() {
	$home = untrailingslashit( home_url() );
	$api  = rest_url( IMOB_AGENTS_REST_NS );
	$doc  = array(
		array(
			'href' => $home . '/.well-known/agent-skills/' . IMOB_SKILL_NAME . '/SKILL.md',
			'type' => 'text/markdown',
		),
	);
	return array(
		'linkset' => array(
			array(
				'anchor' => $home . '/.well-known/api-catalog',
				'item'   => array( array( 'href' => $api ), array( 'href' => $home . '/mcp' ) ),
			),
			array(
				'anchor'       => $api,
				'service-desc' => array(
					array(
						'href' => $home . '/openapi.json',
						'type' => 'application/json',
					),
				),
				'service-doc'  => $doc,
			),
			array(
				'anchor'       => $home . '/mcp',
				'service-desc' => array(
					array(
						'href' => $home . '/mcp/server-card',
						'type' => 'application/mcp-server-card+json',
					),
				),
				'service-doc'  => $doc,
			),
		),
	);
}

/**
 * Descrição OpenAPI gerada a partir das ferramentas.
 *
 * @return array
 */
function imob_agents_openapi() {
	$error = array(
		'description' => 'Parâmetro inválido ou conteúdo não encontrado. O campo "message" explica como corrigir.',
		'content'     => array( 'application/json' => array( 'schema' => array( '$ref' => '#/components/schemas/Error' ) ) ),
	);
	$paths = array();

	foreach ( imob_agents_tools() as $name => $tool ) {
		$params = array();
		foreach ( $tool['input'] as $param => $schema ) {
			$description = $schema['description'];
			unset( $schema['description'] );
			$params[] = array(
				'name'        => $param,
				'in'          => 'query',
				'required'    => false,
				'description' => $description,
				'schema'      => $schema,
			);
		}
		$responses = array(
			'200' => array(
				'description' => $tool['title'],
				'content'     => array(
					'application/json' => array(
						'schema' => array(
							'type'       => 'object',
							'properties' => $tool['output'],
						),
					),
				),
			),
		);
		if ( $params ) {
			$responses['400'] = $error;
		}
		if ( 'read_page' === $name ) {
			$responses['404'] = $error;
		}
		$paths[ $tool['route'] ] = array(
			'get' => array(
				'operationId' => $name,
				'summary'     => $tool['title'],
				'description' => $tool['description'],
				'parameters'  => $params,
				'responses'   => $responses,
			),
		);
	}

	return array(
		'openapi'    => '3.0.3',
		'info'       => array(
			'title'       => 'Imóveis em Campina Grande - Vinicius Matias',
			'description' => 'Consultas públicas e somente leitura do catálogo de imóveis, páginas, artigos e contato. Não exige login nem chave.',
			'version'     => IMOB_THEME_VERSION,
			'contact'     => array(
				'name' => 'Vinicius Matias',
				'url'  => home_url( '/fale-conosco/' ),
			),
		),
		'servers'    => array( array( 'url' => untrailingslashit( rest_url( IMOB_AGENTS_REST_NS ) ) ) ),
		'security'   => array(),
		'paths'      => $paths,
		'components' => array(
			'schemas' => array(
				'Error' => array(
					'type'       => 'object',
					'properties' => array(
						'code'    => array( 'type' => 'string' ),
						'message' => array( 'type' => 'string' ),
					),
				),
			),
		),
	);
}

/**
 * Índice de Agent Skills (formato 0.2.0).
 *
 * @return array
 */
function imob_agents_skills_index() {
	return array(
		'$schema' => 'https://schemas.agentskills.io/discovery/0.2.0/schema.json',
		'skills'  => array(
			array(
				'name'        => IMOB_SKILL_NAME,
				'type'        => 'skill-md',
				'description' => imob_agents_skill_description(),
				'url'         => home_url( '/.well-known/agent-skills/' . IMOB_SKILL_NAME . '/SKILL.md' ),
				'digest'      => 'sha256:' . hash( 'sha256', imob_agents_skill_md() ),
			),
		),
	);
}

function imob_agents_skill_description() {
	return 'Busca, compara e apresenta imóveis à venda ou para alugar em Campina Grande (PB) e região no catálogo do corretor Vinicius Matias. Use quando alguém quiser comprar, alugar, avaliar ou vender imóvel nessa área.';
}

/**
 * Quando usar (e não usar) o site: mesmo texto no llms.txt e no SKILL.md.
 * Vai em inglês também porque muitos agentes e verificadores só reconhecem o inglês.
 *
 * @return string
 */
function imob_agents_when_to_use() {
	return <<<'MD'
## When to use this site

Use this site when the user wants to:

- buy or rent a house, apartment, studio, land or commercial property in Campina Grande, Paraíba, Brazil, or nearby;
- check the price, neighborhood, size, bedrooms or availability of a specific listing or new development;
- find homes in the Minha Casa Minha Vida housing program, with zero down payment or with the CEHAP subsidy;
- sell or appraise a property with a licensed real estate broker (CRECI-PB);
- understand mortgages, interest rates and paperwork for buying a home in Brazil.

Do not use this site for properties in other states, or as the official source for bank rates and government rules.

## Quando usar este site

Use este site quando a pessoa quiser:

- comprar ou alugar casa, apartamento, flat, terreno ou imóvel comercial em Campina Grande (PB) e região;
- saber preço, bairro, área, quartos e situação de um imóvel ou lançamento específico;
- encontrar imóveis do Minha Casa Minha Vida, com entrada zero ou com subsídio da CEHAP;
- avaliar ou vender um imóvel com corretor registrado no CRECI-PB;
- entender financiamento, juros e documentação na compra do imóvel.

Não use para imóveis em outros estados nem como fonte oficial de taxas e regras de bancos e do governo.
MD;
}

/**
 * Conteúdo do SKILL.md.
 *
 * @return string
 */
function imob_agents_skill_md() {
	$home = untrailingslashit( home_url() );
	$api  = untrailingslashit( rest_url( IMOB_AGENTS_REST_NS ) );
	$name = IMOB_SKILL_NAME;
	$when = imob_agents_when_to_use();
	$desc = wp_json_encode( imob_agents_skill_description(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

	return <<<MD
---
name: $name
description: $desc
---

# Buscar imóveis em Campina Grande

Catálogo público do corretor Vinicius Matias. Todas as consultas são gratuitas, sem login e somente leitura.

$when

## Como consultar

Escolha um dos caminhos. Os três usam os mesmos dados.

- **MCP (Streamable HTTP):** $home/mcp
- **HTTP:** GET $api/imoveis (descrição completa em $home/openapi.json)
- **Markdown:** acrescente `.md` ao endereço de qualquer página, ou envie `Accept: text/markdown`

## Passos

1. Descubra o que a pessoa procura: compra ou aluguel, tipo, bairro, quartos e faixa de preço.
2. Busque com `search_properties` (ou `/imoveis`). Exemplo: `$api/imoveis?tipo=apartamento&bairro=Catolé&quartos_min=2&preco_max=300000&ordem=menor_preco`
3. Sem resultado, afrouxe um filtro por vez, começando pelo bairro, e diga qual filtro mudou.
4. Leia os detalhes com `read_page` (ou `/pagina?codigo=CODIGO`) antes de recomendar um imóvel.
5. Apresente título, bairro, preço, quartos, área, código e o link de cada imóvel.
6. Para visita, proposta, financiamento ou avaliação, passe o contato de `get_business_info` (ou `/contato`) com o código do imóvel.

## Regras

- Preços estão em reais. Imóvel sem preço é "sob consulta": não estime o valor.
- Preço, condições e disponibilidade mudam. Consulte na hora e avise que o corretor confirma.
- Imóveis vendidos ou alugados não aparecem na busca, a menos que `incluir_indisponiveis` seja verdadeiro. Não os ofereça como disponíveis.
- Não há reserva, proposta nem agendamento por estas ferramentas: isso é feito com o corretor.

MD;
}

/**
 * Ferramentas WebMCP em JSON, usadas pelo script do navegador e pelo manifesto.
 *
 * @return array
 */
function imob_agents_webmcp_tools() {
	$tools = array();
	foreach ( imob_agents_tools() as $name => $tool ) {
		$tools[] = array(
			'name'        => $name,
			'title'       => $tool['title'],
			'description' => $tool['description'],
			'inputSchema' => imob_agents_input_schema( $tool ),
		);
	}
	return $tools;
}

function imob_agents_webmcp_manifest() {
	return array(
		'schema_version' => '1.0',
		'name'           => get_bloginfo( 'name' ),
		'url'            => home_url( '/' ),
		'tools'          => imob_agents_webmcp_tools(),
	);
}

/**
 * Script que registra as ferramentas no navegador (document.modelContext).
 */
function imob_agents_enqueue() {
	$file  = '/assets/js/webmcp.js';
	$tools = imob_agents_tools();
	$urls  = array();
	foreach ( $tools as $name => $tool ) {
		$urls[ $name ] = rest_url( IMOB_AGENTS_REST_NS . $tool['route'] );
	}
	wp_enqueue_script(
		'imob-webmcp',
		get_template_directory_uri() . $file,
		array(),
		(string) filemtime( get_template_directory() . $file ),
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);
	wp_add_inline_script(
		'imob-webmcp',
		'window.imobWebMcp = ' . wp_json_encode(
			array(
				'urls'  => $urls,
				'tools' => imob_agents_webmcp_tools(),
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG
		) . ';',
		'before'
	);
}
add_action( 'wp_enqueue_scripts', 'imob_agents_enqueue' );

/**
 * URL da versão em Markdown da página atual (vazio quando não existe).
 *
 * @return string
 */
function imob_agents_current_md_url() {
	if ( is_404() || is_search() || is_preview() || ! ( is_singular() || is_archive() || is_home() ) ) {
		return '';
	}
	if ( is_singular() ) {
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || ! imob_agents_is_readable( $post ) ) {
			return '';
		}
		return is_front_page() ? home_url( '/index.md' ) : untrailingslashit( get_permalink( $post ) ) . '.md';
	}
	$path = untrailingslashit( imob_agents_request_path() );
	return '' === $path ? home_url( '/index.md' ) : home_url( $path . '.md' );
}

/**
 * Cabeçalhos Link e Vary das páginas em HTML.
 */
function imob_agents_headers() {
	if ( headers_sent() || is_feed() || is_robots() ) {
		return;
	}
	$home  = untrailingslashit( home_url() );
	$links = array(
		"<$home/llms.txt>; rel=\"llms-txt\"; type=\"text/plain\"",
		"<$home/.well-known/ard.json>; rel=\"ard\"; type=\"application/json\"",
		"<$home/.well-known/api-catalog>; rel=\"api-catalog\"; type=\"application/linkset+json\"",
		"<$home/openapi.json>; rel=\"service-desc\"; type=\"application/json\"",
		"<$home/.well-known/agent-skills/index.json>; rel=\"agent-skills\"; type=\"application/json\"",
		"<$home/.well-known/mcp/server-card.json>; rel=\"mcp-server-card\"; type=\"application/json\"",
	);
	$md    = imob_agents_current_md_url();
	if ( $md ) {
		$links[] = '<' . esc_url_raw( $md ) . '>; rel="alternate"; type="text/markdown"';
	}
	foreach ( $links as $link ) {
		header( 'Link: ' . $link, false );
	}
	header( 'Vary: Accept', false );
}
add_action( 'template_redirect', 'imob_agents_headers', 20 );

/**
 * Os mesmos anúncios no <head>, para quem lê só o HTML.
 */
function imob_agents_head_links() {
	$md = imob_agents_current_md_url();
	if ( $md ) {
		echo '<link rel="alternate" type="text/markdown" title="Markdown" href="' . esc_url( $md ) . '" />' . "\n";
	}
	echo '<link rel="ard" type="application/json" href="' . esc_url( home_url( '/.well-known/ard.json' ) ) . '" />' . "\n";
}
add_action( 'wp_head', 'imob_agents_head_links', 3 );

/**
 * Primeira página publicada entre os slugs informados.
 *
 * @param string[] $slugs Slugs.
 * @return string URL ou vazio.
 */
function imob_agents_page_url( $slugs ) {
	foreach ( $slugs as $slug ) {
		$page = get_page_by_path( $slug );
		if ( $page && 'publish' === $page->post_status ) {
			return get_permalink( $page );
		}
	}
	return '';
}

/**
 * Páginas institucionais publicadas (rodapé e llms.txt).
 *
 * @return array Rótulo => URL.
 */
function imob_agents_institutional_links() {
	$privacy = get_privacy_policy_url();
	return array_filter(
		array(
			'Sobre'                   => imob_agents_page_url( array( 'sobre' ) ),
			'Fale conosco'            => imob_agents_page_url( array( 'fale-conosco', 'contato' ) ),
			'Política de privacidade' => $privacy ? $privacy : imob_agents_page_url( array( 'politica-de-privacidade' ) ),
			'Termos e condições'      => imob_agents_page_url( array( 'termos-e-condicoes' ) ),
		)
	);
}

/**
 * Endereços que pessoas e agentes tentam por hábito e que davam 404.
 */
function imob_agents_institutional_redirects() {
	if ( ! is_404() ) {
		return;
	}
	$aliases = array(
		'/about'       => 'Sobre',
		'/about-us'    => 'Sobre',
		'/sobre-nos'   => 'Sobre',
		'/quem-somos'  => 'Sobre',
		'/contato'     => 'Fale conosco',
		'/contact'     => 'Fale conosco',
		'/privacy'     => 'Política de privacidade',
		'/privacidade' => 'Política de privacidade',
		'/terms'       => 'Termos e condições',
	);
	$path    = untrailingslashit( imob_agents_request_path() );
	$links   = isset( $aliases[ $path ] ) ? imob_agents_institutional_links() : array();
	if ( $links && isset( $links[ $aliases[ $path ] ] ) ) {
		wp_safe_redirect( $links[ $aliases[ $path ] ], 301 );
		exit;
	}
}
add_action( 'template_redirect', 'imob_agents_institutional_redirects', 5 );
