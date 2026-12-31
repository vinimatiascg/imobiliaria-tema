<?php
/**
 * Versão em Markdown das páginas para agentes de IA.
 *
 * - /qualquer-pagina.md (a home é /index.md) ou a URL normal com "Accept: text/markdown";
 * - listagens, taxonomias e arquivos também têm versão em texto;
 * - página inexistente devolve 404 em Markdown, com atalhos para o que existe.
 *
 * @package ImobiliariaTema
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Estado da requisição: '' (HTML), 'url' (pedido por .md) ou 'accept' (pedido por cabeçalho).
 *
 * @param string|null $set Novo valor.
 * @return string
 */
function imob_md_mode( $set = null ) {
	static $mode = '';
	if ( null !== $set ) {
		$mode = $set;
	}
	return $mode;
}

/**
 * O cliente prefere Markdown a HTML?
 *
 * @param string $accept Cabeçalho Accept.
 * @return bool
 */
function imob_md_accepts( $accept ) {
	$q = array(
		'text/markdown' => 0.0,
		'text/html'     => 0.0,
	);
	foreach ( explode( ',', strtolower( $accept ) ) as $part ) {
		$bits = array_map( 'trim', explode( ';', $part ) );
		if ( ! isset( $q[ $bits[0] ] ) ) {
			continue;
		}
		$weight = 1.0;
		foreach ( array_slice( $bits, 1 ) as $param ) {
			if ( 0 === strpos( $param, 'q=' ) ) {
				$weight = (float) substr( $param, 2 );
			}
		}
		$q[ $bits[0] ] = $weight;
	}
	return $q['text/markdown'] > 0 && $q['text/markdown'] >= $q['text/html'];
}

/**
 * Detecta o pedido de Markdown antes de o WordPress interpretar a URL.
 * O ".md" é retirado do endereço, e a página é encontrada pelas regras normais do site.
 *
 * @param bool $parse Continua a interpretação da URL.
 * @return bool
 */
