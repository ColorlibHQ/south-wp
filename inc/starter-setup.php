<?php
/** Starter setup adapter. All changes happen on explicit import. */
defined( 'ABSPATH' ) || exit;

const SOUTH_SETUP_OPTION          = SOUTH_SETUP_FLAG;
const SOUTH_OFFER_OPTION          = 'south_starter_offer';
const SOUTH_STARTER_EXTRA_OPTIONS = array();
const SOUTH_STARTER_DELETE_CHECKS = array( 'page', 'property', 'south_agent' );

function south_starter_missing_requirement( $site ) {
	return false;
}

function south_starter_variation( $site ) {
	return south_compose_variation( $site['colors'], $site['type'] );
}

function south_starter_preview_notice() {
	return __( 'Preview only. Links and forms are disabled. Nothing has been saved.', 'south' );
}

function south_can_build() {
	return current_user_can( 'edit_theme_options' ) && current_user_can( 'manage_options' ) && current_user_can( 'publish_pages' );
}

function south_starter_assets() {
	wp_enqueue_style( 'south-starter', get_parent_theme_file_uri( 'assets/starter.css' ), array(), SOUTH_VERSION );
}

function south_starter_stylesheet() {
	if ( get_option( SOUTH_STARTER_OPTION ) ) {
		south_starter_assets();
	}
}
add_action( 'wp_enqueue_scripts', 'south_starter_stylesheet', 30 );
add_action( 'enqueue_block_assets', 'south_starter_stylesheet', 30 );

/** Read a single plain-text value even if a malformed form submitted arrays. */
function south_starter_field( $values, $name, $fallback = '' ) {
	return isset( $values[ $name ] ) && is_string( $values[ $name ] ) && '' !== trim( $values[ $name ] )
		? sanitize_text_field( $values[ $name ] ) : $fallback;
}

function south_prepare_starter_choices( $site, $brand ) {
	// No pattern expansion, disk reads or registration on ordinary front-end requests.
	south_register_starter_sections();
	$pages = south_prepare_starter( $site );
	if ( is_wp_error( $pages ) ) {
		return $pages;
	}
	$site['one_page'] = 'one' === ( $brand['layout'] ?? '' );
	if ( $site['one_page'] && ! $site['pages'] ) {
		return new WP_Error( 'south_pages', __( 'This starter has no supporting sections.', 'south' ) );
	}
	// An off-site action is optional. The local enquiry page stays in navigation.
	$site['cta']      = south_starter_field( $brand, 'cta', $site['cta'] );
	$site['headline'] = south_starter_field( $brand, 'headline', $site['headline'] );
	$site['summary']  = south_starter_field( $brand, 'summary', $site['summary'] );
	$site['url']      = esc_url_raw( south_starter_field( $brand, 'url' ), array( 'https', 'http' ) );
	if ( ! empty( $brand['url'] ) && ( ! $site['url'] || ! wp_parse_url( $site['url'], PHP_URL_HOST ) ) ) {
		return new WP_Error( 'south_destination', __( 'Enter a complete web address or leave the action URL empty.', 'south' ) );
	}
	foreach ( array( 'colors', 'type' ) as $part ) {
		$name = south_starter_field( $brand, $part );
		if ( $name && isset( south_starter_styles( $part )[ $name ] ) ) {
			$site[ $part ] = $name;
		}
	}
	foreach ( $site['items'] as $i => $item ) {
		$site['items'][ $i ][0] = south_starter_field( $brand, 'item' . $i, $item[0] );
		$site['items'][ $i ][1] = south_starter_field( $brand, 'detail' . $i, $item[1] );
	}
	$site['anchors'] = array_map( static function ( $page ) {
		return $page['title'];
	}, $site['pages'] );
	foreach ( $pages as $key => $unused ) {
		$content = south_starter_section( $site, $key );
		$pages[ $key ] = south_lock_starter_sections( $content );
	}
	if ( $site['one_page'] ) {
		$pages = array( 'home' => implode( "\n\n", $pages ) );
	}
	return array( 'site' => $site, 'pages' => $pages );
}

function south_starter_styles( $part ) {
	$folder = 'colors' === $part ? 'colors' : 'typography';
	$styles = array();
	foreach ( (array) glob( get_parent_theme_file_path( 'styles/' . $folder . '/*.json' ) ) as $file ) {
		$data = wp_json_file_decode( $file, array( 'associative' => true ) );
		if ( isset( $data['title'] ) ) {
			$styles[ basename( $file, '.json' ) ] = $data['title'];
		}
	}
	return $styles;
}

