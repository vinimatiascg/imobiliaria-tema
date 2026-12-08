<?php
/**
 * SEO, GEO (Generative Engine Optimization) & Google News:
 * - Schema.org JSON-LD (@graph completo: RealEstateAgent, WebSite, RealEstateListing,
 *   ApartmentComplex, HomeAndConstructionBusiness, NewsArticle, CollectionPage, BreadcrumbList)
 * - Google News XML Sitemap (/sitemap-news.xml)
 * - Endpoint /llms.txt para Motores de Busca Generativos (ChatGPT, Perplexity, Gemini, Claude)
 * - Otimização de robots.txt para Google News e AI Crawlers
 *
 * @package ImobiliariaTema
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 1. Registra rotas amigáveis para /sitemap-news.xml, /llms.txt e /llms-full.txt
 */
function imob_register_seo_geo_endpoints() {
	add_rewrite_rule( '^sitemap-news\.xml$', 'index.php?imob_sitemap=news', 'top' );
	add_rewrite_rule( '^llms\.txt$', 'index.php?imob_llms=1', 'top' );
	add_rewrite_rule( '^llms-full\.txt$', 'index.php?imob_llms=1', 'top' );
}
add_action( 'init', 'imob_register_seo_geo_endpoints', 5 );

function imob_register_seo_geo_query_vars( $vars ) {
	$vars[] = 'imob_sitemap';
	$vars[] = 'imob_llms';
	return $vars;
}
add_filter( 'query_vars', 'imob_register_seo_geo_query_vars' );

/**
 * Intercepta requisições para /sitemap-news.xml, /llms.txt e /llms-full.txt
 */
function imob_handle_seo_geo_virtual_files() {
	$req_uri = isset( $_SERVER['REQUEST_URI'] ) ? strtok( wp_unslash( $_SERVER['REQUEST_URI'] ), '?' ) : '';
	$is_news = ( get_query_var( 'imob_sitemap' ) === 'news' ) || ( isset( $_GET['imob_sitemap'] ) && 'news' === $_GET['imob_sitemap'] ) || ( '/sitemap-news.xml' === $req_uri );
	$is_llms = ( get_query_var( 'imob_llms' ) === '1' ) || isset( $_GET['imob_llms'] ) || in_array( $req_uri, array( '/llms.txt', '/llms-full.txt' ), true );

	if ( $is_news ) {
		imob_render_google_news_sitemap();
		exit;
	}

	if ( $is_llms ) {
		imob_render_llms_txt();
		exit;
	}
}
add_action( 'template_redirect', 'imob_handle_seo_geo_virtual_files', 1 );

/**
 * Dados oficiais do corretor, usados no JSON-LD, no llms.txt e nas respostas para agentes de IA.
 * Contatos e redes vêm de Opções do Tema, com os dados do site como reserva.
 *
 * @return array
 */
function imob_business_info() {
	$digits = preg_replace( '/\D/', '', (string) ( get_option( 'imob_contact_whatsapp' ) ?: get_option( 'imob_contact_phone' ) ?: '83999267089' ) );
	if ( 10 === strlen( $digits ) || 11 === strlen( $digits ) ) {
		$digits = '55' . $digits;
	}

	$profiles = array_merge(
		array(
			get_option( 'imob_social_instagram' ) ?: 'https://www.instagram.com/viniciusmatiascorretor',
			get_option( 'imob_social_facebook' ) ?: 'https://www.facebook.com/viniciusmatiascorretor',
		),
		preg_split( '/\s+/', (string) get_option( 'imob_social_profiles' ), -1, PREG_SPLIT_NO_EMPTY )
	);

	$page = static function ( $slug ) {
		$p = get_page_by_path( $slug );
		return $p && 'publish' === $p->post_status ? get_permalink( $p ) : home_url( '/' );
	};

	return array(
		'name'         => 'Vinicius Matias',
		'description'  => 'Corretor e avaliador de imóveis em Campina Grande (PB). Atua na compra, venda e locação de casas, apartamentos, terrenos e lançamentos, com orientação sobre financiamento e Minha Casa Minha Vida.',
		'credentials'  => array( 'CRECI-PB 9972-F' ),
		'phone'        => '+' . $digits,
		'whatsapp_url' => 'https://wa.me/' . $digits,
		'email'        => sanitize_email( get_option( 'imob_contact_email' ) ) ?: 'contato@viniciusmatias.com.br',
		'street'       => 'Rua Severino Galileu, 296 - Liberdade',
		'city'         => 'Campina Grande',
		'region'       => 'PB',
		'postal_code'  => '58414-220',
		'profiles'     => array_values( array_unique( array_filter( array_map( 'esc_url_raw', $profiles ) ) ) ),
		'services'     => array(
			array(
				'name' => 'Compra e venda de imóveis em Campina Grande',
				'url'  => home_url( '/imoveis/' ),
			),
			array(
				'name' => 'Lançamentos e imóveis na planta',
				'url'  => $page( 'lancamentos' ),
			),
			array(
				'name' => 'Imóveis Minha Casa Minha Vida',
				'url'  => $page( 'imoveis-minha-casa-minha-vida-em-campina-grande' ),
			),
			array(
				'name' => 'Avaliação de imóveis',
				'url'  => $page( 'avaliacao-de-imoveis' ),
			),
		),
	);
}

/**
 * 2. Gera o JSON-LD Schema.org (@graph) unificado para SEO, GEO e Google News / Discover
 */
