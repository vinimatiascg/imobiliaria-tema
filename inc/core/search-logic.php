<?php
/**
 * Advanced Search Logic
 */

function imob_advanced_search_query( $query ) {
	if ( ! is_admin() && $query->is_main_query() ) {
		$is_imovel_search = is_post_type_archive( 'imovel' ) 
			|| ( $query->is_search() && ( $query->get( 'post_type' ) === 'imovel' || ( isset( $_GET['post_type'] ) && $_GET['post_type'] === 'imovel' ) ) );

		if ( $is_imovel_search ) {
			if ( $query->is_search() ) {
				$query->set( 'post_type', 'imovel' );
			}

			// Busca por termo (campo "termo" dos filtros ou "s" dos widgets de busca).
			// A busca nativa do WP olha só título/conteúdo; aqui ela é trocada pela
			// busca ampliada (código, endereço, bairro, tipo, características).
			$termo = imob_get_search_term();
			if ( '' !== $termo ) {
				$query->set( 's', '' );
				$query->set( 'imob_termo', $termo );
			}

			$tax_query = (array) $query->get( 'tax_query' );

			// Handle Tipo de Imóvel
			if ( isset( $_GET['tipo'] ) && ! empty( $_GET['tipo'] ) ) {
				$tax_query[] = array(
					'taxonomy' => 'tipo_imovel',
					'field'    => 'slug',
					'terms'    => sanitize_text_field( $_GET['tipo'] ),
				);
			}

			// Handle Estágio da Obra
			if ( isset( $_GET['estagio'] ) && ! empty( $_GET['estagio'] ) && 'todos' !== $_GET['estagio'] ) {
				$tax_query[] = array(
					'taxonomy' => 'estagio_obra',
					'field'    => 'slug',
					'terms'    => sanitize_text_field( $_GET['estagio'] ),
				);
			}

			// Handle Localidade
			$loc_slug = '';
			if ( ! empty( $_GET['localidade'] ) ) {
				$loc_slug = sanitize_text_field( $_GET['localidade'] );
			} elseif ( ! empty( $_GET['bairro'] ) ) {
				$loc_slug = sanitize_text_field( $_GET['bairro'] );
			} elseif ( ! empty( $_GET['cidade'] ) ) {
				$loc_slug = sanitize_text_field( $_GET['cidade'] );
			}

			if ( ! empty( $loc_slug ) ) {
				$tax_query[] = array(
					'taxonomy' => 'localidade',
					'field'    => 'slug',
					'terms'    => $loc_slug,
				);
			}

			// Handle Finalidade / Modalidade (Venda ou Aluguel)
			if ( isset( $_GET['finalidade'] ) && ! empty( $_GET['finalidade'] ) ) {
				$fin_val = strtolower( sanitize_text_field( $_GET['finalidade'] ) );
				if ( in_array( $fin_val, array( 'venda', 'aluguel' ), true ) ) {
					$tax_name = taxonomy_exists( 'finalidade' ) ? 'finalidade' : 'status_imovel';
					$tax_terms = ( 'venda' === $fin_val )
						? array( 'a-venda', 'para-vender', 'venda', 'para-venda', 'vender', 'disponivel' )
						: array( 'aluguel', 'para-alugar', 'locacao', 'alugar', 'alugado' );
					
					// Verifica se existe algum termo cadastrado
					$existing_term = false;
					foreach ( $tax_terms as $tt ) {
						if ( term_exists( $tt, $tax_name ) ) {
							$existing_term = $tt;
							break;
						}
					}

					if ( $existing_term ) {
						$tax_query[] = array(
							'taxonomy' => $tax_name,
							'field'    => 'slug',
							'terms'    => $tax_terms,
						);
					} else {
						// Fallback por meta campo de preço de venda / aluguel
						$meta_query = (array) $query->get( 'meta_query' );
						$price_key = ( 'venda' === $fin_val ) ? '_imob_preco_venda' : '_imob_preco_aluguel';
						$meta_query[] = array(
							'key'     => $price_key,
							'value'   => 0,
							'compare' => '>',
							'type'    => 'NUMERIC',
						);
						$query->set( 'meta_query', $meta_query );
					}
				}
			}

			if ( ! empty( $tax_query ) ) {
				if ( count( $tax_query ) > 1 && ! isset( $tax_query['relation'] ) ) {
					$tax_query['relation'] = 'AND';
				}
				$query->set( 'tax_query', $tax_query );
			}
		}
	}
}
add_action( 'pre_get_posts', 'imob_advanced_search_query' );