function south_starter_save_brand( $brand, $draft ) {
	$title = south_starter_field( $brand, 'title' );
	if ( $title ) {
		update_option( 'blogname', $title );
	}
	if ( ! empty( $brand['logo'] ) ) {
		$logo = absint( $brand['logo'] );
		if ( ! wp_attachment_is_image( $logo ) || ! current_user_can( 'edit_post', $logo ) ) {
			return new WP_Error( 'south_logo', __( 'Choose an image you can edit in the Media Library.', 'south' ) );
		}
		set_theme_mod( 'custom_logo', $logo );
	}
	return true;
}

function south_starter_destination( $role, $created ) {
	if ( isset( $created[ $role ] ) ) {
		return get_permalink( $created[ $role ] );
	}
	return home_url( '/#cl-' . $role );
}

function south_starter_resolve( $markup, $site, $created ) {
	foreach ( array( 'action' => 'contact', 'catalog' => 'catalog', 'story' => 'story' ) as $token => $role ) {
		$url = 'action' === $token && $site['url'] ? $site['url'] : south_starter_destination( $role, $created );
		$markup = str_replace( 'href="#cl-' . $token . '"', 'href="' . esc_url( $url ) . '"', $markup );
	}
	return $markup;
}

function south_starter_menu_items( $site, $created ) {
	$items = '';
	foreach ( $site['anchors'] as $role => $label ) {
		$link = array( 'label' => $label, 'url' => south_starter_destination( $role, $created ) );
		if ( isset( $created[ $role ] ) ) {
			$link += array( 'id' => $created[ $role ], 'kind' => 'post-type', 'type' => 'page' );
		}
		$items .= '<!-- wp:navigation-link ' . serialize_block_attributes( $link ) . ' /-->';
	}
	return $items;
}

