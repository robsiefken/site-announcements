<?php
/**
 * GitHub release updates for Site Announcements.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'SITE_ANNOUNCEMENTS_GITHUB_REPO', 'robsiefken/site-announcements' );
define( 'SITE_ANNOUNCEMENTS_GITHUB_URL', 'https://github.com/' . SITE_ANNOUNCEMENTS_GITHUB_REPO );
define( 'SITE_ANNOUNCEMENTS_RELEASE_CACHE_KEY', 'site_announcements_github_release' );
define( 'SITE_ANNOUNCEMENTS_RELEASE_CACHE_TTL', 6 * HOUR_IN_SECONDS );
define( 'SITE_ANNOUNCEMENTS_RELEASE_ERROR_TTL', 15 * MINUTE_IN_SECONDS );

/**
 * Get the latest public GitHub release for the plugin.
 * Release data is cached for six hours. Failures are cached for 15 minutes.
 */
function site_announcements_get_github_release() {
    $cached = get_site_transient( SITE_ANNOUNCEMENTS_RELEASE_CACHE_KEY );
    if ( is_array( $cached ) ) {
        if ( ! empty( $cached['version'] ) ) {
            return $cached;
        }
        if ( ! empty( $cached['error'] ) ) {
            return false;
        }
    }

    $response = wp_remote_get(
        'https://api.github.com/repos/' . SITE_ANNOUNCEMENTS_GITHUB_REPO . '/releases/latest',
        array(
            'timeout' => 10,
            'headers' => array(
                'Accept'     => 'application/vnd.github+json',
                'User-Agent' => 'Site-Announcements/' . SITE_ANNOUNCEMENTS_VERSION,
            ),
        )
    );

    if ( is_wp_error( $response ) ) {
        set_site_transient( SITE_ANNOUNCEMENTS_RELEASE_CACHE_KEY, array( 'error' => true ), SITE_ANNOUNCEMENTS_RELEASE_ERROR_TTL );
        return false;
    }

    $response_code = (int) wp_remote_retrieve_response_code( $response );
    $body          = json_decode( (string) wp_remote_retrieve_body( $response ), true );

    if ( 200 !== $response_code || ! is_array( $body ) || empty( $body['tag_name'] ) || ! empty( $body['draft'] ) ) {
        set_site_transient( SITE_ANNOUNCEMENTS_RELEASE_CACHE_KEY, array( 'error' => true ), SITE_ANNOUNCEMENTS_RELEASE_ERROR_TTL );
        return false;
    }

    $tag     = (string) $body['tag_name'];
    $version = ltrim( $tag, 'vV' );
    if ( ! preg_match( '/^\d+(?:\.\d+){1,3}$/', $version ) ) {
        set_site_transient( SITE_ANNOUNCEMENTS_RELEASE_CACHE_KEY, array( 'error' => true ), SITE_ANNOUNCEMENTS_RELEASE_ERROR_TTL );
        return false;
    }

    $package = '';
    if ( ! empty( $body['assets'] ) && is_array( $body['assets'] ) ) {
        foreach ( $body['assets'] as $asset ) {
            if ( ! is_array( $asset ) || empty( $asset['name'] ) || empty( $asset['browser_download_url'] ) ) {
                continue;
            }
            $asset_name = (string) $asset['name'];
            if ( '.zip' !== strtolower( substr( $asset_name, -4 ) ) ) {
                continue;
            }
            $candidate = esc_url_raw( (string) $asset['browser_download_url'], array( 'https' ) );
            if ( 0 === strpos( $candidate, SITE_ANNOUNCEMENTS_GITHUB_URL . '/' ) ) {
                $package = $candidate;
                break;
            }
        }
    }

    if ( '' === $package ) {
        $package = 'https://github.com/' . SITE_ANNOUNCEMENTS_GITHUB_REPO . '/archive/refs/tags/' . rawurlencode( $tag ) . '.zip';
    }

    $html_url = isset( $body['html_url'] ) ? esc_url_raw( (string) $body['html_url'], array( 'https' ) ) : '';
    if ( '' === $html_url || 0 !== strpos( $html_url, SITE_ANNOUNCEMENTS_GITHUB_URL ) ) {
        $html_url = SITE_ANNOUNCEMENTS_GITHUB_URL . '/releases';
    }

    $release = array(
        'version'      => $version,
        'tag'          => $tag,
        'package'      => $package,
        'html_url'     => $html_url,
        'published_at' => isset( $body['published_at'] ) ? sanitize_text_field( (string) $body['published_at'] ) : '',
        'body'         => isset( $body['body'] ) ? sanitize_textarea_field( (string) $body['body'] ) : '',
    );

    set_site_transient( SITE_ANNOUNCEMENTS_RELEASE_CACHE_KEY, $release, SITE_ANNOUNCEMENTS_RELEASE_CACHE_TTL );

    return $release;
}

