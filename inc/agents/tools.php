<?php
/**
 * Ferramentas de leitura para agentes de IA.
 *
 * Um único registro (imob_agents_tools) alimenta a API REST (/wp-json/imob-agentes/v1/...),
 * o /openapi.json, o servidor MCP (/mcp) e as ferramentas WebMCP do navegador.
 * Todas são somente leitura e só devolvem o que já é público no site.
 *
 * @package ImobiliariaTema
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const IMOB_AGENTS_REST_NS = 'imob-agentes/v1';

/**
 * Tipos de conteúdo que os agentes podem ler.
 *
 * @return string[]
 */
function imob_agents_post_types() {
	return array( 'page', 'post', 'imovel', 'empreendimento', 'construtora' );
}

/**
 * Caminho da requisição atual relativo à home, com barra inicial e sem query string.
 *
 * @return string
 */
function imob_agents_request_path() {
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$path = strtok( $uri, '?' );
	$base = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
	if ( '' !== $base && 0 === strpos( (string) $path, $base . '/' ) ) {
		$path = substr( $path, strlen( $base ) );
	}
	return '/' . ltrim( (string) $path, '/' );
}

/**
 * Converte "460.000,00", "95,8", "75.98" ou "179900" em número.
 *
 * @param mixed $value Valor salvo no campo.
 * @return float
 */
function imob_agents_number( $value ) {
	$value = preg_replace( '/[^\d.,]/', '', (string) $value );
	if ( false !== strpos( $value, ',' ) ) {
		$value = str_replace( ',', '.', str_replace( '.', '', $value ) );
	} elseif ( preg_match( '/^\d{1,3}(\.\d{3})+$/', $value ) ) {
		$value = str_replace( '.', '', $value );
	}
	return (float) $value;
}

/**
 * Dados de um imóvel para agentes (campos vazios ficam de fora).
 *
 * @param WP_Post|int $post Imóvel.
 * @return array
 */
function imob_agents_property_data( $post ) {
	$post = get_post( $post );
	$id   = $post->ID;
	$num  = static function ( $key ) use ( $id ) {
		$n = imob_agents_number( get_post_meta( $id, $key, true ) );
		return floor( $n ) === $n ? (int) $n : $n;
	};
	$names = static function ( $tax ) use ( $id ) {
		$terms = get_the_terms( $id, $tax );
		return $terms && ! is_wp_error( $terms ) ? array_values( wp_list_pluck( $terms, 'name' ) ) : array();
	};

	$emp    = imob_get_imovel_empreendimento( $id );
	$const  = imob_get_imovel_construtora( $id );
	$imagem = get_the_post_thumbnail_url( $id, 'large' );

	$data = array(
		'id'                => $id,
		'codigo'            => (string) ( get_post_meta( $id, '_imob_ref', true ) ?: $id ),
		'titulo'            => html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ),
		'url'               => get_permalink( $id ),
		'situacao'          => implode( ', ', $names( 'status_imovel' ) ),
		'tipos'             => $names( 'tipo_imovel' ),
		'bairro'            => imob_get_localidade_name( $id ),
		'endereco'          => (string) get_post_meta( $id, '_imob_endereco', true ),
		'preco_venda'       => $num( '_imob_preco_venda' ),
		'preco_aluguel'     => $num( '_imob_preco_aluguel' ),
		'condominio'        => $num( '_imob_condominio' ),
		'iptu'              => $num( '_imob_iptu' ),
		'quartos'           => $num( '_imob_quartos' ),
		'suites'            => $num( '_imob_suites' ),
		'banheiros'         => $num( '_imob_banheiros' ),
		'vagas'             => $num( '_imob_vagas' ),
		'area_privativa_m2' => $num( '_imob_area_privativa' ),
		'area_total_m2'     => $num( '_imob_area_total' ),
		'empreendimento'    => $emp ? (string) $emp['nome'] : '',
		'construtora'       => $const ? (string) $const['nome'] : '',
		'imagem'            => $imagem ? $imagem : '',
		'atualizado_em'     => get_the_modified_date( 'Y-m-d', $id ),
	);

	return array_filter(
		$data,
		static function ( $v ) {
			return ! empty( $v );
		}
	);
}