/**
 * Termo digitado na busca de imóveis (parâmetro "termo" ou, por compatibilidade, "s").
 *
 * @return string
 */
function imob_get_search_term() {
	$raw = '';
	if ( isset( $_GET['termo'] ) && '' !== $_GET['termo'] ) {
		$raw = $_GET['termo'];
	} elseif ( isset( $_GET['s'] ) && '' !== $_GET['s'] ) {
		$raw = $_GET['s'];
	}
	if ( ! is_string( $raw ) ) {
		return '';
	}
	$termo = trim( sanitize_text_field( wp_unslash( $raw ) ) );
	return function_exists( 'mb_substr' ) ? mb_substr( $termo, 0, 100 ) : substr( $termo, 0, 100 );
}

/**
 * Busca ampliada de imóveis pela query var "imob_termo".
 *
 * Cada palavra do termo precisa aparecer em algum destes lugares: título, conteúdo,
 * resumo, código de referência, endereço ou nome de localidade, tipo e característica.
 * Funciona na query principal (arquivo/busca) e em WP_Query próprias (template-imoveis.php)
 * que passem 'imob_termo' => '...'.
 *
 * @param array    $clauses Cláusulas SQL.
 * @param WP_Query $query   Query.
 * @return array
 */
function imob_termo_posts_clauses( $clauses, $query ) {
	$termo = (string) $query->get( 'imob_termo' );
	if ( '' === $termo ) {
		return $clauses;
	}

	global $wpdb;

	$words = preg_split( '/\s+/u', $termo, -1, PREG_SPLIT_NO_EMPTY );
	$words = array_slice( array_unique( $words ), 0, 8 );

	foreach ( $words as $word ) {
		$like = '%' . $wpdb->esc_like( $word ) . '%';

		$clauses['where'] .= $wpdb->prepare(
			" AND (
				{$wpdb->posts}.post_title LIKE %s
				OR {$wpdb->posts}.post_content LIKE %s
				OR {$wpdb->posts}.post_excerpt LIKE %s
				OR EXISTS (
					SELECT 1 FROM {$wpdb->postmeta} imob_pm
					WHERE imob_pm.post_id = {$wpdb->posts}.ID
					AND imob_pm.meta_key IN ( '_imob_ref', '_imob_endereco' )
					AND imob_pm.meta_value LIKE %s
				)
				OR EXISTS (
					SELECT 1 FROM {$wpdb->term_relationships} imob_tr
					INNER JOIN {$wpdb->term_taxonomy} imob_tt ON imob_tt.term_taxonomy_id = imob_tr.term_taxonomy_id
					INNER JOIN {$wpdb->terms} imob_t ON imob_t.term_id = imob_tt.term_id
					WHERE imob_tr.object_id = {$wpdb->posts}.ID
					AND imob_tt.taxonomy IN ( 'localidade', 'tipo_imovel', 'caracteristica' )
					AND imob_t.name LIKE %s
				)
			)",
			$like,
			$like,
			$like,
			$like,
			$like
		);
	}

	return $clauses;
}
add_filter( 'posts_clauses', 'imob_termo_posts_clauses', 10, 2 );

/**
 * Páginas gerais de listagem montadas pelo tema (template-imoveis.php), pelo slug.
 *
 * Páginas específicas (por tipo, bairro ou condomínio) não entram aqui: são montadas no
 * Elementor com o widget Grid de Imóveis, que tem busca, filtros e paginação próprios.
 *
 * @param string $post_slug Slug da página atual
 * @return array
 */
function imob_get_page_default_property_filters( $post_slug ) {
	$map = array(
		'imoveis'                => array(),
		'todos-os-imoveis'       => array(),
		'resultados-da-pesquisa' => array(),
		'imoveis-em-destaque'    => array(),
	);

	return isset( $map[ $post_slug ] ) ? $map[ $post_slug ] : null;
}

/**
 * Configurações do widget Grid de Imóveis de uma página montada no Elementor.
 *
 * @param int $post_id Página.
 * @return array|null Nulo quando a página não usa o widget.
 */