/**
 * Offer a plugin update when GitHub has a newer release.
 */
add_filter( 'pre_set_site_transient_update_plugins', 'site_announcements_check_for_update' );
function site_announcements_check_for_update( $transient ) {
    if ( ! is_object( $transient ) ) {
        return $transient;
    }

    $release = site_announcements_get_github_release();
    if ( ! $release || empty( $release['version'] ) || ! version_compare( $release['version'], SITE_ANNOUNCEMENTS_VERSION, '>' ) ) {
        return $transient;
    }

    $plugin_file = defined( 'SITE_ANNOUNCEMENTS_PLUGIN_FILE' ) ? plugin_basename( SITE_ANNOUNCEMENTS_PLUGIN_FILE ) : 'site-announcements/site-announcements.php';

    $transient->response[ $plugin_file ] = (object) array(
        'slug'         => 'site-announcements',
        'plugin'       => $plugin_file,
        'new_version'  => $release['version'],
        'url'          => $release['html_url'],
        'package'      => $release['package'],
        'requires'     => '5.8',
        'requires_php' => '7.4',
    );
    unset( $transient->no_update[ $plugin_file ] );

    return $transient;
}

/**
 * Show GitHub release notes in the WordPress plugin details window.
 */
add_filter( 'plugins_api', 'site_announcements_plugins_api', 20, 3 );
function site_announcements_plugins_api( $result, $action, $args ) {
    if ( 'plugin_information' !== $action ) {
        return $result;
    }

    $slug = '';
    if ( is_object( $args ) && isset( $args->slug ) ) {
        $slug = (string) $args->slug;
    } elseif ( is_array( $args ) && isset( $args['slug'] ) ) {
        $slug = (string) $args['slug'];
    }

    if ( 'site-announcements' !== $slug ) {
        return $result;
    }

    $release = site_announcements_get_github_release();
    if ( ! $release ) {
        return $result;
    }

    $changelog = '' !== $release['body']
        ? wpautop( esc_html( $release['body'] ) )
        : '<p>' . esc_html__( 'No release notes were provided.', 'site-announcements' ) . '</p>';

    return (object) array(
        'name'          => 'Site Announcements',
        'slug'          => 'site-announcements',
        'version'       => $release['version'],
        'author'        => '<a href="https://ce.swedishinstitute.edu/">Swedish Institute</a>',
        'homepage'      => SITE_ANNOUNCEMENTS_GITHUB_URL,
        'requires'      => '5.8',
        'tested'        => get_bloginfo( 'version' ),
        'requires_php'  => '7.4',
        'download_link' => $release['package'],
        'last_updated'  => $release['published_at'],
        'sections'      => array(
            'description' => '<p>' . esc_html__( 'Show a popup announcement banner across the site. Turn it on or off, add a title and rich text message, and set a date and time when it turns off automatically.', 'site-announcements' ) . '</p>',
            'changelog'   => $changelog,
        ),
    );
}

/**
 * Use the plugin folder name when WordPress extracts a GitHub tag archive.
 */
add_filter( 'upgrader_source_selection', 'site_announcements_fix_update_source', 10, 4 );
function site_announcements_fix_update_source( $source, $remote_source, $upgrader, $hook_extra ) {
    $plugin_file = defined( 'SITE_ANNOUNCEMENTS_PLUGIN_FILE' ) ? plugin_basename( SITE_ANNOUNCEMENTS_PLUGIN_FILE ) : 'site-announcements/site-announcements.php';
    if ( ! is_array( $hook_extra ) || empty( $hook_extra['plugin'] ) || $plugin_file !== $hook_extra['plugin'] ) {
        return $source;
    }

    $desired = trailingslashit( $remote_source ) . dirname( $plugin_file );
    if ( untrailingslashit( $source ) === untrailingslashit( $desired ) ) {
        return $source;
    }

    if ( is_dir( $source ) && ! file_exists( $desired ) && @rename( $source, $desired ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
        return trailingslashit( $desired );
    }

    return $source;
}

/**
 * Clear the cached release when an administrator clicks "Check Again".
 */
add_action( 'admin_init', 'site_announcements_maybe_clear_update_cache' );
function site_announcements_maybe_clear_update_cache() {
    if ( isset( $_GET['force-check'] ) && current_user_can( 'update_plugins' ) ) {
        delete_site_transient( SITE_ANNOUNCEMENTS_RELEASE_CACHE_KEY );
    }
}