/**
 * Encontra termos de uma taxonomia pelo nome ou slug informado por um agente ("Catolé", "casas").
 *
 * @param string $taxonomy Taxonomia.
 * @param string $value    Texto informado.
 * @return int[] IDs dos termos.
 */
function imob_agents_find_terms( $taxonomy, $value ) {
	$slug = sanitize_title( $value );
	foreach ( array_unique( array( $slug, preg_replace( '/s$/', '', $slug ) ) ) as $candidate ) {
		$term = $candidate ? get_term_by( 'slug', $candidate, $taxonomy ) : false;
		if ( $term ) {
			return array( (int) $term->term_id );
		}
	}
	$ids = get_terms(
		array(
			'taxonomy'   => $taxonomy,
			'name__like' => $value,
			'hide_empty' => true,
			'fields'     => 'ids',
		)
	);
	return is_wp_error( $ids ) ? array() : array_map( 'intval', $ids );
}

/**
 * Nomes dos termos em uso, para orientar o agente quando o filtro não existe.
 *
 * @param string $taxonomy Taxonomia.
 * @return string
 */
function imob_agents_term_names( $taxonomy ) {
	$names = get_terms(
		array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => true,
			'fields'     => 'names',
			'orderby'    => 'count',
			'order'      => 'DESC',
			'number'     => 40,
		)
	);
	return is_wp_error( $names ) ? '' : implode( ', ', $names );
}

/**
 * Ferramenta: busca de imóveis.
 *
 * @param array $args Filtros.
 * @return array|WP_Error
 */
