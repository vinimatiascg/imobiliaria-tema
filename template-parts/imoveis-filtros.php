<?php
/**
 * Barra de busca e filtros das listagens de imóveis.
 *
 * Usada em template-imoveis.php e no widget Grid de Imóveis do Elementor.
 *
 * @package ImobiliariaTema
 *
 * @var array $args {
 *     @type array  $sel          Valores selecionados (termo, tipo, localidade, finalidade, estagio).
 *     @type bool   $has_filter   O visitante aplicou algum filtro.
 *     @type string $action       URL da página.
 *     @type bool   $sem_contagem Não mostra o número de imóveis ao lado das opções.
 * }
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sel          = $args['sel'];
$has_filter   = ! empty( $args['has_filter'] );
$action       = $args['action'];
$sem_contagem = ! empty( $args['sem_contagem'] );

$termos = array();
foreach ( array( 'tipo_imovel', 'localidade', 'estagio_obra' ) as $taxonomia ) {
	$termos[ $taxonomia ] = get_terms(
		array(
			'taxonomy'   => $taxonomia,
			'hide_empty' => false,
			'orderby'    => 'name',
			'order'      => 'ASC',
		)
	);
}
$termos_tipo       = $termos['tipo_imovel'];
$termos_localidade = $termos['localidade'];
$termos_estagio    = $termos['estagio_obra'];
?>
<!-- BARRA DE FILTROS SUPERIOR -->
<div class="imob-archive-filters-bar">
	<form method="get" action="<?php echo esc_url( $action ); ?>" class="imob-filters-form">
		
		<div class="imob-filters-grid">
			<!-- BUSCA POR TERMO -->
			<div class="imob-filter-group imob-filter-group--termo">
				<label for="filter-termo">
					<span class="material-symbols-outlined">search</span>
					<?php _e( 'Buscar', 'imobiliaria-tema' ); ?>
				</label>
				<input type="search" name="termo" id="filter-termo" class="imob-filter-input" value="<?php echo esc_attr( $sel['termo'] ); ?>" placeholder="<?php esc_attr_e( 'Bairro, rua, código, condomínio, característica...', 'imobiliaria-tema' ); ?>" maxlength="100" autocomplete="off">
			</div>
			<!-- FILTRO POR TIPO -->
			<div class="imob-filter-group">
				<label for="filter-tipo">
					<span class="material-symbols-outlined">home_work</span>
					<?php _e( 'Tipo de Imóvel', 'imobiliaria-tema' ); ?>
				</label>
				<select name="tipo" id="filter-tipo" class="imob-filter-select">
					<option value=""><?php _e( 'Todos os Tipos', 'imobiliaria-tema' ); ?></option>
					<?php if ( ! empty( $termos_tipo ) && ! is_wp_error( $termos_tipo ) ) : ?>
						<?php foreach ( $termos_tipo as $t ) : ?>
							<option value="<?php echo esc_attr( $t->slug ); ?>" <?php selected( $sel['tipo'], $t->slug ); ?>>
								<?php echo esc_html( $t->name . ( $sem_contagem ? '' : ' (' . intval( $t->count ) . ')' ) ); ?>
							</option>
						<?php endforeach; ?>
					<?php endif; ?>
				</select>
			</div>

			<!-- FILTRO POR LOCALIDADE -->
			<div class="imob-filter-group">
				<label for="filter-localidade">
					<span class="material-symbols-outlined">location_on</span>
					<?php _e( 'Localidade / Bairro', 'imobiliaria-tema' ); ?>
				</label>
				<select name="localidade" id="filter-localidade" class="imob-filter-select">
					<option value=""><?php _e( 'Todas as Localidades', 'imobiliaria-tema' ); ?></option>
					<?php if ( ! empty( $termos_localidade ) && ! is_wp_error( $termos_localidade ) ) : ?>
						<?php foreach ( $termos_localidade as $l ) : ?>
							<option value="<?php echo esc_attr( $l->slug ); ?>" <?php selected( $sel['localidade'], $l->slug ); ?>>
								<?php echo esc_html( $l->name . ( $sem_contagem ? '' : ' (' . intval( $l->count ) . ')' ) ); ?>
							</option>
						<?php endforeach; ?>
					<?php endif; ?>
				</select>
			</div>

			<!-- FILTRO POR MODALIDADE (VENDA OU ALUGUEL) -->
			<div class="imob-filter-group">
				<label for="filter-finalidade">
					<span class="material-symbols-outlined">sell</span>
					<?php _e( 'Modalidade', 'imobiliaria-tema' ); ?>
				</label>
				<select name="finalidade" id="filter-finalidade" class="imob-filter-select">
					<option value=""><?php _e( 'Todas as Modalidades', 'imobiliaria-tema' ); ?></option>
					<option value="venda" <?php selected( $sel['finalidade'], 'venda' ); ?>><?php _e( 'Comprar (Venda)', 'imobiliaria-tema' ); ?></option>
					<option value="aluguel" <?php selected( $sel['finalidade'], 'aluguel' ); ?>><?php _e( 'Alugar (Aluguel)', 'imobiliaria-tema' ); ?></option>
				</select>
			</div>

			<!-- FILTRO POR ESTÁGIO DA OBRA -->
			<div class="imob-filter-group">
				<label for="filter-estagio">
					<span class="material-symbols-outlined">construction</span>
					<?php _e( 'Estágio da Obra', 'imobiliaria-tema' ); ?>
				</label>
				<select name="estagio" id="filter-estagio" class="imob-filter-select">
					<option value=""><?php _e( 'Todos os Estágios', 'imobiliaria-tema' ); ?></option>
					<?php if ( ! empty( $termos_estagio ) && ! is_wp_error( $termos_estagio ) ) : ?>
						<?php foreach ( $termos_estagio as $e ) : ?>
							<option value="<?php echo esc_attr( $e->slug ); ?>" <?php selected( $sel['estagio'], $e->slug ); ?>>
								<?php echo esc_html( $e->name . ( $sem_contagem ? '' : ' (' . intval( $e->count ) . ')' ) ); ?>
							</option>
						<?php endforeach; ?>
					<?php endif; ?>
				</select>
			</div>
		</div>

		<!-- AÇÕES (BOTÃO FILTRAR ALINHADO À DIREITA) -->
		<div class="imob-filters-actions">
			<?php if ( $has_filter ) : ?>
				<a href="<?php echo esc_url( $action ); ?>" class="imob-btn-limpar" title="<?php esc_attr_e( 'Limpar todos os filtros', 'imobiliaria-tema' ); ?>">
					<span class="material-symbols-outlined" style="font-size: 18px;">restart_alt</span>
					<?php _e( 'Limpar Filtros', 'imobiliaria-tema' ); ?>
				</a>
			<?php endif; ?>

			<button type="submit" class="imob-btn-filtrar">
				<span class="material-symbols-outlined" style="font-size: 20px;">filter_alt</span>
				<?php _e( 'Filtrar', 'imobiliaria-tema' ); ?>
			</button>
		</div>

	</form>
</div>
