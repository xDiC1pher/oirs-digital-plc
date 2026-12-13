<?php
/* Plantilla de respaldo del tema institucional Salud Padre Las Casas */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

get_header();
?>
<main class="plc-main">
    <section class="plc-section">
        <div class="plc-container">
            <?php if ( have_posts() ) : ?>
                <?php while ( have_posts() ) : the_post(); ?>
                    <article class="plc-card" style="margin-bottom: 20px;">
                        <h2><?php the_title(); ?></h2>
                        <div><?php the_content(); ?></div>
                    </article>
                <?php endwhile; ?>
            <?php else : ?>
                <article class="plc-card">
                    <h2>Contenido no encontrado</h2>
                    <p>La sección solicitada no se encuentra disponible. Puede regresar al inicio del portal institucional.</p>
                    <div class="plc-btn-row">
                        <a class="plc-btn plc-btn-primary" href="<?php echo esc_url( home_url( '/' ) ); ?>">Volver al Inicio</a>
                    </div>
                </article>
            <?php endif; ?>
        </div>
    </section>
</main>
<?php
get_footer();