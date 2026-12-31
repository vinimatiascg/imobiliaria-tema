<?php
/**
 * Template Name: Listagem de Imóveis (Filtros Avançados)
 *
 * @package ImobiliariaTema
 */

get_header(); 

// Filtro padrão da página (GET prevalece).
$queried_page   = get_queried_object();
$page_slug      = ( $queried_page && ! empty( $queried_page->post_name ) ) ? $queried_page->post_name : '';
$default_filter = (array) imob_get_page_default_property_filters( $page_slug );

$sel        = imob_listing_selection( $default_filter );
$has_filter = imob_listing_has_filter();
$paged      = imob_listing_paged();
$args       = imob_listing_query_args( $sel ) + array(
	'posts_per_page' => 12,
	'paged'          => $paged,
);

$imoveis_query = new WP_Query( $args );
$current_page_url = get_permalink();
?>

<main id="primary" class="site-main imob-archive-imovel">
	<div class="container" style="max-width: 1240px; margin: 0 auto; padding: 40px 15px;">
		
		<!-- CABEÇALHO -->
		<header class="page-header" style="margin-bottom: 25px; text-align: center;">
			<h1 class="page-title" style="font-size: 2.4rem; color: var(--primary-color); font-weight: 800; margin: 0 0 10px;">
				<?php the_title(); ?>
			</h1>
			<p style="color: var(--text-light); max-width: 600px; margin: 0 auto; font-size: 1.05rem;">
				<?php _e( 'Explore as melhores opções de apartamentos, casas e empreendimentos selecionados com exclusividade para você.', 'imobiliaria-tema' ); ?>
			</p>
		</header>

		<?php
		get_template_part(
			'template-parts/imoveis-filtros',
			null,
			array(
				'sel'        => $sel,
				'has_filter' => $has_filter,
				'action'     => $current_page_url,
			)
		);
		?>

		<?php imob_listing_total( $imoveis_query, $has_filter ); ?>

		<!-- GRID DE IMÓVEIS -->
		<div class="imob-imovel-grid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 30px;">
			<?php
			if ( $imoveis_query->have_posts() ) :
				while ( $imoveis_query->have_posts() ) :
					$imoveis_query->the_post();
					$price_html = imob_get_formatted_price( get_the_ID(), false );
					$quartos = get_post_meta( get_the_ID(), '_imob_quartos', true );
					$banheiros = get_post_meta( get_the_ID(), '_imob_banheiros', true );
					$area = get_post_meta( get_the_ID(), '_imob_area_privativa', true );

					$tipos = wp_get_post_terms( get_the_ID(), 'tipo_imovel', array( 'fields' => 'names' ) );
					$status_list = wp_get_post_terms( get_the_ID(), 'status_imovel', array( 'fields' => 'names' ) );
					$localidades = wp_get_post_terms( get_the_ID(), 'localidade', array( 'fields' => 'names' ) );

					$tipo = ( ! is_wp_error( $tipos ) && ! empty( $tipos ) ) ? $tipos[0] : 'IMÓVEL';
					$finalidade = ( ! is_wp_error( $status_list ) && ! empty( $status_list ) ) ? $status_list[0] : 'VENDA';
					$bairro = imob_get_localidade_name( get_the_ID(), '' );
					
					// Dados do Empreendimento vinculado (Requisito 4)
					$badge_emp_html = imob_render_empreendimento_badge( get_the_ID() );
					$emp_info = imob_get_imovel_empreendimento( get_the_ID() );
					?>
					<article id="post-<?php the_ID(); ?>" <?php post_class( 'imob-card' ); ?>>
						
						<!-- THUMBNAIL -->
						<div class="imob-card-thumb">
							<div class="imob-card-badges">
								<span class="badge-tipo"><?php echo esc_html( imob_strtoupper( $tipo ) ); ?></span>
								<span class="badge-finalidade"><?php echo esc_html( imob_strtoupper( $finalidade ) ); ?></span>
								<?php if ( ! empty( $badge_emp_html ) ) : ?>
									<?php echo $badge_emp_html; ?>
								<?php endif; ?>
							</div>

							<?php if ( $price_html ) : ?>
								<div class="imob-card-price">
									<?php echo $price_html; ?>
								</div>
							<?php endif; ?>

							<a href="<?php the_permalink(); ?>">
								<?php
								if ( has_post_thumbnail() ) {
									the_post_thumbnail( 'medium_large' );
								} else {
									echo '<div class="imob-card-placeholder"></div>';
								}
								?>
							</a>
						</div>

						<!-- CONTEÚDO -->
						<div class="imob-card-content">
							<?php if ( $bairro ) : ?>
								<div class="imob-card-info-top">
									<span class="info-bairro">
										<span class="material-symbols-outlined" style="font-size: 14px; vertical-align: middle; color: var(--accent-color);">location_on</span> 
										Bairro: <?php echo esc_html( $bairro ); ?>
									</span>
								</div>
							<?php endif; ?>

							<?php the_title( '<h3 class="imob-card-title"><a href="' . esc_url( get_permalink() ) . '" rel="bookmark">', '</a></h3>' ); ?>
							
							<?php if ( $emp_info && ! empty( $emp_info['nome'] ) ) : ?>
								<p class="imob-card-residencial">
									Empreendimento: 
									<?php if ( ! empty( $emp_info['url'] ) ) : ?>
										<a href="<?php echo esc_url( $emp_info['url'] ); ?>" style="color: var(--primary-color); font-weight: 700; text-decoration: none;">
											<?php echo esc_html( $emp_info['nome'] ); ?>
										</a>
									<?php else : ?>
										<strong><?php echo esc_html( $emp_info['nome'] ); ?></strong>
									<?php endif; ?>
								</p>
							<?php endif; ?>

							<div class="imob-card-features">
								<?php if ( $quartos ) : ?>
									<span title="Quartos"><span class="material-symbols-outlined">bed</span> <?php echo esc_html( $quartos ); ?></span>
								<?php endif; ?>
								<?php if ( $banheiros ) : ?>
									<span title="Banheiros"><span class="material-symbols-outlined">shower</span> <?php echo esc_html( $banheiros ); ?></span>
								<?php endif; ?>
								<?php if ( $area ) : ?>
									<span title="Área Privativa"><span class="material-symbols-outlined">crop</span> <?php echo esc_html( $area ); ?>m²</span>
								<?php endif; ?>
							</div>
							
							<div class="imob-card-footer">
								<span class="imob-card-date">Data do anúncio: <?php echo get_the_date('j \d\e F \d\e Y'); ?></span>
							</div>
						</div>

					</article>
					<?php
				endwhile;
				wp_reset_postdata();
			else :
				?>
				<div style="grid-column: 1 / -1; background: #ffffff; padding: 60px 20px; text-align: center; border-radius: 8px; border: 1px solid var(--border-color);">
					<span class="material-symbols-outlined" style="font-size: 54px; color: var(--text-light); margin-bottom: 15px;">search_off</span>
					<h3 style="margin: 0 0 10px; color: var(--primary-color);"><?php _e( 'Nenhum imóvel encontrado', 'imobiliaria-tema' ); ?></h3>
					<p style="color: var(--text-light); margin: 0 0 20px;"><?php _e( 'Tente alterar os filtros selecionados para encontrar outras opções.', 'imobiliaria-tema' ); ?></p>
					<?php if ( $has_filter ) : ?>
						<a href="<?php echo esc_url( $current_page_url ); ?>" class="btn-primary" style="display: inline-flex; align-items: center; gap: 6px; background: var(--accent-color); color: #fff; padding: 10px 20px; border-radius: 6px; text-decoration: none; font-weight: 700;">
							<span class="material-symbols-outlined">restart_alt</span> <?php _e( 'Limpar Filtros', 'imobiliaria-tema' ); ?>
						</a>
					<?php endif; ?>
				</div>
				<?php
			endif;
			?>
		</div>

		<?php imob_listing_pagination( $imoveis_query, $paged ); ?>

	</div>
	<?php imob_contact_cta(); ?>
</main>

<?php
get_footer();