function imob_agents_search_properties( $args ) {
	$per_page = min( 20, max( 1, (int) ( $args['por_pagina'] ?? 10 ) ) );
	$query    = array(
		'post_type'           => 'imovel',
		'post_status'         => 'publish',
		'has_password'        => false,
		'posts_per_page'      => $per_page,
		'paged'               => max( 1, (int) ( $args['pagina'] ?? 1 ) ),
		'ignore_sticky_posts' => true,
		'tax_query'           => array( 'relation' => 'AND' ), // phpcs:ignore WordPress.DB.SlowDBQuery
		'meta_query'          => array( 'relation' => 'AND' ), // phpcs:ignore WordPress.DB.SlowDBQuery
	);

	if ( ! empty( $args['termo'] ) ) {
		$query['imob_termo'] = mb_substr( sanitize_text_field( $args['termo'] ), 0, 100 );
	}

	foreach ( array( 'tipo' => 'tipo_imovel', 'bairro' => 'localidade' ) as $arg => $taxonomy ) {
		if ( empty( $args[ $arg ] ) ) {
			continue;
		}
		$ids = imob_agents_find_terms( $taxonomy, sanitize_text_field( $args[ $arg ] ) );
		if ( ! $ids ) {
			return new WP_Error(
				'imob_filtro_desconhecido',
				sprintf( 'Nenhum resultado para %1$s "%2$s". Valores em uso: %3$s.', $arg, sanitize_text_field( $args[ $arg ] ), imob_agents_term_names( $taxonomy ) ),
				array( 'status' => 400 )
			);
		}
		$query['tax_query'][] = array(
			'taxonomy' => $taxonomy,
			'field'    => 'term_id',
			'terms'    => $ids,
		);
	}

	if ( empty( $args['incluir_indisponiveis'] ) ) {
		$query['tax_query'][] = array(
			'taxonomy' => 'status_imovel',
			'field'    => 'slug',
			'terms'    => array( 'vendido', 'alugado' ),
			'operator' => 'NOT IN',
		);
	}

	$finalidade = $args['finalidade'] ?? '';
	$price_key  = 'aluguel' === $finalidade ? '_imob_preco_aluguel' : '_imob_preco_venda';

	if ( 'aluguel' === $finalidade ) {
		// Locação pode estar no status, no preço de aluguel ou só no título ("para alugar").
		global $wpdb;
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT p.ID FROM {$wpdb->posts} p
			WHERE p.post_type = 'imovel' AND p.post_status = 'publish' AND (
				p.post_title LIKE '%alug%' OR p.post_title LIKE '%loca__o%'
				OR EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_imob_preco_aluguel' AND m.meta_value + 0 > 0 )
				OR EXISTS ( SELECT 1 FROM {$wpdb->term_relationships} r
					INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = r.term_taxonomy_id AND tt.taxonomy = 'status_imovel'
					INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
					WHERE r.object_id = p.ID AND t.slug IN ( 'aluguel', 'para-alugar', 'locacao', 'alugar', 'alugado' ) )
			)"
		);
		$query['post__in'] = $ids ? array_map( 'intval', $ids ) : array( 0 );
	} elseif ( 'venda' === $finalidade ) {
		$query['tax_query'][] = array(
			'taxonomy' => 'status_imovel',
			'field'    => 'slug',
			'terms'    => array( 'aluguel', 'para-alugar', 'locacao', 'alugar', 'alugado' ),
			'operator' => 'NOT IN',
		);
	}

	foreach ( array( 'preco_min' => '>=', 'preco_max' => '<=' ) as $arg => $compare ) {
		if ( ! empty( $args[ $arg ] ) ) {
			$query['meta_query'][] = array(
				'key'     => $price_key,
				'value'   => (float) $args[ $arg ],
				'compare' => $compare,
				'type'    => 'DECIMAL(14,2)',
			);
		}
	}
	if ( ! empty( $args['preco_max'] ) ) {
		// Preço zero ou vazio significa "sob consulta": não entra em filtro de preço.
		$query['meta_query'][] = array(
			'key'     => $price_key,
			'value'   => 0,
			'compare' => '>',
			'type'    => 'DECIMAL(14,2)',
		);
	}
	if ( ! empty( $args['quartos_min'] ) ) {
		$query['meta_query'][] = array(
			'key'     => '_imob_quartos',
			'value'   => (int) $args['quartos_min'],
			'compare' => '>=',
			'type'    => 'NUMERIC',
		);
	}

	$ordem = $args['ordem'] ?? 'recentes';
	if ( 'menor_preco' === $ordem || 'maior_preco' === $ordem ) {
		$query['meta_query']['preco'] = array(
			'key'     => $price_key,
			'value'   => 0,
			'compare' => '>',
			'type'    => 'DECIMAL(14,2)',
		);
		$query['orderby'] = array( 'preco' => 'menor_preco' === $ordem ? 'ASC' : 'DESC' );
	}

	$result = new WP_Query( $query );

	return array(
		'total'   => (int) $result->found_posts,
		'pagina'  => (int) $query['paged'],
		'paginas' => (int) $result->max_num_pages,
		'imoveis' => array_map( 'imob_agents_property_data', $result->posts ),
	);
}

/**
 * Ferramenta: busca de artigos do blog.
 *
 * @param array $args Termo e limite.
 * @return array
 */
function imob_agents_search_articles( $args ) {
	$query = array(
		'post_type'           => 'post',
		'post_status'         => 'publish',
		'has_password'        => false,
		'posts_per_page'      => min( 20, max( 1, (int) ( $args['limite'] ?? 10 ) ) ),
		'ignore_sticky_posts' => true,
		'no_found_rows'       => true,
	);
	if ( ! empty( $args['termo'] ) ) {
		$query['s'] = mb_substr( sanitize_text_field( $args['termo'] ), 0, 100 );
	}
	$posts = get_posts( $query );

	return array(
		'artigos' => array_map(
			static function ( $p ) {
				return array(
					'titulo'       => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ),
					'url'          => get_permalink( $p ),
					'publicado_em' => get_the_date( 'Y-m-d', $p ),
					'resumo'       => imob_agents_summary( $p ),
				);
			},
			$posts
		),
	);
}