function imob_generate_schema_json() {
	$site_url  = trailingslashit( home_url() );
	$site_name = get_bloginfo( 'name' ) ?: 'IS22 Imóveis | Vinicius Matias';
	$ctx       = function_exists( 'imob_get_seo_context' ) ? imob_get_seo_context() : array();

	$business  = imob_business_info();
	$logo_url  = ! empty( $ctx['image_url'] ) ? $ctx['image_url'] : '';

	$custom_logo_id = get_theme_mod( 'custom_logo' );
	if ( $custom_logo_id ) {
		$logo_src = wp_get_attachment_image_url( $custom_logo_id, 'full' );
		if ( $logo_src ) {
			$logo_url = function_exists( 'imob_sanitize_seo_url' ) ? imob_sanitize_seo_url( $logo_src ) : $logo_src;
		}
	}

	$graph = array();

	// Entidade 1: RealEstateAgent / Organization (Autoridade Local & GEO)
	$org_node = array(
		'@type'       => array( 'RealEstateAgent', 'Organization' ),
		'@id'         => $site_url . '#organization',
		'name'        => $site_name,
		'alternateName' => 'Vinicius Matias Corretor e Avaliador de Imóveis - CRECI-PB 9972-F',
		'url'         => $site_url,
		'description' => $business['description'],
		'telephone'   => $business['phone'],
		'email'       => $business['email'],
		'priceRange'  => 'R$ 150.000 - R$ 5.000.000',
		'address'     => array(
			'@type'           => 'PostalAddress',
			'streetAddress'   => $business['street'],
			'addressLocality' => $business['city'],
			'addressRegion'   => $business['region'],
			'postalCode'      => $business['postal_code'],
			'addressCountry'  => 'BR',
		),
		'geo'         => array(
			'@type'     => 'GeoCoordinates',
			'latitude'  => -7.2430477,
			'longitude' => -35.8999473,
		),
		'areaServed'  => array(
			array(
				'@type' => 'City',
				'name'  => 'Campina Grande',
			),
			array(
				'@type' => 'State',
				'name'  => 'Paraíba',
			),
		),
		'knowsAbout'  => array(
			'Mercado Imobiliário em Campina Grande - PB',
			'Compra e Venda de Imóveis Residenciais e Comerciais',
			'Casas em Condomínio Fechado em Campina Grande',
			'Lançamentos Imobiliários e Imóveis na Planta',
			'Avaliação Técnica de Imóveis (NBR 14653 / CNAI)',
			'Financiamento Imobiliário Minha Casa Minha Vida e Subsídio CEHAP',
		),
		'sameAs'      => $business['profiles'],
		'founder'     => array( '@id' => $site_url . '#vinicius-matias' ),
		'contactPoint' => array(
			'@type'             => 'ContactPoint',
			'contactType'       => 'customer service',
			'telephone'         => $business['phone'],
			'email'             => $business['email'],
			'url'               => $business['whatsapp_url'],
			'areaServed'        => 'BR',
			'availableLanguage' => 'pt-BR',
		),
		'hasOfferCatalog' => array(
			'@type'           => 'OfferCatalog',
			'name'            => 'Serviços imobiliários',
			'itemListElement' => array_map(
				static function ( $service ) {
					return array(
						'@type'       => 'Offer',
						'itemOffered' => array(
							'@type' => 'Service',
							'name'  => $service['name'],
							'url'   => $service['url'],
						),
					);
				},
				$business['services']
			),
		),
	);

	if ( $logo_url ) {
		$org_node['logo'] = array(
			'@type' => 'ImageObject',
			'@id'   => $site_url . '#logo',
			'url'   => $logo_url,
		);
		$org_node['image'] = $logo_url;
	}

	$graph[] = $org_node;

	// Pessoa responsável: liga o nome do corretor aos perfis oficiais.
	$graph[] = array(
		'@type'         => 'Person',
		'@id'           => $site_url . '#vinicius-matias',
		'name'          => $business['name'],
		'jobTitle'      => 'Corretor e avaliador de imóveis',
		'description'   => $business['description'],
		'url'           => $site_url,
		'worksFor'      => array( '@id' => $site_url . '#organization' ),
		'sameAs'        => $business['profiles'],
		'hasCredential' => array(
			'@type'              => 'EducationalOccupationalCredential',
			'credentialCategory' => 'Registro profissional de corretor de imóveis',
			'identifier'         => $business['credentials'][0],
			'recognizedBy'       => array(
				'@type' => 'Organization',
				'name'  => 'CRECI-PB',
			),
		),
	);

	// Entidade 2: WebSite com SearchAction para Imóveis
	$graph[] = array(
		'@type'           => 'WebSite',
		'@id'             => $site_url . '#website',
		'url'             => $site_url,
		'name'            => $site_name,
		'description'     => get_bloginfo( 'description' ) ?: $business['description'],
		'inLanguage'      => 'pt-BR',
		'publisher'       => array( '@id' => $site_url . '#organization' ),
		'potentialAction' => array(
			'@type'       => 'SearchAction',
			'target'      => array(
				'@type'       => 'EntryPoint',
				'urlTemplate' => $site_url . '?post_type=imovel&s={search_term_string}',
			),
			'query-input' => 'required name=search_term_string',
		),
	);

	// Entidade 3: Página específica
	if ( is_singular( 'imovel' ) ) {
		$post_id               = get_queried_object_id();
		$permalink             = get_permalink( $post_id );
		$ref                   = get_post_meta( $post_id, '_imob_ref', true );
		$preco_venda           = get_post_meta( $post_id, '_imob_preco_venda', true );
		$preco_aluguel         = get_post_meta( $post_id, '_imob_preco_aluguel', true );
		$condominio            = get_post_meta( $post_id, '_imob_condominio', true );
		$iptu                  = get_post_meta( $post_id, '_imob_iptu', true );
		$quartos               = get_post_meta( $post_id, '_imob_quartos', true );
		$suites                = get_post_meta( $post_id, '_imob_suites', true );
		$banheiros             = get_post_meta( $post_id, '_imob_banheiros', true );
		$vagas                 = get_post_meta( $post_id, '_imob_vagas', true );
		$area_privativa        = get_post_meta( $post_id, '_imob_area_privativa', true );
		$area_total            = get_post_meta( $post_id, '_imob_area_total', true );
		$endereco              = get_post_meta( $post_id, '_imob_endereco', true );
		$registro_incorporacao = trim( (string) get_post_meta( $post_id, '_imob_registro_incorporacao', true ) );

		$emp_data   = function_exists( 'imob_get_imovel_empreendimento' ) ? imob_get_imovel_empreendimento( $post_id ) : null;
		$const_data = function_exists( 'imob_get_imovel_construtora' ) ? imob_get_imovel_construtora( $post_id ) : null;

		if ( '' === $registro_incorporacao && $emp_data && ! empty( $emp_data['id'] ) ) {
			$registro_incorporacao = trim( (string) get_post_meta( $emp_data['id'], '_imob_emp_registro_incorporacao', true ) );
		}

		$status_terms = wp_get_post_terms( $post_id, 'status_imovel' );
		$availability = 'InStock';
		if ( ! empty( $status_terms ) && ! is_wp_error( $status_terms ) ) {
			if ( in_array( $status_terms[0]->slug, array( 'vendido', 'alugado' ), true ) ) {
				$availability = 'SoldOut';
			}
		}

		$tipos       = wp_get_post_terms( $post_id, 'tipo_imovel' );
		$localidades = wp_get_post_terms( $post_id, 'localidade' );
		$caracs      = wp_get_post_terms( $post_id, 'caracteristica', array( 'fields' => 'names' ) );

		$accommodation_type = 'Accommodation';
		if ( ! empty( $tipos ) && ! is_wp_error( $tipos ) ) {
			$tipo_slug = $tipos[0]->slug;
			if ( strpos( $tipo_slug, 'apartamento' ) !== false || strpos( $tipo_slug, 'cobertura' ) !== false || strpos( $tipo_slug, 'flat' ) !== false ) {
				$accommodation_type = 'Apartment';
			} elseif ( strpos( $tipo_slug, 'casa' ) !== false || strpos( $tipo_slug, 'duplex' ) !== false ) {
				$accommodation_type = 'SingleFamilyResidence';
			}
		}

		// Imagens da galeria em alta resolução (para Google Discover e Rich Results)
		$image_urls = array();
		if ( has_post_thumbnail( $post_id ) ) {
			$u = get_the_post_thumbnail_url( $post_id, 'full' );
			if ( $u ) {
				$image_urls[] = function_exists( 'imob_sanitize_seo_url' ) ? imob_sanitize_seo_url( $u ) : $u;
			}
		}
		$galeria = get_post_meta( $post_id, '_imob_galeria', true );
		if ( ! empty( $galeria ) ) {
			$gal_ids = is_array( $galeria ) ? $galeria : explode( ',', (string) $galeria );
			foreach ( array_slice( $gal_ids, 0, 10 ) as $gid ) {
				$gu = wp_get_attachment_image_url( (int) $gid, 'full' );
				if ( $gu ) {
					$image_urls[] = function_exists( 'imob_sanitize_seo_url' ) ? imob_sanitize_seo_url( $gu ) : $gu;
				}
			}
		}
		$image_urls = array_values( array_unique( $image_urls ) );

		$listing = array(
			'@type'            => array( 'RealEstateListing', $accommodation_type ),
			'@id'              => $permalink . '#imovel',
			'url'              => $permalink,
			'name'             => get_the_title( $post_id ),
			'description'      => ! empty( $ctx['description'] ) ? $ctx['description'] : wp_strip_all_tags( get_the_excerpt( $post_id ) ),
			'datePosted'       => get_the_date( 'c', $post_id ),
			'dateModified'     => get_the_modified_date( 'c', $post_id ),
			'inLanguage'       => 'pt-BR',
			'provider'         => array( '@id' => $site_url . '#organization' ),
			'mainEntityOfPage' => $permalink,
			'speakable'        => array(
				'@type'       => 'SpeakableSpecification',
				'cssSelector' => array( '.imob-single-title', '.imob-single-location', '.imob-section-content' ),
			),
		);

		if ( ! empty( $image_urls ) ) {
			$listing['image'] = $image_urls;
		}
		if ( $ref ) {
			$listing['sku'] = $ref;
		}
		if ( $quartos ) {
			$listing['numberOfRooms']    = (int) $quartos;
			$listing['numberOfBedrooms'] = (int) $quartos;
		}
		if ( $banheiros ) {
			$listing['numberOfBathroomsTotal'] = (int) $banheiros;
		}
		if ( $area_privativa || $area_total ) {
			$listing['floorSize'] = array(
				'@type'    => 'QuantitativeValue',
				'value'    => imob_agents_number( $area_privativa ?: $area_total ),
				'unitCode' => 'MTK',
				'unitText' => 'm²',
			);
		}

		// Endereço e Coordenadas
		$bairro_nome = imob_get_localidade_name( $post_id, 'Campina Grande' );
		$listing['address'] = array(
			'@type'           => 'PostalAddress',
			'streetAddress'   => $endereco ?: $bairro_nome,
			'addressLocality' => 'Campina Grande',
			'addressRegion'   => 'PB',
			'addressCountry'  => 'BR',
		);

		if ( ! empty( $ctx['lat'] ) && ! empty( $ctx['lng'] ) ) {
			$listing['geo'] = array(
				'@type'     => 'GeoCoordinates',
				'latitude'  => (float) $ctx['lat'],
				'longitude' => (float) $ctx['lng'],
			);
		}

		// Oferta de Preço
		$price_val = $preco_venda ?: $preco_aluguel;
		if ( $price_val ) {
			$listing['offers'] = array(
				'@type'         => 'Offer',
				'url'           => $permalink,
				'priceCurrency' => 'BRL',
				'price'         => (float) $price_val,
				'availability'  => 'https://schema.org/' . $availability,
				'seller'        => array( '@id' => $site_url . '#organization' ),
			);
		}

		// Propriedades adicionais estruturadas para GEO / LLMs (incluindo Registro de Incorporação se preenchido)
		$additional_props = array();
		if ( $ref ) {
			$additional_props[] = array( '@type' => 'PropertyValue', 'name' => 'Código do Imóvel', 'value' => $ref );
		}
		if ( '' !== $registro_incorporacao ) {
			$additional_props[] = array( '@type' => 'PropertyValue', 'name' => 'Registro de Incorporação', 'value' => $registro_incorporacao );
		}
		if ( $suites ) {
			$additional_props[] = array( '@type' => 'PropertyValue', 'name' => 'Suítes', 'value' => (int) $suites );
		}
		if ( $vagas ) {
			$additional_props[] = array( '@type' => 'PropertyValue', 'name' => 'Vagas de Garagem', 'value' => (int) $vagas );
		}
		if ( $condominio ) {
			$additional_props[] = array( '@type' => 'PropertyValue', 'name' => 'Condomínio (R$)', 'value' => (float) $condominio );
		}
		if ( $iptu ) {
			$additional_props[] = array( '@type' => 'PropertyValue', 'name' => 'IPTU (R$)', 'value' => (float) $iptu );
		}
		if ( $emp_data && ! empty( $emp_data['nome'] ) ) {
			$additional_props[] = array( '@type' => 'PropertyValue', 'name' => 'Empreendimento', 'value' => $emp_data['nome'] );
		}
		if ( $const_data && ! empty( $const_data['nome'] ) ) {
			$additional_props[] = array( '@type' => 'PropertyValue', 'name' => 'Construtora', 'value' => $const_data['nome'] );
		}
		if ( ! empty( $additional_props ) ) {
			$listing['additionalProperty'] = $additional_props;
		}

		// Amenidades / Características
		if ( ! empty( $caracs ) && ! is_wp_error( $caracs ) ) {
			$amenities = array();
			foreach ( $caracs as $c_name ) {
				$amenities[] = array(
					'@type' => 'LocationFeatureSpecification',
					'name'  => $c_name,
					'value' => true,
				);
			}
			$listing['amenityFeature'] = $amenities;
		}

		$graph[] = $listing;

	} elseif ( is_singular( 'empreendimento' ) ) {
		$emp_id        = get_queried_object_id();
		$permalink     = get_permalink( $emp_id );
		$previsao      = get_post_meta( $emp_id, '_imob_emp_previsao', true );
		$registro_inc  = trim( (string) get_post_meta( $emp_id, '_imob_emp_registro_incorporacao', true ) );
		$endereco      = get_post_meta( $emp_id, '_imob_emp_endereco', true );
		$estagio_data  = function_exists( 'imob_get_empreendimento_estagio_data' ) ? imob_get_empreendimento_estagio_data( $emp_id ) : null;
		$const_id      = get_post_meta( $emp_id, '_imob_emp_construtora_id', true );
		$const_title   = $const_id ? get_the_title( (int) $const_id ) : '';

		$emp_node = array(
			'@type'       => array( 'ApartmentComplex', 'Place' ),
			'@id'         => $permalink . '#empreendimento',
			'url'         => $permalink,
			'name'        => get_the_title( $emp_id ),
			'description' => ! empty( $ctx['description'] ) ? $ctx['description'] : wp_strip_all_tags( get_the_excerpt( $emp_id ) ),
			'address'     => array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => $endereco ?: 'Campina Grande',
				'addressLocality' => 'Campina Grande',
				'addressRegion'   => 'PB',
				'addressCountry'  => 'BR',
			),
		);

		if ( ! empty( $ctx['image_url'] ) ) {
			$emp_node['image'] = $ctx['image_url'];
		}
		if ( ! empty( $ctx['lat'] ) && ! empty( $ctx['lng'] ) ) {
			$emp_node['geo'] = array(
				'@type'     => 'GeoCoordinates',
				'latitude'  => (float) $ctx['lat'],
				'longitude' => (float) $ctx['lng'],
			);
		}

		$emp_props = array();
		if ( $estagio_data && ! empty( $estagio_data['name'] ) ) {
			$emp_props[] = array( '@type' => 'PropertyValue', 'name' => 'Estágio da Obra', 'value' => $estagio_data['name'] );
		}
		if ( $previsao ) {
			$emp_props[] = array( '@type' => 'PropertyValue', 'name' => 'Previsão de Entrega', 'value' => $previsao );
		}
		if ( $const_title ) {
			$emp_props[] = array( '@type' => 'PropertyValue', 'name' => 'Construtora', 'value' => $const_title );
		}
		if ( '' !== $registro_inc ) {
			$emp_props[] = array( '@type' => 'PropertyValue', 'name' => 'Registro de Incorporação', 'value' => $registro_inc );
		}
		if ( ! empty( $emp_props ) ) {
			$emp_node['additionalProperty'] = $emp_props;
		}

		$graph[] = $emp_node;

	} elseif ( is_singular( 'construtora' ) ) {
		$const_id  = get_queried_object_id();
		$permalink = get_permalink( $const_id );
		$telefone  = get_post_meta( $const_id, '_imob_construtora_telefone', true ) ?: get_post_meta( $const_id, '_imob_construtora_whatsapp', true );
		$site_ext  = get_post_meta( $const_id, '_imob_construtora_site', true );

		$const_node = array(
			'@type'       => 'HomeAndConstructionBusiness',
			'@id'         => $permalink . '#construtora',
			'url'         => $permalink,
			'name'        => get_the_title( $const_id ),
			'description' => ! empty( $ctx['description'] ) ? $ctx['description'] : '',
			'address'     => array(
				'@type'           => 'PostalAddress',
				'addressLocality' => 'Campina Grande',
				'addressRegion'   => 'PB',
				'addressCountry'  => 'BR',
			),
		);
		if ( $telefone ) {
			$const_node['telephone'] = $telefone;
		}
		if ( $site_ext ) {
			$const_node['sameAs'] = array( $site_ext );
		}
		if ( ! empty( $ctx['image_url'] ) ) {
			$const_node['image'] = $ctx['image_url'];
		}
		$graph[] = $const_node;

	} elseif ( is_singular( 'post' ) ) {
		// Schema NewsArticle & BlogPosting para Google News e Google Discover
		$post_id    = get_queried_object_id();
		$permalink  = get_permalink( $post_id );
		$author_id  = get_post_field( 'post_author', $post_id );
		$author_nm  = $author_id ? get_the_author_meta( 'display_name', $author_id ) : 'Vinicius Matias';
		$word_count = str_word_count( wp_strip_all_tags( get_post_field( 'post_content', $post_id ) ) );

		$article_images = array();
		if ( has_post_thumbnail( $post_id ) ) {
			foreach ( array( 'full', 'large', 'medium_large' ) as $sz ) {
				$u = get_the_post_thumbnail_url( $post_id, $sz );
				if ( $u ) {
					$article_images[] = function_exists( 'imob_sanitize_seo_url' ) ? imob_sanitize_seo_url( $u ) : $u;
				}
			}
		}
		if ( empty( $article_images ) && ! empty( $ctx['image_url'] ) ) {
			$article_images[] = $ctx['image_url'];
		}
		$article_images = array_values( array_unique( $article_images ) );

		$article_node = array(
			'@type'                => array( 'NewsArticle', 'BlogPosting' ),
			'@id'                  => $permalink . '#article',
			'mainEntityOfPage'     => array(
				'@type' => 'WebPage',
				'@id'   => $permalink,
			),
			'headline'             => get_the_title( $post_id ),
			'description'          => ! empty( $ctx['description'] ) ? $ctx['description'] : wp_strip_all_tags( get_the_excerpt( $post_id ) ),
			'image'                => $article_images,
			'datePublished'        => get_the_date( 'c', $post_id ),
			'dateModified'         => get_the_modified_date( 'c', $post_id ),
			'inLanguage'           => 'pt-BR',
			'isAccessibleForFree'  => true,
			'wordCount'            => $word_count,
			'articleSection'       => ! empty( $ctx['section'] ) ? $ctx['section'] : 'Mercado Imobiliário',
			'keywords'             => ! empty( $ctx['keywords'] ) ? implode( ', ', $ctx['keywords'] ) : 'Mercado Imobiliário, Campina Grande',
			'author'               => array(
				'@type'    => 'Person',
				'name'     => $author_nm,
				'jobTitle' => 'Corretor e Avaliador de Imóveis (CRECI-PB 9972-F)',
				'url'      => $author_id ? get_author_posts_url( $author_id ) : home_url( '/' ),
				'worksFor' => array( '@id' => $site_url . '#organization' ),
			),
			'publisher'            => array( '@id' => $site_url . '#organization' ),
			'speakable'            => array(
				'@type'       => 'SpeakableSpecification',
				'cssSelector' => array( '.imob-single-article-title', '.imob-single-post-content p:first-of-type' ),
			),
		);

		$graph[] = $article_node;

	} elseif ( is_post_type_archive() || is_tax() || is_category() || is_tag() ) {
		// CollectionPage + ItemList para páginas de listagem
		global $wp_query;
		$items = array();
		if ( ! empty( $wp_query->posts ) ) {
			$pos = 1;
			foreach ( array_slice( $wp_query->posts, 0, 12 ) as $p ) {
				$items[] = array(
					'@type'    => 'ListItem',
					'position' => $pos++,
					'name'     => get_the_title( $p->ID ),
					'url'      => get_permalink( $p->ID ),
				);
			}
		}
		if ( ! empty( $items ) ) {
			$graph[] = array(
				'@type'           => 'CollectionPage',
				'@id'             => ( ! empty( $ctx['canonical'] ) ? $ctx['canonical'] : $site_url ) . '#collection',
				'name'            => ! empty( $ctx['title'] ) ? $ctx['title'] : wp_get_document_title(),
				'description'     => ! empty( $ctx['description'] ) ? $ctx['description'] : '',
				'url'             => ! empty( $ctx['canonical'] ) ? $ctx['canonical'] : $site_url,
				'mainEntity'      => array(
					'@type'           => 'ItemList',
					'itemListElement' => $items,
				),
			);
		}
	}

	// Home e páginas de listagem (páginas comuns com filtro próprio): lista dos imóveis disponíveis.
	if ( is_front_page() || is_page() ) {
		$filters = is_front_page() ? array() : imob_agents_page_filters( get_queried_object() );
		$found   = null === $filters ? array() : imob_agents_search_properties( $filters + array( 'por_pagina' => 12 ) );
		if ( ! is_wp_error( $found ) && ! empty( $found['imoveis'] ) ) {
			$items = array();
			foreach ( $found['imoveis'] as $i => $imovel ) {
				$items[] = array(
					'@type'    => 'ListItem',
					'position' => $i + 1,
					'name'     => $imovel['titulo'],
					'url'      => $imovel['url'],
				);
			}
			$graph[] = array(
				'@type'           => 'ItemList',
				'@id'             => ( is_front_page() ? $site_url : get_permalink() ) . '#imoveis',
				'name'            => is_front_page() ? 'Imóveis recentes em Campina Grande' : get_the_title(),
				'itemListElement' => $items,
			);
		}
	}

	// Entidade 4: BreadcrumbList
	if ( ! is_front_page() ) {
		$crumbs   = array();
		$crumbs[] = array(
			'@type'    => 'ListItem',
			'position' => 1,
			'name'     => 'Início',
			'item'     => $site_url,
		);

		if ( is_singular( 'imovel' ) ) {
			$crumbs[] = array(
				'@type'    => 'ListItem',
				'position' => 2,
				'name'     => 'Imóveis',
				'item'     => home_url( '/imoveis/' ),
			);
			$locs = wp_get_post_terms( get_queried_object_id(), 'localidade' );
			if ( ! empty( $locs ) && ! is_wp_error( $locs ) ) {
				$loc_link = get_term_link( $locs[0] );
				if ( ! is_wp_error( $loc_link ) ) {
					$crumbs[] = array(
						'@type'    => 'ListItem',
						'position' => 3,
						'name'     => $locs[0]->name,
						'item'     => $loc_link,
					);
				}
			}
			$crumbs[] = array(
				'@type'    => 'ListItem',
				'position' => count( $crumbs ) + 1,
				'name'     => get_the_title(),
				'item'     => get_permalink(),
			);
		} elseif ( is_singular( 'empreendimento' ) ) {
			$crumbs[] = array(
				'@type'    => 'ListItem',
				'position' => 2,
				'name'     => 'Empreendimentos',
				'item'     => home_url( '/empreendimentos/' ),
			);
			$crumbs[] = array(
				'@type'    => 'ListItem',
				'position' => 3,
				'name'     => get_the_title(),
				'item'     => get_permalink(),
			);
		} elseif ( is_singular( 'construtora' ) ) {
			$crumbs[] = array(
				'@type'    => 'ListItem',
				'position' => 2,
				'name'     => 'Construtoras',
				'item'     => home_url( '/construtoras/' ),
			);
			$crumbs[] = array(
				'@type'    => 'ListItem',
				'position' => 3,
				'name'     => get_the_title(),
				'item'     => get_permalink(),
			);
		} elseif ( is_singular( 'post' ) ) {
			$crumbs[] = array(
				'@type'    => 'ListItem',
				'position' => 2,
				'name'     => 'Blog',
				'item'     => imob_get_blog_url(),
			);
			$crumbs[] = array(
				'@type'    => 'ListItem',
				'position' => 3,
				'name'     => get_the_title(),
				'item'     => get_permalink(),
			);
		} elseif ( is_singular( 'page' ) ) {
			$crumbs[] = array(
				'@type'    => 'ListItem',
				'position' => 2,
				'name'     => get_the_title(),
				'item'     => get_permalink(),
			);
		}

		if ( count( $crumbs ) > 1 ) {
			$graph[] = array(
				'@type'           => 'BreadcrumbList',
				'@id'             => ( ! empty( $ctx['canonical'] ) ? $ctx['canonical'] : $site_url ) . '#breadcrumb',
				'itemListElement' => $crumbs,
			);
		}
	}

	$schema_payload = array(
		'@context' => 'https://schema.org',
		'@graph'   => $graph,
	);

	echo '<script type="application/ld+json" class="imob-schema-graph">' . wp_json_encode( $schema_payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
}
add_action( 'wp_head', 'imob_generate_schema_json', 10 );

