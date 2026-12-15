<?php
/** Build editable core blocks for previews, pages and template parts. */
defined( 'ABSPATH' ) || exit;

function south_get_starter_sites() {
	$sites  = south_starter_briefs();
	$labels = south_starter_labels();
	foreach ( $sites as $key => &$site ) {
		$base = 'south/collection-' . $key . '-';
		$site['home']   = $base . 'home';
		$site['header'] = $base . 'header';
		$site['footer'] = $base . 'footer';
		foreach ( array( 'catalog', 'story', 'contact' ) as $role ) {
			$site['pages'][ $role ] = array( 'title' => $labels[ $role ], 'pattern' => $base . $role );
		}
	}
	return $sites;
}

function south_starter_group( $class, $inside, $anchor = '', $wide = false ) {
	$attrs = array( 'className' => $class, 'layout' => array( 'type' => 'default' ) );
	if ( $wide ) {
		$attrs['align'] = 'full';
	}
	if ( $anchor ) {
		$attrs['anchor'] = $anchor;
	}
	return '<!-- wp:group ' . serialize_block_attributes( $attrs ) . ' --><div class="wp-block-group ' .
		( $wide ? 'alignfull ' : '' ) . esc_attr( $class ) . '"' . ( $anchor ? ' id="' . esc_attr( $anchor ) . '"' : '' ) .
		'>' . $inside . '</div><!-- /wp:group -->';
}

function south_starter_text( $value, $level = 0, $class = '' ) {
	$tag   = $level ? 'h' . $level : 'p';
	$block = $level ? 'heading' : 'paragraph';
	$attrs = array();
	if ( $level && 2 !== $level ) {
		$attrs['level'] = $level;
	}
	if ( $class ) {
		$attrs['className'] = $class;
	}
	$classes = trim( ( $level ? 'wp-block-heading ' : '' ) . $class );
	$text = str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), esc_html( $value ) );
	return '<!-- wp:' . $block . ( $attrs ? ' ' . serialize_block_attributes( $attrs ) : '' ) . ' --><' . $tag .
		( $classes ? ' class="' . esc_attr( $classes ) . '"' : '' ) . '>' . $text . '</' . $tag . '><!-- /wp:' . $block . ' -->';
}

function south_starter_image( $photo ) {
	$url = get_parent_theme_file_uri( 'assets/images/' . $photo[0] );
	return '<!-- wp:image {"sizeSlug":"large","linkDestination":"none"} --><figure class="wp-block-image size-large"><img src="' .
		esc_url( $url ) . '" alt="' . esc_attr( $photo[1] ) . '"/></figure><!-- /wp:image -->';
}

function south_starter_link( $label, $target ) {
	return '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' .
		esc_url( $target ) . '">' . str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), esc_html( $label ) ) .
		'</a></div><!-- /wp:button --></div><!-- /wp:buttons -->';
}

function south_starter_section( $site, $role ) {
	$labels = south_starter_labels();
	$photos = $site['photos'];
	$class  = 'cl-site cl-' . $site['design'] . ' cl-' . $role . ' cl-site-' . $site['key'];
	$button = south_starter_link( $site['cta'], '#cl-action' );
	$label  = south_starter_text( $site['title'], 0, 'cl-label' );
	$front  = ! empty( $site['one_page'] );
	$level  = $front ? 2 : 1;

	if ( 'header' === $role || 'footer' === $role ) {
		$name = '<!-- wp:site-logo {"width":52,"shouldSyncIcon":false} /--><!-- wp:site-title {"level":0} /-->';
		$bar  = south_starter_group( 'cl-brand', $name );
		if ( 'header' === $role ) {
			$bar .= '<!-- wp:navigation {"overlayMenu":"mobile"} /-->' . $button;
		} else {
			$bar .= south_starter_text( $site['headline'] ) . south_starter_link( $labels['catalog'], '#cl-catalog' );
		}
		return south_starter_group( $class, $bar, '', true );
	}

	if ( 'home' === $role ) {
		$copy = $label . south_starter_text( $site['headline'], 1 ) . south_starter_text( $site['summary'] ) . $button;
		$hero = south_starter_group( 'cl-hero', south_starter_group( 'cl-copy', $copy ) . south_starter_image( $photos[0] ) );
		if ( ! $front ) {
			$intro = south_starter_text( $labels['catalog'], 2 ) . south_starter_cards( $site, 3 ) .
				south_starter_link( $labels['catalog'], '#cl-catalog' );
			$story = south_starter_group( 'cl-feature', south_starter_image( $photos[4] ) .
				south_starter_group( 'cl-copy', south_starter_text( $site['heading'], 2 ) .
					south_starter_text( $site['body'] ) . south_starter_link( $labels['story'], '#cl-story' ) ) );
			$cards = south_starter_group( 'cl-panel', $intro );
			$hero .= in_array( $site['design'], array( 'journal', 'immersive', 'coast' ), true ) ? $story . $cards : $cards . $story;
		}
		return south_starter_group( $class, $hero, 'cl-front', true );
	}

	if ( 'catalog' === $role ) {
		$content = south_starter_text( $labels['catalog'], $level ) . south_starter_cards( $site, $level + 1 );
		$content = apply_filters( 'south_starter_catalog', $content, $site );
		$content .= $button;
	} elseif ( 'story' === $role ) {
		$copy = south_starter_text( $site['heading'], $level ) . south_starter_text( $site['body'] ) . $button;
		$content = south_starter_group( 'cl-feature', south_starter_image( $photos[4] ) . south_starter_group( 'cl-copy', $copy ) );
		$content .= south_starter_group( 'cl-strip', south_starter_image( $photos[5] ) . south_starter_image( $photos[0] ) );
	} else {
		$copy = south_starter_text( $site['cta'], $level ) . south_starter_text( $labels['notice'] );
		$form = '<!-- wp:shortcode -->' . $labels['form'] . '<!-- /wp:shortcode -->';
		$content = south_starter_group( 'cl-feature', south_starter_group( 'cl-copy', $copy . south_starter_image( $photos[5] ) ) .
			south_starter_group( 'cl-form', $form ) );
	}
	return south_starter_group( $class, $content, 'cl-' . $role, true );
}

function south_starter_cards( $site, $level ) {
	$cards = '';
	foreach ( $site['items'] as $index => $item ) {
		$cards .= south_starter_group( 'cl-card', south_starter_image( $site['photos'][ $index + 1 ] ) .
			south_starter_text( $item[0], $level, 'cl-item' ) . south_starter_text( $item[1] ) );
	}
	return south_starter_group( 'cl-cards', $cards );
}

function south_register_starter_sections() {
	static $registered = false;
	if ( $registered ) {
		return;
	}
	$registered = true;
	foreach ( south_get_starter_sites() as $site ) {
		foreach ( array( 'header', 'footer', 'home', 'catalog', 'story', 'contact' ) as $role ) {
			$pattern = $site[ $role ] ?? $site['pages'][ $role ]['pattern'];
			register_block_pattern( $pattern, array(
				'title'    => $site['title'] . ' / ' . ( $site['pages'][ $role ]['title'] ?? $role ),
				'inserter' => false,
				'content'  => south_starter_section( $site, $role ),
			) );
		}
	}
}
