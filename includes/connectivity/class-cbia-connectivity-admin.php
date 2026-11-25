<?php
/**
 * Site administrator controls and a metadata-only audit view.
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class CBIA_Connectivity_Admin {
    public static function register(): void {
        add_action( 'admin_menu', array( self::class, 'menu' ), 30 );
        add_action( 'admin_init', array( self::class, 'settings' ) );
    }

    public static function menu(): void {
        $label = __( 'AI Connectivity', 'cbiastudio-blogflow-ai' );
        add_submenu_page( 'cbia', $label, $label, 'manage_options', 'cbia-connectivity', array( self::class, 'render' ) );
    }

    public static function settings(): void {
        register_setting( CBIA_Connectivity::OPTION, CBIA_Connectivity::OPTION, array(
            'type' => 'array',
            'sanitize_callback' => array( self::class, 'sanitize' ),
            'show_in_rest' => false,
            'default' => array(),
        ) );
    }

    public static function sanitize( $input ): array {
        $previous = CBIA_Connectivity::config();
        if ( ! current_user_can( 'manage_options' ) || ! is_array( $input ) ) {
            return $previous;
        }

        $clean = array( 'channels' => array(), 'readonly' => array(), 'grants' => array() );
        foreach ( CBIA_Connectivity::CHANNELS as $channel ) {
            $clean['channels'][ $channel ] = in_array( $input['channels'][ $channel ] ?? false, array( true, '1' ), true );
            // WordPress may apply the sanitizer again when creating the option.
            $clean['readonly'][ $channel ] = isset( $input['readonly'][ $channel ] )
                ? false !== $input['readonly'][ $channel ]
                : '1' !== ( $input['writes'][ $channel ] ?? '' );
        }

        foreach ( array_keys( CBIA_Connectivity::operations() ) as $name ) {
            $raw = $input['grants'][ $name ] ?? '';
            if ( '' === $raw || array() === $raw ) {
                continue;
            }
            if ( is_string( $raw ) && strlen( $raw ) <= 700 && preg_match( '/^\s*[1-9][0-9]*(?:\s*,\s*[1-9][0-9]*)*\s*$/D', $raw ) ) {
                $ids = array_unique( array_map( 'intval', explode( ',', $raw ) ) );
            } elseif ( is_array( $raw ) && array_is_list( $raw ) && count( $raw ) <= 200 && $raw === array_filter( $raw, 'is_int' ) ) {
                $ids = array_unique( $raw );
            } elseif ( is_string( $raw ) && '' === trim( $raw ) ) {
                continue;
            } else {
                add_settings_error( CBIA_Connectivity::OPTION, 'invalid_users', __( 'Enter comma-separated WordPress user IDs.', 'cbiastudio-blogflow-ai' ) );
                return $previous;
            }
            foreach ( $ids as $id ) {
                if ( $id < 1 || ! get_userdata( $id ) || ! is_user_member_of_blog( $id ) ) {
                    add_settings_error( CBIA_Connectivity::OPTION, 'unknown_user', __( 'Each user ID must belong to a member of this site.', 'cbiastudio-blogflow-ai' ) );
                    return $previous;
                }
            }
            $clean['grants'][ $name ] = array_values( $ids );
        }

        if ( in_array( true, $clean['channels'], true ) && empty( $previous['journal_ready'] ) ) {
            if ( ! CBIA_Connectivity_Journal::install() ) {
                add_settings_error( CBIA_Connectivity::OPTION, 'journal_unavailable', __( 'The operation journal could not be created.', 'cbiastudio-blogflow-ai' ) );
                return $previous;
            }
            $clean['journal_ready'] = true;
        } else {
            $clean['journal_ready'] = ! empty( $previous['journal_ready'] );
        }
        return $clean;
    }

    public static function render(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $config = CBIA_Connectivity::config();
        $labels = array( 'rest' => 'REST', 'abilities' => 'WordPress Abilities API / MCP Adapter', 'royal' => 'Royal MCP' );
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'AI Connectivity', 'cbiastudio-blogflow-ai' ); ?></h1>
            <?php settings_errors(); ?>
            <form method="post" action="options.php">
                <?php settings_fields( CBIA_Connectivity::OPTION ); ?>
                <h2><?php esc_html_e( 'Integrations', 'cbiastudio-blogflow-ai' ); ?></h2>
                <p><?php esc_html_e( 'Enable each integration and grant specific tools to WordPress users. Write access is a separate switch for each integration.', 'cbiastudio-blogflow-ai' ); ?></p>
                <?php foreach ( $labels as $channel => $label ) : ?>
                    <fieldset>
                        <legend><strong><?php echo esc_html( $label ); ?></strong></legend>
                        <label>
                            <input type="checkbox" name="cbia_connectivity[channels][<?php echo esc_attr( $channel ); ?>]" value="1" <?php checked( ! empty( $config['channels'][ $channel ] ) ); ?>>
                            <?php esc_html_e( 'Enabled', 'cbiastudio-blogflow-ai' ); ?>
                        </label>
                        <label>
                            <input type="checkbox" name="cbia_connectivity[writes][<?php echo esc_attr( $channel ); ?>]" value="1" <?php checked( false === ( $config['readonly'][ $channel ] ?? true ) ); ?>>
                            <?php esc_html_e( 'Allow write and paid operations', 'cbiastudio-blogflow-ai' ); ?>
                        </label>
                    </fieldset>
                <?php endforeach; ?>
                <h2><?php esc_html_e( 'Tool permissions', 'cbiastudio-blogflow-ai' ); ?></h2>
                <p><?php esc_html_e( 'Enter comma-separated WordPress user IDs. Empty fields deny the tool to everyone. Existing WordPress permissions still apply.', 'cbiastudio-blogflow-ai' ); ?></p>
                <table class="widefat striped">
                    <thead><tr><th scope="col"><?php esc_html_e( 'Tool', 'cbiastudio-blogflow-ai' ); ?></th><th scope="col"><?php esc_html_e( 'Access', 'cbiastudio-blogflow-ai' ); ?></th><th scope="col"><?php esc_html_e( 'Allowed user IDs', 'cbiastudio-blogflow-ai' ); ?></th></tr></thead>
                    <tbody>
                        <?php foreach ( CBIA_Connectivity::operations() as $name => $operation ) : ?>
                            <tr>
                                <th scope="row"><label for="<?php echo esc_attr( 'cbia-connect-' . $name ); ?>"><?php echo esc_html( $operation['label'] ); ?></label></th>
                                <td><?php echo $operation['read'] ? esc_html__( 'Read', 'cbiastudio-blogflow-ai' ) : esc_html__( 'Write / paid', 'cbiastudio-blogflow-ai' ); ?></td>
                                <td><input type="text" id="<?php echo esc_attr( 'cbia-connect-' . $name ); ?>" name="cbia_connectivity[grants][<?php echo esc_attr( $name ); ?>]" value="<?php echo esc_attr( implode( ', ', $config['grants'][ $name ] ?? array() ) ); ?>" maxlength="700"></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php submit_button(); ?>
            </form>
            <?php if ( ! empty( $config['journal_ready'] ) ) : ?>
                <h2><?php esc_html_e( 'Recent operations', 'cbiastudio-blogflow-ai' ); ?></h2>
                <table class="widefat striped">
                    <thead><tr><th scope="col"><?php esc_html_e( 'UTC time', 'cbiastudio-blogflow-ai' ); ?></th><th scope="col"><?php esc_html_e( 'User ID', 'cbiastudio-blogflow-ai' ); ?></th><th scope="col"><?php esc_html_e( 'Integration', 'cbiastudio-blogflow-ai' ); ?></th><th scope="col"><?php esc_html_e( 'Tool', 'cbiastudio-blogflow-ai' ); ?></th><th scope="col"><?php esc_html_e( 'Status', 'cbiastudio-blogflow-ai' ); ?></th></tr></thead>
                    <tbody>
                        <?php foreach ( CBIA_Connectivity_Journal::recent() as $row ) : ?>
                            <tr>
                                <td><?php echo esc_html( $row['recorded_at'] ); ?></td>
                                <td><?php echo esc_html( $row['user_id'] ); ?></td>
                                <td><?php echo esc_html( $row['channel'] ); ?></td>
                                <td><?php echo esc_html( $row['operation'] ); ?></td>
                                <td><?php echo esc_html( $row['status'] ); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }
}