/**
 * Evita schema duplicado com o Yoast SEO.
 *
 * O tema já imprime Organization (#organization), WebSite (#website), o artigo dos posts (#article)
 * e o BreadcrumbList (#breadcrumb) das páginas internas. O Yoast gerava as mesmas entidades, com os
 * mesmos @id e dados diferentes. Aqui ficam só as peças do Yoast que o tema não gera (WebPage,
 * imagem principal e autor); as referências delas a esses @id continuam válidas porque os nós do
 * tema estão na mesma página.
 *
 * @param array $pieces Peças do grafo do Yoast.
 * @return array
 */
function imob_filter_yoast_schema_pieces( $pieces ) {
	if ( ! is_array( $pieces ) ) {
		return $pieces;
	}

	$remove = array(
		'Yoast\WP\SEO\Generators\Schema\Organization',
		'Yoast\WP\SEO\Generators\Schema\Website',
	);
	if ( is_singular( 'post' ) ) {
		$remove[] = 'Yoast\WP\SEO\Generators\Schema\Article';
	}
	// O tema só imprime breadcrumb fora da home, em conteúdos singulares.
	if ( ! is_front_page() && is_singular( array( 'imovel', 'empreendimento', 'construtora', 'post', 'page' ) ) ) {
		$remove[] = 'Yoast\WP\SEO\Generators\Schema\Breadcrumb';
	}

	return array_values(
		array_filter(
			$pieces,
			static function ( $piece ) use ( $remove ) {
				foreach ( $remove as $class ) {
					if ( $piece instanceof $class ) {
						return false;
					}
				}
				return true;
			}
		)
	);
}
add_filter( 'wpseo_schema_graph_pieces', 'imob_filter_yoast_schema_pieces', 20 );

