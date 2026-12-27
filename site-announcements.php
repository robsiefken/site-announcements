<?php
/**
 * Plugin Name:       Site Announcements
 * Plugin URI:        https://github.com/robsiefken/site-announcements
 * Description:       Show a popup announcement banner across the site. Turn it on or off, add a title and rich text message, and set a date and time when it turns off automatically.
 * Version:           1.1.1
 * Author:            Swedish Institute
 * Update URI:        https://github.com/robsiefken/site-announcements
 * Text Domain:       site-announcements
 * Requires at least: 5.8
 * Requires PHP:      7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'SITE_ANNOUNCEMENTS_VERSION', '1.1.1' );
define( 'SITE_ANNOUNCEMENTS_PLUGIN_FILE', __FILE__ );
define( 'SITE_ANNOUNCEMENTS_OPTION', 'site_announcements_settings' );
define( 'SITE_ANNOUNCEMENTS_CAP', 'manage_site_announcements' );

require_once __DIR__ . '/includes/updater.php';

/**
 * Default announcement settings.
 */
function site_announcements_default_settings() {
    return array(
        'enabled'    => false,
        'title'      => '',
        'message'    => '',
        'expires_at' => '',
    );
}

/**
 * Get the saved announcement settings with safe defaults.
 */
function site_announcements_get_settings() {
    $settings = wp_parse_args( (array) get_option( SITE_ANNOUNCEMENTS_OPTION, array() ), site_announcements_default_settings() );
    $settings['enabled'] = ! empty( $settings['enabled'] );

    return $settings;
}

/**
 * Add the management capability to administrators and shop managers.
 */
function site_announcements_add_caps() {
    foreach ( array( 'administrator', 'shop_manager' ) as $role_name ) {
        $role = get_role( $role_name );
        if ( $role ) {
            $role->add_cap( SITE_ANNOUNCEMENTS_CAP );
        }
    }
}

/**
 * Run when the plugin is activated.
 */
function site_announcements_activate() {
    site_announcements_add_caps();
    add_option( SITE_ANNOUNCEMENTS_OPTION, site_announcements_default_settings(), '', false );
}
register_activation_hook( __FILE__, 'site_announcements_activate' );

/* Keep the capability in place for administrators and shop managers. */
add_action( 'admin_init', 'site_announcements_add_caps' );

/**
 * True when the announcement has a title or a message.
 */
function site_announcements_has_content( $settings ) {
    $text = html_entity_decode( wp_strip_all_tags( $settings['title'] . ' ' . $settings['message'] ), ENT_QUOTES, 'UTF-8' );
    $text = trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', $text ) );
    return '' !== $text;
}

/**
 * Parse the end date in the site timezone. Returns false for empty or invalid values.
 */
function site_announcements_parse_expiry( $value ) {
    if ( '' === $value ) {
        return false;
    }

    $expires = DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i', $value, wp_timezone() );
    if ( ! $expires || $expires->format( 'Y-m-d\TH:i' ) !== $value ) {
        return false;
    }

    return $expires;
}

/**
 * Unix timestamp for the end date in the site timezone, or 0 if no valid end date is set.
 */
function site_announcements_get_expiry_timestamp( $settings ) {
    $expires = site_announcements_parse_expiry( $settings['expires_at'] );
    return $expires ? $expires->getTimestamp() : 0;
}

/**
 * True when the popup should show on the site right now.
 */
function site_announcements_is_active( $settings = null ) {
    if ( null === $settings ) {
        $settings = site_announcements_get_settings();
    }

    if ( empty( $settings['enabled'] ) || ! site_announcements_has_content( $settings ) ) {
        return false;
    }

    $expires = site_announcements_get_expiry_timestamp( $settings );
    if ( $expires && $expires <= time() ) {
        return false;
    }

    return true;
}

/**
 * Public REST endpoint with the current announcement state.
 * The response is not cached, so changes and expiry apply right away.
 */