function imob_page_grid_settings( $post_id ) {
	static $cache = array();
	if ( array_key_exists( $post_id, $cache ) ) {
		return $cache[ $post_id ];
	}
	$cache[ $post_id ] = null;
	if ( 'builder' !== get_post_meta( $post_id, '_elementor_edit_mode', true ) ) {
		return null;
	}
	$data = get_post_meta( $post_id, '_elementor_data', true );
	if ( is_string( $data ) && false !== strpos( $data, 'imob_imovel_grid' ) ) {
		$stack = (array) json_decode( $data, true );
		while ( $stack ) {
			$element = array_shift( $stack );
			if ( 'imob_imovel_grid' === ( $element['widgetType'] ?? '' ) ) {
				$cache[ $post_id ] = (array) ( $element['settings'] ?? array() );
				break;
			}
			$stack = array_merge( (array) ( $element['elements'] ?? array() ), $stack );
		}
	}
	return $cache[ $post_id ];
}

/**
 * Seleção atual da listagem: o que o visitante escolheu ou, na falta, o padrão da página.
 *
 * @param array $defaults Padrão (tipo, localidade, finalidade, estagio).
 * @return array
 */
function imob_listing_selection( $defaults = array() ) {
	$sel = array( 'termo' => imob_get_search_term() );
	foreach ( array( 'tipo', 'localidade', 'finalidade', 'estagio' ) as $key ) {
		$raw = $_GET[ $key ] ?? ( 'localidade' === $key ? ( $_GET['bairro'] ?? null ) : null ); // phpcs:ignore WordPress.Security.NonceVerification
		$sel[ $key ] = is_string( $raw ) ? sanitize_text_field( wp_unslash( $raw ) ) : (string) ( $defaults[ $key ] ?? '' );
	}
	return $sel;
}

/**
 * O visitante aplicou algum filtro?
 *
 * @return bool
 */
function imob_listing_has_filter() {
	return '' !== implode( '', imob_listing_selection() );
}

/**
 * Página atual da listagem.
 *
 * @return int
 */
function imob_listing_paged() {
	return max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
}

/**
 * Argumentos de WP_Query para uma seleção.
 *
 * @param array $sel              Seleção (termo, tipo, localidade, finalidade, estagio).
 * @param bool  $ocultar_vendidos Exclui imóveis com status Vendido.
 * @return array
 */
function imob_listing_query_args( $sel, $ocultar_vendidos = false ) {
	$args = array(
		'post_type'   => 'imovel',
		'post_status' => 'publish',
	);
	if ( ! empty( $sel['termo'] ) ) {
		$args['imob_termo'] = $sel['termo'];
	}

	$tax_query = array();
	if ( ! empty( $sel['tipo'] ) ) {
		$grupos      = array(
			'comercial'   => array( 'comercial', 'sala-comercial', 'loja', 'predio-comercial', 'terreno-comercial' ),
			'terreno'     => array( 'terreno', 'lote-em-condominio', 'terreno-comercial' ),
			'apartamento' => array( 'apartamento', 'apartamentos-de-2-quartos', 'apartamento-de-2-quartos-com-suite', 'apartamento-de-3-quartos', 'apartamento-de-3-quartos-com-suite', 'flat', 'studio' ),
		);
		$tax_query[] = array(
			'taxonomy' => 'tipo_imovel',
			'field'    => 'slug',
			'terms'    => $grupos[ $sel['tipo'] ] ?? array( $sel['tipo'] ),
		);
	}
	foreach ( array( 'localidade' => 'localidade', 'estagio' => 'estagio_obra' ) as $key => $taxonomy ) {
		if ( ! empty( $sel[ $key ] ) ) {
			$tax_query[] = array(
				'taxonomy' => $taxonomy,
				'field'    => 'slug',
				'terms'    => $sel[ $key ],
			);
		}
	}

	if ( ! empty( $sel['finalidade'] ) ) {
		$venda    = 'venda' === strtolower( $sel['finalidade'] );
		$taxonomy = taxonomy_exists( 'finalidade' ) ? 'finalidade' : 'status_imovel';
		$terms    = $venda
			? array( 'a-venda', 'para-vender', 'venda', 'para-venda', 'vender', 'disponivel' )
			: array( 'aluguel', 'para-alugar', 'locacao', 'alugar', 'alugado' );
		$existe   = false;
		foreach ( $terms as $term ) {
			if ( term_exists( $term, $taxonomy ) ) {
				$existe = true;
				break;
			}
		}
		if ( $existe ) {
			$tax_query[] = array(
				'taxonomy' => $taxonomy,
				'field'    => 'slug',
				'terms'    => $terms,
			);
		} else {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'key'     => $venda ? '_imob_preco_venda' : '_imob_preco_aluguel',
					'value'   => 0,
					'compare' => '>',
					'type'    => 'NUMERIC',
				),
			);
		}
	}

	if ( $ocultar_vendidos ) {
		$tax_query[] = array(
			'taxonomy' => 'status_imovel',
			'field'    => 'slug',
			'terms'    => 'vendido',
			'operator' => 'NOT IN',
		);
	}

	if ( $tax_query ) {
		$tax_query['relation'] = 'AND';
		$args['tax_query']     = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery
	}
	return $args;
}