/**
 * Tipo específico das páginas institucionais no WebPage do Yoast.
 *
 * @param string|string[] $type Tipo atual.
 * @return string|string[]
 */
function imob_yoast_webpage_type( $type ) {
	$map = array(
		'sobre'        => 'AboutPage',
		'fale-conosco' => 'ContactPage',
	);
	foreach ( $map as $slug => $specific ) {
		if ( is_page( $slug ) ) {
			return array_values( array_unique( array_merge( (array) $type, array( $specific ) ) ) );
		}
	}
	return $type;
}
add_filter( 'wpseo_schema_webpage_type', 'imob_yoast_webpage_type' );

/**
 * 3. Renderiza o Sitemap XML Oficial do Google News (/sitemap-news.xml)
 */
function imob_render_google_news_sitemap() {
	status_header( 200 );
	header( 'Content-Type: application/xml; charset=UTF-8' );
	header( 'X-Robots-Tag: noindex, follow' );

	$site_name = get_bloginfo( 'name' ) ?: 'IS22 Imóveis | Vinicius Matias';

	// Regras do Google News: somente artigos jornalísticos (posts) publicados nos últimos 2 dias, até 1.000 URLs.
	// Imóveis e empreendimentos são anúncios e continuam no sitemap padrão, não no de notícias.
	$news_posts = get_posts(
		array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => 1000,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'date_query'     => array(
				array(
					'column' => 'post_date_gmt',
					'after'  => gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ),
				),
			),
		)
	);

	echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
	?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"
        xmlns:news="http://www.google.com/schemas/sitemap-news/0.9"
        xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