function imob_md_detect( $parse ) {
	$method = $_SERVER['REQUEST_METHOD'] ?? 'GET'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( is_admin() || ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
		return $parse;
	}

	$path = imob_agents_request_path();
	if ( preg_match( '#^/(?!wp-|\.well-known/)(.+)\.md$#', $path, $m ) ) {
		$uri   = (string) $_SERVER['REQUEST_URI']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$clean = 'index' === $m[1] ? '/' : '/' . $m[1] . '/';
		$base  = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		$query = strpos( $uri, '?' );

		$_SERVER['REQUEST_URI'] = $base . $clean . ( false === $query ? '' : substr( $uri, $query ) );
		imob_md_mode( 'url' );
	} elseif ( imob_md_accepts( (string) ( $_SERVER['HTTP_ACCEPT'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		imob_md_mode( 'accept' );
	}
	return $parse;
}
add_filter( 'do_parse_request', 'imob_md_detect', 0 );

/**
 * Responde em Markdown quando a página existe. Roda antes do tema, do Elementor e do redirecionamento canônico.
 */
function imob_md_serve() {
	if ( '' === imob_md_mode() || is_404() || is_feed() || is_robots() || is_trackback() || is_embed() || is_preview() || get_query_var( 'sitemap' ) ) {
		return;
	}

	if ( is_singular() ) {
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || ! imob_agents_is_readable( $post ) ) {
			return;
		}
		imob_md_send( 200, imob_md_post_document( $post ), get_permalink( $post ) );
	}

	if ( is_archive() || is_home() || is_search() ) {
		imob_md_send( 200, imob_md_archive_document(), home_url( add_query_arg( array() ) ) );
	}
}
add_action( 'template_redirect', 'imob_md_serve', 0 );

/**
 * 404 em Markdown, depois dos redirecionamentos de endereços antigos (prioridade 10).
 */
function imob_md_serve_404() {
	if ( '' !== imob_md_mode() && is_404() ) {
		imob_md_send( 404, imob_md_not_found_document() );
	}
}
add_action( 'template_redirect', 'imob_md_serve_404', 11 );

/**
 * Envia o documento e encerra.
 *
 * @param int    $status    Status HTTP.
 * @param string $markdown  Documento.
 * @param string $canonical URL da página em HTML.
 */
function imob_md_send( $status, $markdown, $canonical = '' ) {
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	status_header( $status );
	// A URL normal serve dois formatos: nunca pode ficar em cache compartilhado que ignore o Vary.
	nocache_headers();
	header( 'Content-Type: text/markdown; charset=utf-8' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Vary: Accept', false );
	if ( 'url' === imob_md_mode() ) {
		header( 'X-Robots-Tag: noindex' ); // Evita conteúdo duplicado no Google.
	}
	if ( $canonical ) {
		header( 'Link: <' . esc_url_raw( $canonical ) . '>; rel="canonical"', false );
	}
	if ( 'HEAD' !== ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) {
		echo $markdown; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	exit;
}

/**
 * Documento de uma página, artigo, imóvel, empreendimento ou construtora.
 *
 * @param WP_Post $post Conteúdo.
 * @return string
 */
function imob_md_post_document( $post ) {
	$title = html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
	if ( (int) get_option( 'page_on_front' ) === $post->ID ) {
		$title = get_bloginfo( 'name' );
	}
	$parts = array( '# ' . $title );

	if ( 'imovel' === $post->post_type ) {
		$parts[] = imob_md_property_facts( $post );
	} elseif ( 'empreendimento' === $post->post_type ) {
		$parts[] = imob_md_development_facts( $post );
	} elseif ( 'post' === $post->post_type ) {
		$parts[] = 'Publicado em ' . get_the_date( 'd/m/Y', $post ) . ', por ' . get_the_author_meta( 'display_name', (int) $post->post_author ) . '.';
	}

	$body = imob_md_post_body( $post );
	// O título da página já abre o documento.
	$body    = preg_replace( '/^\s*# ' . preg_quote( $title, '/' ) . '\s*\n/u', '', $body );
	$parts[] = $body;

	if ( in_array( $post->post_type, array( 'imovel', 'empreendimento' ), true ) ) {
		$features = wp_get_post_terms( $post->ID, 'caracteristica', array( 'fields' => 'names' ) );
		if ( $features && ! is_wp_error( $features ) ) {
			$parts[] = "## Características\n\n- " . implode( "\n- ", $features );
		}
	}

	if ( 'empreendimento' === $post->post_type || 'construtora' === $post->post_type ) {
		$key     = 'empreendimento' === $post->post_type ? '_imob_empreendimento_id' : '_imob_construtora_id';
		$related = get_posts(
			array(
				'post_type'      => 'imovel',
				'post_status'    => 'publish',
				'posts_per_page' => 20,
				'meta_key'       => $key, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => $post->ID, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		if ( $related ) {
			$parts[] = "## Imóveis\n\n" . implode( "\n", array_map( 'imob_md_property_line', $related ) );
		}
	}

	if ( 'page' === $post->post_type ) {
		$parts[] = imob_md_page_listing( $post );
	}

	$parts[] = imob_md_contact_block();

	return imob_md_frontmatter(
		array(
			'title'       => $title,
			'description' => imob_agents_summary( $post ),
			'url'         => get_permalink( $post ),
			'updated'     => get_the_modified_date( 'Y-m-d', $post ),
			'lang'        => 'pt-BR',
		)
	) . imob_md_join( $parts );
}

/**
 * Corpo do conteúdo, já convertido.
 *
 * @param WP_Post $post Conteúdo.
 * @return string
 */
function imob_md_post_body( $post ) {
	$previous        = $GLOBALS['post'] ?? null;
	$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
	setup_postdata( $post );

	$html = '';
	if ( 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true ) && class_exists( '\Elementor\Plugin' ) ) {
		$html = (string) \Elementor\Plugin::$instance->frontend->get_builder_content_for_display( $post->ID );
	}
	if ( '' === trim( wp_strip_all_tags( $html ) ) ) {
		$html = (string) apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
	}

	$GLOBALS['post'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
	if ( $previous ) {
		setup_postdata( $previous );
	}
	return imob_md_from_html( $html );
}

/**
 * Páginas que são listagens (imóveis por filtro e blog) não têm texto próprio: lista os itens.
 *
 * @param WP_Post $post Página.
 * @return string
 */
function imob_md_page_listing( $post ) {
	if ( imob_get_blog_page_id() === $post->ID ) {
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 30,
			)
		);
		return "## Artigos\n\n" . implode( "\n", array_map( 'imob_md_post_line', $posts ) );
	}

	// Página do Elementor com o widget Grid de Imóveis: a lista já vem no conteúdo.
	if ( null !== imob_page_grid_settings( $post->ID ) ) {
		return '';
	}

	$filters = imob_agents_page_filters( $post );
	if ( null === $filters ) {
		return '';
	}
	$result = imob_agents_search_properties( $filters + array( 'por_pagina' => 20 ) );
	if ( is_wp_error( $result ) || ! $result['imoveis'] ) {
		return "## Imóveis disponíveis\n\nNenhum imóvel disponível nesta seleção no momento.";
	}
	$text = "## Imóveis disponíveis\n\n" . implode( "\n", array_map( 'imob_md_property_line', wp_list_pluck( $result['imoveis'], 'id' ) ) );
	if ( $result['paginas'] > 1 ) {
		$text .= sprintf( "\n\nMostrando %d de %d imóveis. Para ver todos ou filtrar por preço, bairro e quartos, use %s.", count( $result['imoveis'] ), $result['total'], rest_url( IMOB_AGENTS_REST_NS . '/imoveis' ) );
	}
	return $text;
}

/**
 * Filtros de uma página de listagem, no formato da busca dos agentes.
 *
 * @param WP_Post $post Página.
 * @return array|null Nulo quando a página não é listagem.
 */
function imob_agents_page_filters( $post ) {
	$grid = imob_page_grid_settings( $post->ID );
	if ( null !== $grid ) {
		return array_filter(
			array(
				'tipo'       => $grid['filter_tipo'] ?? '',
				'bairro'     => $grid['filter_localidade'] ?? '',
				'finalidade' => $grid['filter_finalidade'] ?? '',
			)
		);
	}

	$filters  = imob_get_page_default_property_filters( $post->post_name );
	$template = (string) get_post_meta( $post->ID, '_wp_page_template', true );
	if ( null === $filters ) {
		return 'template-imoveis.php' === $template || 0 === strpos( $template, 'templates/properties' ) ? array() : null;
	}
	if ( isset( $filters['localidade'] ) ) {
		$filters['bairro'] = $filters['localidade'];
		unset( $filters['localidade'] );
	}
	return $filters;
}

/**
 * Documento de arquivos, taxonomias e buscas.
 *
 * @return string
 */
function imob_md_archive_document() {
	global $wp_query;

	if ( is_search() ) {
		$title = 'Resultados da busca';
	} elseif ( is_post_type_archive() ) {
		$title = post_type_archive_title( '', false );
	} elseif ( is_tax() || is_category() || is_tag() ) {
		$title = single_term_title( '', false );
	} elseif ( is_home() ) {
		$title = 'Artigos';
	} else {
		$title = wp_strip_all_tags( get_the_archive_title() );
	}
	$title = html_entity_decode( (string) $title, ENT_QUOTES, 'UTF-8' );

	$lines = array();
	foreach ( $wp_query->posts as $p ) {
		if ( imob_agents_is_readable( $p ) ) {
			$lines[] = 'imovel' === $p->post_type ? imob_md_property_line( $p ) : imob_md_post_line( $p );
		}
	}

	$page  = max( 1, (int) get_query_var( 'paged' ) );
	$pages = max( 1, (int) $wp_query->max_num_pages );
	$nav   = $pages > 1 ? sprintf( 'Página %d de %d.', $page, $pages ) : '';
	if ( $page < $pages ) {
		$nav .= ' [Próxima página](' . esc_url_raw( get_pagenum_link( $page + 1, false ) ) . ')';
	}

	return imob_md_frontmatter(
		array(
			'title' => $title,
			'url'   => esc_url_raw( get_pagenum_link( $page, false ) ),
			'lang'  => 'pt-BR',
		)
	) . imob_md_join(
		array(
			'# ' . $title,
			is_search() ? '' : imob_md_from_html( (string) get_the_archive_description() ),
			$lines ? implode( "\n", $lines ) : 'Nenhum resultado.',
			$nav,
			imob_md_contact_block(),
		)
	);
}

/**
 * Documento do erro 404.
 *
 * @return string
 */
function imob_md_not_found_document() {
	$home = untrailingslashit( home_url() );
	return imob_md_join(
		array(
			'# 404: página não encontrada',
			'O endereço pedido não existe neste site ou foi removido. Se era um imóvel, ele pode ter saído do catálogo: busque opções parecidas em vez de repetir dados antigos.',
			"## Para onde ir\n\n" . implode(
				"\n",
				array(
					"- [Página inicial]($home/)",
					"- [Todos os imóveis]($home/imoveis/)",
					"- [Guia do site para agentes]($home/llms.txt)",
					"- [Mapa do site]($home/sitemap_index.xml)",
					'- Busca de imóveis em JSON: ' . rest_url( IMOB_AGENTS_REST_NS . '/imoveis' ) . '?termo=PALAVRAS',
					"- Servidor MCP: $home/mcp",
				)
			),
			imob_md_contact_block(),
		)
	);
}

/**
 * Ficha do imóvel.
 *
 * @param WP_Post $post Imóvel.
 * @return string
 */
function imob_md_property_facts( $post ) {
	$d     = imob_agents_property_data( $post );
	$facts = array(
		'Código'                   => $d['codigo'],
		'Situação'                 => $d['situacao'] ?? '',
		'Tipo'                     => implode( ', ', $d['tipos'] ?? array() ),
		'Bairro'                   => $d['bairro'] ?? '',
		'Endereço'                 => $d['endereco'] ?? '',
		'Preço de venda'           => isset( $d['preco_venda'] ) ? imob_md_money( $d['preco_venda'] ) : '',
		'Aluguel'                  => isset( $d['preco_aluguel'] ) ? imob_md_money( $d['preco_aluguel'] ) . ' por mês' : '',
		'Condomínio'               => isset( $d['condominio'] ) ? imob_md_money( $d['condominio'] ) : '',
		'IPTU'                     => isset( $d['iptu'] ) ? imob_md_money( $d['iptu'] ) : '',
		'Quartos'                  => $d['quartos'] ?? '',
		'Suítes'                   => $d['suites'] ?? '',
		'Banheiros'                => $d['banheiros'] ?? '',
		'Vagas'                    => $d['vagas'] ?? '',
		'Área privativa'           => isset( $d['area_privativa_m2'] ) ? imob_md_decimal( $d['area_privativa_m2'] ) . ' m²' : '',
		'Área total'               => isset( $d['area_total_m2'] ) ? imob_md_decimal( $d['area_total_m2'] ) . ' m²' : '',
		'Empreendimento'           => $d['empreendimento'] ?? '',
		'Construtora'              => $d['construtora'] ?? '',
		'Registro de incorporação' => trim( (string) get_post_meta( $post->ID, '_imob_registro_incorporacao', true ) ),
	);
	if ( '' === $facts['Preço de venda'] && '' === $facts['Aluguel'] ) {
		$facts['Preço de venda'] = 'sob consulta';
	}
	return imob_md_facts( $facts );
}

/**
 * Ficha do empreendimento.
 *
 * @param WP_Post $post Empreendimento.
 * @return string
 */
function imob_md_development_facts( $post ) {
	$stage    = imob_get_empreendimento_estagio_data( $post->ID );
	$const_id = (int) get_post_meta( $post->ID, '_imob_emp_construtora_id', true );
	return imob_md_facts(
		array(
			'Construtora'              => $const_id ? get_the_title( $const_id ) : '',
			'Estágio da obra'          => $stage['name'] ?? '',
			'Previsão de entrega'      => (string) get_post_meta( $post->ID, '_imob_emp_previsao', true ),
			'Endereço'                 => (string) get_post_meta( $post->ID, '_imob_emp_endereco', true ),
			'Registro de incorporação' => trim( (string) get_post_meta( $post->ID, '_imob_emp_registro_incorporacao', true ) ),
		)
	);
}

/**
 * Lista "- **Rótulo:** valor", sem os campos vazios.
 *
 * @param array $facts Campos.
 * @return string
 */
function imob_md_facts( $facts ) {
	$lines = array();
	foreach ( $facts as $label => $value ) {
		if ( '' !== (string) $value ) {
			$lines[] = "- **$label:** " . html_entity_decode( (string) $value, ENT_QUOTES, 'UTF-8' );
		}
	}
	return implode( "\n", $lines );
}

/**
 * Linha de um imóvel em listagens.
 *
 * @param WP_Post|int $post Imóvel.
 * @return string
 */
function imob_md_property_line( $post ) {
	$d       = imob_agents_property_data( $post );
	$details = array_filter(
		array(
			$d['bairro'] ?? '',
			isset( $d['quartos'] ) ? $d['quartos'] . ( 1 === $d['quartos'] ? ' quarto' : ' quartos' ) : '',
			isset( $d['area_privativa_m2'] ) ? imob_md_decimal( $d['area_privativa_m2'] ) . ' m²' : '',
			isset( $d['preco_venda'] ) ? imob_md_money( $d['preco_venda'] ) : '',
			isset( $d['preco_aluguel'] ) ? imob_md_money( $d['preco_aluguel'] ) . '/mês' : '',
			isset( $d['preco_venda'] ) || isset( $d['preco_aluguel'] ) ? '' : 'preço sob consulta',
			$d['situacao'] ?? '',
		)
	);
	return '- [' . imob_md_link_text( $d['titulo'] ) . '](' . $d['url'] . '): ' . implode( ', ', $details );
}

/**
 * Linha de um conteúdo em listagens.
 *
 * @param WP_Post $post Conteúdo.
 * @return string
 */
function imob_md_post_line( $post ) {
	$summary = imob_agents_summary( $post );
	return '- [' . imob_md_link_text( html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ) ) . '](' . get_permalink( $post ) . ')' . ( $summary ? ': ' . $summary : '' );
}

/**
 * Contato, no fim de cada documento.
 *
 * @return string
 */
function imob_md_contact_block() {
	$b = imob_business_info();
	return "## Contato\n\n" . imob_md_facts(
		array(
			'Corretor' => $b['name'] . ' (' . implode( ', ', $b['credentials'] ) . ')',
			'WhatsApp' => $b['phone'] . ' (' . $b['whatsapp_url'] . ')',
			'E-mail'   => $b['email'],
			'Endereço' => $b['street'] . ', ' . $b['city'] . ' - ' . $b['region'] . ', ' . $b['postal_code'],
		)
	);
}

function imob_md_money( $value ) {
	return 'R$ ' . number_format( (float) $value, 2, ',', '.' );
}

function imob_md_decimal( $value ) {
	return rtrim( rtrim( number_format( (float) $value, 2, ',', '.' ), '0' ), ',' );
}

function imob_md_link_text( $text ) {
	return str_replace( array( '\\', '[', ']' ), array( '\\\\', '\[', '\]' ), $text );
}

function imob_md_join( $parts ) {
	return implode( "\n\n", array_filter( array_map( 'trim', $parts ), 'strlen' ) ) . "\n";
}

/**
 * Cabeçalho YAML. Strings em JSON são YAML válido.
 *
 * @param array $fields Campos.
 * @return string
 */
function imob_md_frontmatter( $fields ) {
	$out = "---\n";
	foreach ( array_filter( $fields, 'strlen' ) as $key => $value ) {
		$out .= $key . ': ' . wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";
	}
	return $out . "---\n\n";
}

/**
 * Converte HTML em Markdown.
 *
 * @param string $html HTML.
 * @return string
 */
function imob_md_from_html( $html ) {
	if ( '' === trim( $html ) ) {
		return '';
	}
	if ( ! class_exists( 'DOMDocument' ) ) {
		return trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );
	}
	$dom      = new DOMDocument();
	$previous = libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>', LIBXML_NONET );
	libxml_clear_errors();
	libxml_use_internal_errors( $previous );

	$body = $dom->getElementsByTagName( 'body' )->item( 0 );
	$text = $body ? imob_md_children( $body ) : '';
	$text = preg_replace( "/[ \t]+\n/", "\n", $text );
	return trim( preg_replace( "/\n{3,}/", "\n\n", $text ) );
}

function imob_md_children( $node ) {
	$out = '';
	foreach ( $node->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName
		$out .= imob_md_node( $child );
	}
	return $out;
}

/**
 * Texto de um nó em uma linha só.
 *
 * @param DOMNode $node Nó.
 * @return string
 */
function imob_md_inline( $node ) {
	return trim( preg_replace( '/\s+/u', ' ', imob_md_children( $node ) ) );
}

/**
 * Converte um nó.
 *
 * @param DOMNode $node Nó.
 * @return string
 */
function imob_md_node( $node ) {
	if ( $node instanceof DOMText ) {
		return preg_replace( '/\s+/u', ' ', $node->nodeValue ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName
	}
	if ( ! $node instanceof DOMElement ) {
		return '';
	}

	$tag   = strtolower( $node->nodeName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName
	$class = ' ' . $node->getAttribute( 'class' ) . ' ';
	if (
		in_array( $tag, array( 'script', 'style', 'svg', 'noscript', 'form', 'iframe', 'button', 'input', 'select', 'textarea', 'template', 'link', 'meta' ), true )
		|| 'true' === $node->getAttribute( 'aria-hidden' )
		|| preg_match( '/ (material-symbols-outlined|screen-reader-text|sharedaddy|jp-relatedposts) /', $class )
	) {
		return '';
	}

	switch ( $tag ) {
		case 'h1':
		case 'h2':
		case 'h3':
		case 'h4':
		case 'h5':
		case 'h6':
			$text = imob_md_inline( $node );
			return '' === $text ? '' : "\n\n" . str_repeat( '#', (int) $tag[1] ) . ' ' . $text . "\n\n";

		case 'strong':
		case 'b':
		case 'em':
		case 'i':
			$text = imob_md_inline( $node );
			$mark = in_array( $tag, array( 'strong', 'b' ), true ) ? '**' : '*';
			return '' === $text ? '' : preg_replace( '/^(\s*).*?(\s*)$/us', '$1' . $mark . addcslashes( $text, '\\$' ) . $mark . '$2', $node->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName

		case 'a':
			$text = imob_md_inline( $node );
			$href = trim( $node->getAttribute( 'href' ) );
			if ( '' === $text ) {
				$text = trim( $node->getAttribute( 'aria-label' ) );
			}
			if ( '' === $text || '' === $href || '#' === $href[0] || 0 === stripos( $href, 'javascript:' ) ) {
				return $text;
			}
			// Cartões inteiros dentro de um link têm títulos: no Markdown viram uma linha só.
			$text = trim( preg_replace( '/(^|\s)#{1,6}\s+/u', '$1', $text ) );
			$link = '[' . $text . '](' . str_replace( array( ' ', ')' ), array( '%20', '%29' ), $href ) . ')';
			// Botões lado a lado não têm espaço entre si no HTML.
			$next = $node->nextSibling; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
			return $next instanceof DOMElement && 'a' === $next->nodeName ? $link . ' ' : $link; // phpcs:ignore WordPress.NamingConventions.ValidVariableName

		case 'img':
			$alt = trim( $node->getAttribute( 'alt' ) );
			$src = $node->getAttribute( 'data-src' ) ? $node->getAttribute( 'data-src' ) : $node->getAttribute( 'src' );
			return '' === $alt || 0 === strpos( $src, 'data:' ) ? '' : '![' . imob_md_link_text( $alt ) . '](' . str_replace( ' ', '%20', $src ) . ')';

		case 'br':
			return "\n";

		case 'hr':
			return "\n\n---\n\n";

		case 'pre':
			return "\n\n```\n" . trim( $node->textContent ) . "\n```\n\n"; // phpcs:ignore WordPress.NamingConventions.ValidVariableName

		case 'code':
			return '`' . $node->textContent . '`'; // phpcs:ignore WordPress.NamingConventions.ValidVariableName

		case 'blockquote':
			return "\n\n> " . str_replace( "\n", "\n> ", trim( preg_replace( "/\n{3,}/", "\n\n", imob_md_children( $node ) ) ) ) . "\n\n";

		case 'ul':
		case 'ol':
			$out = '';
			$i   = 1;
			foreach ( $node->childNodes as $li ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName
				if ( ! $li instanceof DOMElement ) {
					continue;
				}
				$text = trim( preg_replace( "/\n\s*\n/", "\n", imob_md_children( $li ) ) );
				if ( '' !== $text ) {
					$out .= "\n" . ( 'ol' === $tag ? ( $i++ ) . '. ' : '- ' ) . str_replace( "\n", "\n  ", $text );
				}
			}
			return "\n" . $out . "\n\n";

		case 'table':
			$rows = array();
			foreach ( $node->getElementsByTagName( 'tr' ) as $tr ) {
				$cells = array();
				foreach ( $tr->childNodes as $cell ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName
					if ( $cell instanceof DOMElement ) {
						$cells[] = str_replace( '|', '\|', imob_md_inline( $cell ) );
					}
				}
				if ( $cells ) {
					$rows[] = '| ' . implode( ' | ', $cells ) . ' |';
					if ( 1 === count( $rows ) ) {
						$rows[] = '|' . str_repeat( ' --- |', count( $cells ) );
					}
				}
			}
			return "\n\n" . implode( "\n", $rows ) . "\n\n";

		case 'p':
		case 'div':
		case 'section':
		case 'article':
		case 'header':
		case 'footer':
		case 'main':
		case 'aside':
		case 'figure':
		case 'figcaption':
		case 'details':
		case 'summary':
		case 'dl':
		case 'dt':
		case 'dd':
		case 'address':
			$text = trim( imob_md_children( $node ) );
			return '' === $text ? '' : "\n\n" . $text . "\n\n";
	}

	return imob_md_children( $node );
}
