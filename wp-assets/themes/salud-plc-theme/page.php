<?php
/* Plantilla general de paginas con soporte limpio para vistas del plugin OIRS */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

get_header();
$es_oirs = salud_plc_es_pagina_oirs();
?>
<main class="plc-main <?php echo $es_oirs ? 'plc-main--oirs' : ''; ?>">
    <?php while ( have_posts() ) : the_post(); ?>
        <?php if ( $es_oirs ) : ?>
            <div class="plc-container">
                <?php the_content(); ?>
            </div>
        <?php else : ?>
            <section class="plc-page-banner">
                <div class="plc-container">
                    <h1><?php the_title(); ?></h1>
                </div>
            </section>
            <section class="plc-section">
                <div class="plc-container">
                    <article class="plc-card">
                        <?php the_content(); ?>
                    </article>
                </div>
            </section>
        <?php endif; ?>
    <?php endwhile; ?>
</main>
<?php
get_footer();