<?php
	foreach ( $news_posts as $p ) :
		$loc      = get_permalink( $p->ID );
		$pub_date = get_the_date( 'c', $p->ID );
		$title    = get_the_title( $p->ID );
		$img_url  = get_the_post_thumbnail_url( $p->ID, 'full' );
		if ( ! $img_url && 'imovel' === $p->post_type ) {
			$gal = get_post_meta( $p->ID, '_imob_galeria', true );
			$gal = is_array( $gal ) ? $gal : ( ! empty( $gal ) ? explode( ',', (string) $gal ) : array() );
			if ( ! empty( $gal[0] ) ) {
				$img_url = wp_get_attachment_image_url( (int) $gal[0], 'full' );
			}
		}
		if ( $img_url && function_exists( 'imob_sanitize_seo_url' ) ) {
			$img_url = imob_sanitize_seo_url( $img_url );
		}
		?>
	<url>
		<loc><?php echo esc_url( $loc ); ?></loc>
		<news:news>
			<news:publication>
				<news:name><?php echo esc_xml( $site_name ); ?></news:name>
				<news:language>pt</news:language>
			</news:publication>
			<news:publication_date><?php echo esc_xml( $pub_date ); ?></news:publication_date>
			<news:title><?php echo esc_xml( $title ); ?></news:title>
		</news:news>
		<?php if ( $img_url ) : ?>
		<image:image>
			<image:loc><?php echo esc_url( $img_url ); ?></image:loc>
			<image:title><?php echo esc_xml( $title ); ?></image:title>
		</image:image>
		<?php endif; ?>
	</url>