add_action( 'rest_api_init', 'site_announcements_register_rest_routes' );
function site_announcements_register_rest_routes() {
    register_rest_route(
        'site-announcements/v1',
        '/current',
        array(
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => 'site_announcements_rest_current',
            'permission_callback' => '__return_true',
        )
    );
}

function site_announcements_rest_current() {
    $settings = site_announcements_get_settings();
    $active   = site_announcements_is_active( $settings );
    $data     = array(
        'active'  => $active,
        'title'   => '',
        'message' => '',
    );

    if ( $active ) {
        $data['title']   = $settings['title'];
        $data['message'] = wp_kses_post( wpautop( $settings['message'] ) );
    }

    $response = new WP_REST_Response( $data, 200 );
    $response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private' );

    return $response;
}

/**
 * Load the popup styles and script on the front end.
 * The script reads the current state from the REST endpoint.
 */
add_action( 'wp_enqueue_scripts', 'site_announcements_enqueue_assets' );
function site_announcements_enqueue_assets() {
    wp_enqueue_style(
        'site-announcements',
        plugin_dir_url( __FILE__ ) . 'assets/site-announcements.css',
        array(),
        SITE_ANNOUNCEMENTS_VERSION
    );
    wp_enqueue_script(
        'site-announcements',
        plugin_dir_url( __FILE__ ) . 'assets/site-announcements.js',
        array(),
        SITE_ANNOUNCEMENTS_VERSION,
        true
    );
    wp_localize_script(
        'site-announcements',
        'siteAnnouncementsConfig',
        array(
            'endpoint' => esc_url_raw( rest_url( 'site-announcements/v1/current' ) ),
        )
    );
}

/**
 * Add the Site Announcements menu item.
 */
add_action( 'admin_menu', 'site_announcements_admin_menu' );
function site_announcements_admin_menu() {
    add_menu_page(
        __( 'Site Announcements', 'site-announcements' ),
        __( 'Site Announcements', 'site-announcements' ),
        SITE_ANNOUNCEMENTS_CAP,
        'site-announcements',
        'site_announcements_render_admin_page',
        'dashicons-megaphone',
        26
    );
}

/**
 * Load admin styles and the rich text editor on the plugin page only.
 */
add_action( 'admin_enqueue_scripts', 'site_announcements_admin_assets' );
function site_announcements_admin_assets( $hook ) {
    if ( 'toplevel_page_site-announcements' !== $hook ) {
        return;
    }

    wp_enqueue_style(
        'site-announcements-admin',
        plugin_dir_url( __FILE__ ) . 'assets/admin.css',
        array(),
        (string) filemtime( plugin_dir_path( __FILE__ ) . 'assets/admin.css' )
    );
    wp_enqueue_editor();
}

/**
 * Save the announcement settings.
 */
add_action( 'admin_post_site_announcements_save', 'site_announcements_handle_save' );
function site_announcements_handle_save() {
    if ( ! current_user_can( SITE_ANNOUNCEMENTS_CAP ) ) {
        wp_die(
            esc_html__( 'You do not have permission to update announcements.', 'site-announcements' ),
            '',
            array( 'response' => 403 )
        );
    }

    check_admin_referer( 'site_announcements_save', 'site_announcements_nonce' );

    $existing = site_announcements_get_settings();
    $input    = array();
    if ( isset( $_POST['site_announcements'] ) && is_array( $_POST['site_announcements'] ) ) {
        $input = wp_unslash( $_POST['site_announcements'] );
    }

    $enabled     = ! empty( $input['enabled'] );
    $title       = isset( $input['title'] ) ? sanitize_text_field( $input['title'] ) : '';
    $message     = isset( $input['message'] ) ? wp_kses_post( $input['message'] ) : '';
    $raw_expires = isset( $input['expires_at'] ) ? sanitize_text_field( $input['expires_at'] ) : '';
    $expires_at  = '';
    $notice      = 'saved';

    if ( '' !== $raw_expires ) {
        $expires = site_announcements_parse_expiry( $raw_expires );
        if ( $expires ) {
            $expires_at = $expires->format( 'Y-m-d\TH:i' );
        } else {
            $expires_at = $existing['expires_at'];
            $notice     = 'invalid-date';
        }
    }

    $settings = array(
        'enabled'    => $enabled,
        'title'      => $title,
        'message'    => $message,
        'expires_at' => $expires_at,
    );

    if ( $enabled && ! site_announcements_has_content( $settings ) ) {
        $settings['enabled'] = false;
        $notice              = 'empty';
    }

    update_option( SITE_ANNOUNCEMENTS_OPTION, $settings, false );

    $redirect = add_query_arg(
        array(
            'page'                    => 'site-announcements',
            'site-announcements-notice' => $notice,
        ),
        admin_url( 'admin.php' )
    );
    wp_safe_redirect( $redirect );
    exit;
}