function south_build_starter_site( $slug, $site, $pages ) {
	$ids = array();
	foreach ( $pages as $role => $content ) {
		$title = 'home' === $role ? $site['title'] : $site['pages'][ $role ]['title'];
		$id = wp_insert_post( wp_slash( array(
			'post_type'      => 'page',
			'post_status'    => 'publish',
			'post_title'     => $title,
			'post_content'   => $content,
			'page_template'  => 'page-no-title',
			'comment_status' => 'closed',
		) ), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$ids[ $role ] = $id;
	}
	foreach ( $ids as $role => $id ) {
		$markup = south_starter_resolve( $pages[ $role ], $site, $ids );
		if ( $markup !== $pages[ $role ] ) {
			$result = wp_update_post( array( 'ID' => $id, 'post_content' => wp_slash( $markup ) ), true );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
	}
	$nav = wp_insert_post( array(
		'post_type'    => 'wp_navigation',
		'post_status'  => 'publish',
		'post_title'   => $site['title'],
		'post_content' => wp_slash( south_starter_menu_items( $site, $ids ) ),
	), true );
	if ( is_wp_error( $nav ) ) {
		return $nav;
	}
	update_option( SOUTH_STARTER_NAV_OPTION, $nav );
	$result = south_apply_starter_styles( $site );
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	foreach ( array( 'header' => __( 'Header', 'south' ), 'footer' => __( 'Footer', 'south' ) ) as $role => $title ) {
		$content = south_starter_resolve( south_starter_section( $site, $role ), $site, $ids );
		$content = str_replace( '{"overlayMenu":"mobile"}', serialize_block_attributes( array( 'overlayMenu' => 'mobile', 'ref' => $nav ) ), $content );
		$result = south_save_part( $role, $title, $content );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
	}
	$state = array( 'slug' => $slug, 'pages' => $ids, 'items' => $site['items'] );
	update_option( SOUTH_STARTER_OPTION, $state );
	update_option( SOUTH_SETUP_OPTION, 'starter' );
	update_option( 'page_on_front', $ids['home'] );
	update_option( 'show_on_front', 'page' );
	if ( get_option( SOUTH_STARTER_OPTION ) !== $state || (int) get_option( 'page_on_front' ) !== $ids['home'] ||
		'page' !== get_option( 'show_on_front' ) || (int) get_option( SOUTH_STARTER_NAV_OPTION ) !== $nav ) {
		return new WP_Error( 'south_settings', __( 'Could not save your starter settings.', 'south' ) );
	}
	return $ids;
}

/** Keep form choices in sync with native heading edits on the catalog page. */
function south_starter_item_names() {
	$active = get_option( SOUTH_STARTER_OPTION, array() );
	if ( ! empty( $active['preview'] ) ) {
		return array_column( $active['items'], 0 );
	}
	if ( empty( $active['pages'] ) ) {
		return array();
	}
	$id = $active['pages']['catalog'] ?? $active['pages']['home'];
	$page = get_post( $id );
	if ( ! $page || 'publish' !== $page->post_status || $page->post_password ) {
		return array();
	}
	$names = array();
	$walk = static function ( $blocks ) use ( &$walk, &$names ) {
		foreach ( $blocks as $block ) {
			if ( 'core/heading' === $block['blockName'] && in_array( 'cl-item', explode( ' ', $block['attrs']['className'] ?? '' ), true ) ) {
				$name = sanitize_text_field( html_entity_decode( wp_strip_all_tags( $block['innerHTML'] ), ENT_QUOTES, 'UTF-8' ) );
				if ( '' !== $name ) {
					$names[] = $name;
				}
			}
			if ( $block['innerBlocks'] ) {
				$walk( $block['innerBlocks'] );
			}
		}
	};
	$walk( parse_blocks( $page->post_content ) );
	return $names;
}


function south_starter_catalog_search( $content ) {
	if ( defined( 'SOUTH_LISTINGS_VERSION' ) && south_has_listings() ) {
		$content .= '<!-- wp:shortcode -->[south_property_search]<!-- /wp:shortcode -->';
		$archive = get_post_type_archive_link( 'property' );
		if ( $archive ) {
			$content .= south_starter_link( __( 'Browse all listings', 'south' ), $archive );
		}
	}
	return $content;
}
add_filter( 'south_starter_catalog', 'south_starter_catalog_search' );

function south_starter_samples_for_import( $slug, $site ) {
	foreach ( array( 'property', 'south_agent' ) as $type ) {
		$object = get_post_type_object( $type );
		if ( ! defined( 'SOUTH_LISTINGS_VERSION' ) || ! $object || ! current_user_can( $object->cap->publish_posts )
			|| ! current_user_can( $object->cap->create_posts ) || ! current_user_can( $object->cap->delete_posts ) ) {
			return new WP_Error( 'south_samples', __( 'Activate South Listings and check your publishing permissions to add sample homes.', 'south' ) );
		}
	}
	$status = 'rentals' === $slug ? 'rent' : 'sale';
	$term = get_term_by( 'slug', $status, 'property_status' );
	if ( ! $term || ! current_user_can( get_taxonomy( 'property_status' )->cap->assign_terms ) ) {
		return new WP_Error( 'south_terms', __( 'Check the sale and rental options in South Listings.', 'south' ) );
	}
	return array( 'term' => $term->term_id, 'items' => $site['items'] );
}

function south_add_samples( $rows, &$new ) {
	$agent = wp_insert_post( array(
		'post_title' => __( 'Sample agent', 'south' ), 'post_type' => 'south_agent', 'post_status' => 'publish',
	), true );
	if ( is_wp_error( $agent ) ) {
		return $agent;
	}
	$new[ $agent ] = 'south_agent';
	update_post_meta( $agent, '_south_sample', 1 );
	foreach ( $rows['items'] as $item ) {
		$id = wp_insert_post( wp_slash( array(
			'post_type'    => 'property',
			'post_status'  => 'publish',
			'post_title'   => $item[0],
			'post_content' => south_starter_text( $item[1] ),
		) ), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$new[ $id ] = 'property';
		update_post_meta( $id, '_south_sample', 1 );
		update_post_meta( $id, 'south_agent', $agent );
		update_post_meta( $id, 'south_rent_period', 'month' );
		if ( preg_match( '/\$([0-9,]+)/', $item[1], $match ) ) {
			update_post_meta( $id, 'south_price', absint( str_replace( ',', '', $match[1] ) ) );
		}
		if ( preg_match( '/(\d+) beds?\b/i', $item[1], $match ) ) {
			update_post_meta( $id, 'south_beds', absint( $match[1] ) );
		}
		$result = wp_set_object_terms( $id, array( $rows['term'] ), 'property_status' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
	}
	return true;
}

function south_starter_sample_field() {
	if ( defined( 'SOUTH_LISTINGS_VERSION' ) && south_has_listings() ) {
		echo '<label><input type="checkbox" name="samples" value="1"> ' . esc_html__( 'Also publish the three sample homes and one sample agent in South Listings.', 'south' ) . '</label>';
	} else {
		echo '<p>' . esc_html__( 'This site works without plugins. Activate South Listings before setup to include search and sample listings.', 'south' ) . '</p>';
	}
}
add_action( 'south_starter_sample_field', 'south_starter_sample_field' );