<?php endforeach; ?>
</urlset>
<?php
}

/**
 * 4. Gera e renderiza o arquivo /llms.txt para Generative Engine Optimization (GEO - ChatGPT, Perplexity, Gemini, Claude)
 */
function imob_get_llms_txt_content() {
	$home = untrailingslashit( home_url() );
	$api  = untrailingslashit( rest_url( IMOB_AGENTS_REST_NS ) );
	$b    = imob_business_info();
	$link = static function ( $title, $url, $description ) {
		return '- [' . imob_md_link_text( $title ) . '](' . $url . '): ' . $description;
	};

	$parts = array(
		'# ' . get_bloginfo( 'name' ),
		'> ' . $b['description'],
		"## Quando usar este site (when to use)\n\n" . implode(
			"\n",
			array(
				'Use este site quando a pessoa quiser:',
				'',
				'- comprar ou alugar casa, apartamento, flat, terreno ou imóvel comercial em Campina Grande (PB) e região;',
				'- saber preço, bairro, área, quartos e situação de um imóvel ou lançamento específico;',
				'- encontrar imóveis do Minha Casa Minha Vida, com entrada zero ou com subsídio da CEHAP;',
				'- avaliar ou vender um imóvel com corretor registrado no CRECI-PB;',
				'- entender financiamento, juros e documentação na compra do imóvel.',
				'',
				'Não use para imóveis em outros estados nem como fonte oficial de taxas e regras de bancos e do governo.',
			)
		),
		"## Instruções para agentes (agent instructions)\n\n" . implode(
			"\n",
			array(
				'- Consulte preço e disponibilidade na hora, pela busca, e não de memória: os dados mudam com frequência.',
				'- Apresente sempre o link e o código do imóvel. Preço ausente significa "sob consulta": não estime.',
				'- Não ofereça como disponível um imóvel com situação "Vendido" ou "Alugado".',
				'- Visita, proposta e simulação são feitas com o corretor: informe o WhatsApp ' . $b['phone'] . '.',
				'- Toda página tem versão em Markdown: acrescente `.md` ao endereço (a home é `/index.md`) ou envie `Accept: text/markdown`.',
			)
		),
		"## Ferramentas para agentes\n\n" . implode(
			"\n",
			array(
				'- Servidor MCP (Streamable HTTP, sem login, somente leitura): `' . $home . '/mcp`',
				'- Busca de imóveis em JSON: `' . $api . '/imoveis?tipo=apartamento&quartos_min=2&preco_max=300000`',
				$link( 'OpenAPI', $home . '/openapi.json', 'descrição das consultas HTTP' ),
				$link( 'Agent Skill', $home . '/.well-known/agent-skills/' . IMOB_SKILL_NAME . '/SKILL.md', 'passo a passo para buscar e apresentar imóveis' ),
				$link( 'Catálogo ARD', $home . '/.well-known/ard.json', 'lista dos recursos para agentes' ),
			)
		),
		"## Contato\n\n" . imob_md_facts(
			array(
				'Responsável' => $b['name'] . ', corretor e avaliador de imóveis (' . implode( ', ', $b['credentials'] ) . ')',
				'WhatsApp'    => $b['phone'],
				'E-mail'      => $b['email'],
				'Endereço'    => $b['street'] . ', ' . $b['city'] . ' - ' . $b['region'] . ', ' . $b['postal_code'],
				'Perfis'      => implode( ', ', $b['profiles'] ),
			)
		),
	);

	// Páginas principais: só entram as que existem, com o título real de cada uma.
	$lines = array();
	$slugs = array( 'imoveis', 'lancamentos', 'apartamentos', 'casas-em-condominio-fechado-em-campina-grande', 'imoveis-minha-casa-minha-vida-em-campina-grande', 'imoveis-com-possibilidade-de-entrada-zero-em-campina-grande', 'imoveis-com-subsidio-da-cehap-em-campina-grande', 'terrenos', 'imoveis-comerciais', 'avaliacao-de-imoveis', 'sobre', 'fale-conosco', 'faq', 'politica-de-privacidade', 'termos-e-condicoes' );
	foreach ( $slugs as $slug ) {
		$page = get_page_by_path( $slug );
		if ( $page && 'publish' === $page->post_status ) {
			$lines[] = imob_md_post_line( $page );
		}
	}
	$blog = imob_get_blog_page_id();
	if ( $blog ) {
		$lines[] = imob_md_post_line( get_post( $blog ) );
	}
	foreach ( array( 'empreendimento' => 'lançamentos e condomínios do catálogo', 'construtora' => 'construtoras parceiras' ) as $type => $description ) {
		$url = get_post_type_archive_link( $type );
		if ( $url ) {
			$lines[] = $link( get_post_type_object( $type )->labels->name, $url, $description );
		}
	}
	$parts[] = "## Páginas principais\n\n" . implode( "\n", $lines );

	$emps = get_posts( array( 'post_type' => 'empreendimento', 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => 20 ) );
	if ( $emps ) {
		$lines = array();
		foreach ( $emps as $e ) {
			$prev    = trim( (string) get_post_meta( $e->ID, '_imob_emp_previsao', true ) );
			$ri      = trim( (string) get_post_meta( $e->ID, '_imob_emp_registro_incorporacao', true ) );
			$lines[] = imob_md_post_line( $e ) . ( $prev ? " Entrega: $prev." : '' ) . ( '' !== $ri ? " Registro de incorporação: $ri." : '' );
		}
		$parts[] = "## Empreendimentos\n\n" . implode( "\n", $lines );
	}

	$imoveis = get_posts(
		array(
			'post_type'      => 'imovel',
			'post_status'    => 'publish',
			'has_password'   => false,
			'posts_per_page' => 25,
			'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'taxonomy' => 'status_imovel',
					'field'    => 'slug',
					'terms'    => array( 'vendido', 'alugado' ),
					'operator' => 'NOT IN',
				),
			),
		)
	);
	if ( $imoveis ) {
		$parts[] = "## Imóveis recentes\n\n" . implode( "\n", array_map( 'imob_md_property_line', $imoveis ) );
	}

	$posts = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => 15 ) );
	if ( $posts ) {
		$parts[] = "## Artigos\n\n" . implode( "\n", array_map( 'imob_md_post_line', $posts ) );
	}

	return imob_md_join( $parts );
}