/**
 * Resumo curto de um conteúdo (descrição do Yoast, resumo ou início do texto).
 *
 * @param WP_Post $post Conteúdo.
 * @return string
 */
function imob_agents_summary( $post ) {
	$text = (string) get_post_meta( $post->ID, '_yoast_wpseo_metadesc', true );
	if ( '' === $text || false !== strpos( $text, '%%' ) ) {
		$text = $post->post_excerpt;
		// No Elementor, post_content é uma cópia solta que pode estar desatualizada.
		if ( '' === $text && 'builder' !== get_post_meta( $post->ID, '_elementor_edit_mode', true ) ) {
			$text = wp_trim_words( strip_shortcodes( $post->post_content ), 30 );
		}
	}
	return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ) ) );
}

/**
 * Ferramenta: lê uma página do site em Markdown.
 *
 * @param array $args URL ou código do imóvel.
 * @return array|WP_Error
 */
function imob_agents_read_page( $args ) {
	$not_found = new WP_Error( 'imob_nao_encontrado', 'Página não encontrada. Use search_properties ou search_articles para obter URLs válidas.', array( 'status' => 404 ) );
	$post_id   = 0;

	if ( ! empty( $args['codigo'] ) ) {
		$codigo = sanitize_text_field( $args['codigo'] );
		$ids    = get_posts(
			array(
				'post_type'      => 'imovel',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_imob_ref', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => $codigo, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		// Imóvel sem código cadastrado usa o próprio ID como código.
		$post_id = $ids ? (int) $ids[0] : ( ctype_digit( $codigo ) && 'imovel' === get_post_type( (int) $codigo ) ? (int) $codigo : 0 );
	} elseif ( ! empty( $args['url'] ) ) {
		$parts = wp_parse_url( trim( (string) $args['url'] ) );
		$strip = static function ( $host ) {
			return preg_replace( '/^www\./', '', strtolower( (string) $host ) );
		};
		if ( ! is_array( $parts ) || ( ! empty( $parts['host'] ) && $strip( $parts['host'] ) !== $strip( wp_parse_url( home_url(), PHP_URL_HOST ) ) ) ) {
			return new WP_Error( 'imob_url_externa', 'Só é possível ler páginas deste site.', array( 'status' => 400 ) );
		}
		$path = preg_replace( '/(^|\/)index\.md$|\.md$/', '/', $parts['path'] ?? '/' );
		if ( '' === trim( $path, '/' ) ) {
			$post_id = (int) get_option( 'page_on_front' );
		} else {
			$post_id = url_to_postid( home_url( trailingslashit( '/' . ltrim( $path, '/' ) ) ) );
		}
	} else {
		return new WP_Error( 'imob_parametro', 'Informe "url" ou "codigo".', array( 'status' => 400 ) );
	}

	$post = $post_id ? get_post( $post_id ) : null;
	if ( ! $post || ! imob_agents_is_readable( $post ) ) {
		return $not_found;
	}

	return array(
		'titulo'   => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
		'url'      => get_permalink( $post ),
		'markdown' => imob_md_post_document( $post ),
	);
}

/**
 * O conteúdo é público e pode ser lido por agentes?
 *
 * @param WP_Post $post Conteúdo.
 * @return bool
 */
function imob_agents_is_readable( $post ) {
	return 'publish' === $post->post_status
		&& '' === $post->post_password
		&& in_array( $post->post_type, imob_agents_post_types(), true );
}

/**
 * Ferramenta: dados de contato e atuação.
 *
 * @return array
 */
function imob_agents_business_info() {
	$b = imob_business_info();
	return array(
		'nome'          => $b['name'],
		'descricao'     => $b['description'],
		'registros'     => $b['credentials'],
		'telefone'      => $b['phone'],
		'whatsapp'      => $b['whatsapp_url'],
		'email'         => $b['email'],
		'endereco'      => $b['street'] . ', ' . $b['city'] . ' - ' . $b['region'] . ', ' . $b['postal_code'],
		'area_atendida' => 'Campina Grande e região, Paraíba, Brasil',
		'servicos'      => array_column( $b['services'], 'name' ),
		'perfis'        => $b['profiles'],
		'site'          => home_url( '/' ),
	);
}

/**
 * Registro das ferramentas.
 *
 * @return array
 */
function imob_agents_tools() {
	$str = array( 'type' => 'string' );
	$uri = array(
		'type'   => 'string',
		'format' => 'uri',
	);
	$num = array( 'type' => 'number' );
	$int = array( 'type' => 'integer' );
	$arr = array(
		'type'  => 'array',
		'items' => $str,
	);

	return array(
		'search_properties' => array(
			'title'       => 'Buscar imóveis',
			'description' => 'Busca imóveis à venda ou para alugar em Campina Grande (PB) e região, com preço em reais, bairro, quartos, área e link. Imóveis já vendidos ou alugados ficam de fora, salvo pedido. Use antes de responder sobre preço ou disponibilidade.',
			'route'       => '/imoveis',
			'callback'    => 'imob_agents_search_properties',
			'input'       => array(
				'termo'                 => $str + array( 'description' => 'Palavras livres: nome do condomínio, código, rua, característica.', 'maxLength' => 100 ),
				'tipo'                  => $str + array( 'description' => 'Tipo do imóvel. Ex.: apartamento, casa, casa em condomínio, terreno, flat, sala comercial, lançamento, MCMV.', 'maxLength' => 100 ),
				'bairro'                => $str + array( 'description' => 'Bairro, condomínio ou cidade. Ex.: Catolé, Itararé, Portal Sudoeste.', 'maxLength' => 100 ),
				'finalidade'            => $str + array( 'description' => 'Comprar (venda) ou alugar (aluguel).', 'enum' => array( 'venda', 'aluguel' ) ),
				'preco_min'             => $num + array( 'description' => 'Preço mínimo em reais.', 'minimum' => 0 ),
				'preco_max'             => $num + array( 'description' => 'Preço máximo em reais.', 'minimum' => 0 ),
				'quartos_min'           => $int + array( 'description' => 'Quantidade mínima de quartos.', 'minimum' => 0, 'maximum' => 20 ),
				'ordem'                 => $str + array( 'description' => 'Ordenação.', 'enum' => array( 'recentes', 'menor_preco', 'maior_preco' ), 'default' => 'recentes' ),
				'incluir_indisponiveis' => array( 'type' => 'boolean', 'description' => 'Inclui imóveis já vendidos ou alugados.', 'default' => false ),
				'pagina'                => $int + array( 'description' => 'Página de resultados.', 'minimum' => 1, 'maximum' => 1000, 'default' => 1 ),
				'por_pagina'            => $int + array( 'description' => 'Resultados por página.', 'minimum' => 1, 'maximum' => 20, 'default' => 10 ),
			),
			'output'      => array(
				'total'   => $int,
				'pagina'  => $int,
				'paginas' => $int,
				'imoveis' => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'id'                => $int,
							'codigo'            => $str,
							'titulo'            => $str,
							'url'               => $uri,
							'situacao'          => $str,
							'tipos'             => $arr,
							'bairro'            => $str,
							'endereco'          => $str,
							'preco_venda'       => $num + array( 'description' => 'Em reais. Ausente: sob consulta.' ),
							'preco_aluguel'     => $num + array( 'description' => 'Em reais por mês.' ),
							'condominio'        => $num,
							'iptu'              => $num,
							'quartos'           => $num,
							'suites'            => $num,
							'banheiros'         => $num,
							'vagas'             => $num,
							'area_privativa_m2' => $num,
							'area_total_m2'     => $num,
							'empreendimento'    => $str,
							'construtora'       => $str,
							'imagem'            => $uri,
							'atualizado_em'     => $str,
						),
					),
				),
			),
		),
		'read_page'         => array(
			'title'       => 'Ler página ou imóvel',
			'description' => 'Devolve o conteúdo completo de uma página, artigo, imóvel, empreendimento ou construtora deste site em Markdown. Informe a URL ou o código do imóvel.',
			'route'       => '/pagina',
			'callback'    => 'imob_agents_read_page',
			'input'       => array(
				'url'    => $str + array( 'description' => 'URL de uma página deste site.', 'maxLength' => 500 ),
				'codigo' => $str + array( 'description' => 'Código de referência do imóvel.', 'maxLength' => 50 ),
			),
			'output'      => array(
				'titulo'   => $str,
				'url'      => $uri,
				'markdown' => $str,
			),
		),
		'search_articles'   => array(
			'title'       => 'Buscar artigos',
			'description' => 'Busca artigos do blog sobre financiamento, Minha Casa Minha Vida, juros, documentação e mercado imobiliário de Campina Grande.',
			'route'       => '/artigos',
			'callback'    => 'imob_agents_search_articles',
			'input'       => array(
				'termo'  => $str + array( 'description' => 'Assunto. Vazio: artigos mais recentes.', 'maxLength' => 100 ),
				'limite' => $int + array( 'description' => 'Quantidade de artigos.', 'minimum' => 1, 'maximum' => 20, 'default' => 10 ),
			),
			'output'      => array(
				'artigos' => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'titulo'       => $str,
							'url'          => $uri,
							'publicado_em' => $str,
							'resumo'       => $str,
						),
					),
				),
			),
		),
		'get_business_info' => array(
			'title'       => 'Contato do corretor',
			'description' => 'Devolve nome, registro profissional, WhatsApp, e-mail, endereço, serviços e perfis oficiais do corretor Vinicius Matias. Use para orientar visita, proposta, avaliação ou dúvida sobre um imóvel.',
			'route'       => '/contato',
			'callback'    => 'imob_agents_business_info',
			'input'       => array(),
			'output'      => array(
				'nome'          => $str,
				'descricao'     => $str,
				'registros'     => $arr,
				'telefone'      => $str,
				'whatsapp'      => $uri,
				'email'         => $str,
				'endereco'      => $str,
				'area_atendida' => $str,
				'servicos'      => $arr,
				'perfis'        => $arr,
				'site'          => $uri,
			),
		),
	);
}