/**
 * Total de imóveis encontrados e paginação, iguais em todas as listagens.
 */
function imob_listing_total( $query, $has_filter ) {
	$total = (int) $query->found_posts;
	echo '<div style="color: var(--text-light); font-size: 0.95rem; font-weight: 500; margin-bottom: 25px;">';
	/* translators: %s: quantidade. */
	printf( _n( 'Encontrado <strong>%s imóvel</strong>', 'Encontrados <strong>%s imóveis</strong>', $total, 'imobiliaria-tema' ), esc_html( number_format_i18n( $total ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput
	if ( $has_filter ) {
		echo ' <span style="color: var(--accent-color); font-weight: 600;">(com filtros aplicados)</span>';
	}
	echo '</div>';
}

/**
 * Paginação de uma listagem, preservando os filtros da URL.
 *
 * @param WP_Query $query Consulta.
 * @param int      $paged Página atual.
 */
function imob_listing_pagination( $query, $paged ) {
	$big   = 999999999;
	$links = paginate_links(
		array(
			'base'      => str_replace( $big, '%#%', esc_url( get_pagenum_link( $big ) ) ),
			'format'    => '?paged=%#%',
			'current'   => $paged,
			'total'     => $query->max_num_pages,
			'prev_text' => '<span class="material-symbols-outlined" style="vertical-align: middle;">chevron_left</span>',
			'next_text' => '<span class="material-symbols-outlined" style="vertical-align: middle;">chevron_right</span>',
			'type'      => 'list',
		)
	);
	if ( $links ) {
		echo '<div class="imob-pagination" style="margin-top: 50px; display: flex; justify-content: center; gap: 8px;">' . $links . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}

/**
 * Use archive-imovel.php / template-imoveis.php / template-blog.php for search and listing pages
 * Executa com prioridade 99 para prevalecer sobre templates legados do Elementor / RealHomes
 */
function imob_search_template_include( $template ) {
	if ( is_admin() ) {
		return $template;
	}

	// Busca de imóveis
	if ( is_search() && ( get_query_var( 'post_type' ) === 'imovel' || ( isset( $_GET['post_type'] ) && $_GET['post_type'] === 'imovel' ) ) ) {
		$archive_template = locate_template( array( 'archive-imovel.php' ) );
		if ( $archive_template ) {
			return $archive_template;
		}
	}

	// Páginas de Blog e Listagens de Imóveis
	if ( is_page() ) {
		$queried_obj = get_queried_object();
		if ( $queried_obj && ! empty( $queried_obj->post_name ) ) {
			$slug = $queried_obj->post_name;

			// Página Nosso Blog
			if ( 'nosso-blog' === $slug ) {
				$blog_tpl = locate_template( array( 'template-blog.php' ) );
				if ( $blog_tpl ) {
					return $blog_tpl;
				}
			}

			// Página montada no Elementor com o widget Grid de Imóveis: o tema não interfere.
			if ( null !== imob_page_grid_settings( $queried_obj->ID ) ) {
				return $template;
			}

			// Páginas de listagem de imóveis por slug ou template legado do RealHomes
			$page_tpl_meta = get_post_meta( $queried_obj->ID, '_wp_page_template', true );
			$is_legacy_prop_tpl = ! empty( $page_tpl_meta ) && (
				strpos( $page_tpl_meta, 'templates/properties' ) === 0 ||
				'template-imoveis.php' === $page_tpl_meta
			);

			if ( null !== imob_get_page_default_property_filters( $slug ) || $is_legacy_prop_tpl ) {
				$imoveis_tpl = locate_template( array( 'template-imoveis.php' ) );
				if ( $imoveis_tpl ) {
					return $imoveis_tpl;
				}
			}
		}
	}

	return $template;
}
add_filter( 'template_include', 'imob_search_template_include', 99 );