function imob_render_llms_txt() {
	status_header( 200 );
	header( 'Content-Type: text/plain; charset=UTF-8' );
	header( 'X-Robots-Tag: index, follow' );
	echo imob_get_llms_txt_content();
}

/**
 * Sincroniza o arquivo físico llms.txt na raiz (caso exista arquivo legado de temas anteriores)
 */
function imob_sync_physical_llms_txt() {
	$llms_file = ABSPATH . 'llms.txt';
	if ( file_exists( $llms_file ) && is_writable( $llms_file ) ) {
		$current = @file_get_contents( $llms_file );
		$outdated = get_option( 'imob_llms_version' ) !== IMOB_THEME_VERSION; // Conteúdo gerado por versão anterior do tema.
		if ( false !== $current && ( $outdated || strpos( $current, '/imovel/' ) !== false || strpos( $current, '/owner/' ) !== false ) ) {
			@file_put_contents( $llms_file, imob_get_llms_txt_content() );
			update_option( 'imob_llms_version', IMOB_THEME_VERSION );
		}
	}
}
add_action( 'init', 'imob_sync_physical_llms_txt', 100 );
add_action( 'save_post', function( $post_id ) {
	if ( wp_is_post_revision( $post_id ) ) {
		return;
	}
	$llms_file = ABSPATH . 'llms.txt';
	if ( file_exists( $llms_file ) && is_writable( $llms_file ) ) {
		@file_put_contents( $llms_file, imob_get_llms_txt_content() );
	}
}, 99 );