/**
 * Render the Site Announcements settings page.
 */
function site_announcements_render_admin_page() {
    if ( ! current_user_can( SITE_ANNOUNCEMENTS_CAP ) ) {
        wp_die(
            esc_html__( 'You do not have permission to update announcements.', 'site-announcements' ),
            '',
            array( 'response' => 403 )
        );
    }

    $settings = site_announcements_get_settings();
    $expires  = site_announcements_get_expiry_timestamp( $settings );
    $active   = site_announcements_is_active( $settings );
    $expired  = ! empty( $settings['enabled'] ) && $expires && $expires <= time();
    $notice   = isset( $_GET['site-announcements-notice'] ) ? sanitize_key( wp_unslash( $_GET['site-announcements-notice'] ) ) : '';

    $status_label = __( 'Off', 'site-announcements' );
    $status_class = 'is-off';
    if ( $active ) {
        $status_label = __( 'Showing on the site', 'site-announcements' );
        $status_class = 'is-active';
    } elseif ( $expired ) {
        $status_label = __( 'Ended – hidden', 'site-announcements' );
        $status_class = 'is-ended';
    }
    ?>
    <div class="wrap site-announcements-admin">
        <h1>
            <span class="dashicons dashicons-megaphone" aria-hidden="true"></span>
            <?php esc_html_e( 'Site Announcements', 'site-announcements' ); ?>
        </h1>

        <?php if ( 'saved' === $notice ) : ?>
            <div class="notice notice-success"><p><?php esc_html_e( 'Announcement settings saved.', 'site-announcements' ); ?></p></div>
        <?php elseif ( 'empty' === $notice ) : ?>
            <div class="notice notice-warning"><p><?php esc_html_e( 'The title and message are empty, so the announcement was turned off.', 'site-announcements' ); ?></p></div>
        <?php elseif ( 'invalid-date' === $notice ) : ?>
            <div class="notice notice-warning"><p><?php esc_html_e( 'The end date was not valid. The previous end date was kept.', 'site-announcements' ); ?></p></div>
        <?php endif; ?>

        <div class="site-announcements-status <?php echo esc_attr( $status_class ); ?>">
            <div>
                <strong><?php esc_html_e( 'Status:', 'site-announcements' ); ?></strong>
                <span class="site-announcements-badge <?php echo esc_attr( $status_class ); ?>"><?php echo esc_html( $status_label ); ?></span>
                <?php if ( $active && $expires ) : ?>
                    <span class="site-announcements-turns-off">
                        <?php
                        echo esc_html(
                            sprintf(
                                /* translators: %s: date and time when the announcement turns off. */
                                __( 'Turns off %s (site time).', 'site-announcements' ),
                                wp_date( 'M j, Y g:i a', $expires )
                            )
                        );
                        ?>
                    </span>
                <?php elseif ( $active ) : ?>
                    <span class="site-announcements-turns-off"><?php esc_html_e( 'No end date set. The popup stays on until you turn it off.', 'site-announcements' ); ?></span>
                <?php elseif ( $expired ) : ?>
                    <span class="site-announcements-turns-off">
                        <?php
                        echo esc_html(
                            sprintf(
                                /* translators: %s: date and time when the announcement ended. */
                                __( 'Ended %s (site time). The popup is hidden. Turn it off or choose a new end date.', 'site-announcements' ),
                                wp_date( 'M j, Y g:i a', $expires )
                            )
                        );
                        ?>
                    </span>
                <?php else : ?>
                    <span class="site-announcements-turns-off"><?php esc_html_e( 'The popup is off.', 'site-announcements' ); ?></span>
                <?php endif; ?>
            </div>
            <div class="site-announcements-site-time">
                <?php
                echo esc_html(
                    sprintf(
                        /* translators: 1: site timezone, 2: current site date and time. */
                        __( 'Site time: %1$s (%2$s)', 'site-announcements' ),
                        wp_timezone_string(),
                        wp_date( 'M j, Y g:i a' )
                    )
                );
                ?>
            </div>
        </div>

        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="site-announcements-form">
            <input type="hidden" name="action" value="site_announcements_save">
            <?php wp_nonce_field( 'site_announcements_save', 'site_announcements_nonce' ); ?>

            <div class="site-announcements-field site-announcements-toggle">
                <label class="site-announcements-switch" for="site_announcements_enabled">
                    <input type="checkbox" id="site_announcements_enabled" name="site_announcements[enabled]" value="1" <?php checked( ! empty( $settings['enabled'] ) ); ?>>
                    <span><?php esc_html_e( 'Show the announcement popup on the site', 'site-announcements' ); ?></span>
                </label>
                <p class="description"><?php esc_html_e( 'Turn this off to hide the popup right away.', 'site-announcements' ); ?></p>
            </div>

            <div class="site-announcements-field">
                <label for="site_announcements_title"><?php esc_html_e( 'Title', 'site-announcements' ); ?></label>
                <input type="text" id="site_announcements_title" name="site_announcements[title]" value="<?php echo esc_attr( $settings['title'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Announcement title', 'site-announcements' ); ?>">
                <p class="description"><?php esc_html_e( 'Shown at the top of the popup. Leave empty to show the message only.', 'site-announcements' ); ?></p>
            </div>

            <div class="site-announcements-field">
                <label for="site_announcements_message"><?php esc_html_e( 'Message', 'site-announcements' ); ?></label>
                <?php
                wp_editor(
                    $settings['message'],
                    'site_announcements_message',
                    array(
                        'textarea_name' => 'site_announcements[message]',
                        'textarea_rows' => 10,
                        'media_buttons' => false,
                        'teeny'         => false,
                        'quicktags'     => true,
                    )
                );
                ?>
                <p class="description"><?php esc_html_e( 'Use the editor to add text, links, and formatting.', 'site-announcements' ); ?></p>
            </div>

            <div class="site-announcements-field">
                <label for="site_announcements_expires_at"><?php esc_html_e( 'Automatically turn off', 'site-announcements' ); ?></label>
                <input type="datetime-local" id="site_announcements_expires_at" name="site_announcements[expires_at]" value="<?php echo esc_attr( $settings['expires_at'] ); ?>">
                <p class="description">
                    <?php
                    echo esc_html(
                        sprintf(
                            /* translators: %s: site timezone. */
                            __( 'Select the date and time when the popup turns off automatically. Times use the site timezone (%s). Leave empty to keep it on until you turn it off.', 'site-announcements' ),
                            wp_timezone_string()
                        )
                    );
                    ?>
                </p>
            </div>

            <div class="site-announcements-submit">
                <button type="submit" class="button button-primary site-announcements-save"><?php esc_html_e( 'Save Announcement', 'site-announcements' ); ?></button>
                <p class="description"><?php esc_html_e( 'Administrators and Shop Managers can open and update this page.', 'site-announcements' ); ?></p>
            </div>
        </form>
    </div>
    <?php
}