/**
 * JSON Schema de entrada de uma ferramenta.
 *
 * @param array $tool Ferramenta.
 * @return array
 */
function imob_agents_input_schema( $tool ) {
	return array(
		'type'                 => 'object',
		'properties'           => $tool['input'] ? $tool['input'] : new stdClass(),
		'additionalProperties' => false,
	);
}

/**
 * Valida os argumentos e executa uma ferramenta.
 *
 * @param string $name Nome da ferramenta.
 * @param array  $args Argumentos.
 * @return array|WP_Error
 */
function imob_agents_run_tool( $name, $args ) {
	$tool   = imob_agents_tools()[ $name ];
	$schema = array(
		'type'                 => 'object',
		'properties'           => $tool['input'],
		'additionalProperties' => false,
	);
	$valid  = rest_validate_value_from_schema( $args, $schema, 'arguments' );
	if ( is_wp_error( $valid ) ) {
		return $valid;
	}
	return call_user_func( $tool['callback'], rest_sanitize_value_from_schema( $args, $schema, 'arguments' ) );
}

/**
 * API REST pública (somente leitura).
 */
function imob_agents_register_rest() {
	foreach ( imob_agents_tools() as $tool ) {
		register_rest_route(
			IMOB_AGENTS_REST_NS,
			$tool['route'],
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'args'                => $tool['input'],
				'callback'            => static function ( WP_REST_Request $request ) use ( $tool ) {
					$result = call_user_func( $tool['callback'], array_intersect_key( $request->get_params(), $tool['input'] ) );
					if ( is_wp_error( $result ) ) {
						return $result;
					}
					$response = rest_ensure_response( $result );
					$response->header( 'X-Robots-Tag', 'noindex' );
					return $response;
				},
			)
		);
	}
}
add_action( 'rest_api_init', 'imob_agents_register_rest' );