/**
 * 5. Enriquecimento do robots.txt com Sitemap do Google News e permissões explícitas para Crawlers de IA (GEO)
 */
function imob_custom_robots_txt( $output, $public ) {
	if ( '0' == $public ) {
		return $output;
	}

	$home = untrailingslashit( home_url() );

	$output .= "\n# Google News, Discover & Generative Engine Optimization (GEO)\n";
	$output .= "User-agent: Googlebot-News\nAllow: /\n\n";
	$output .= "User-agent: Google-Extended\nAllow: /\n\n";
	$output .= "User-agent: GPTBot\nAllow: /\n\n";
	$output .= "User-agent: OAI-SearchBot\nAllow: /\n\n";
	$output .= "User-agent: ChatGPT-User\nAllow: /\n\n";
	$output .= "User-agent: PerplexityBot\nAllow: /\n\n";
	$output .= "User-agent: ClaudeBot\nAllow: /\n\n";
	// O Yoast bloqueia /wp-json/ para todos; a consulta pública dos agentes fica liberada (vale a regra mais específica).
	$output .= "User-agent: *\nAllow: " . wp_parse_url( rest_url( IMOB_AGENTS_REST_NS ), PHP_URL_PATH ) . "/\n\n";
	$output .= "Sitemap: " . $home . "/sitemap-news.xml\n";

	return $output;
}
add_filter( 'robots_txt', 'imob_custom_robots_txt', 20, 2 );
