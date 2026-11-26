<?php
/** View rendered by the BlogFlow admin router. */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$cbia_config = CBIA_Connectivity::config();
$cbia_connectors = CBIA_Connectivity_Admin::connectors();
$cbia_groups = CBIA_Connectivity_Catalog::groups();
$cbia_grouped = array_fill_keys( array_keys( $cbia_groups ), array() );
$cbia_modes = array(
    'read' => __( 'Read', 'cbiastudio-blogflow-ai' ),
    'write' => __( 'Write', 'cbiastudio-blogflow-ai' ),
    'publish' => __( 'Publish and schedule', 'cbiastudio-blogflow-ai' ),
    'paid' => __( 'May incur charges', 'cbiastudio-blogflow-ai' ),
);
$cbia_statuses = array(
    'completed' => __( 'Completed', 'cbiastudio-blogflow-ai' ),
    'failed' => __( 'Failed', 'cbiastudio-blogflow-ai' ),
    'started' => __( 'Started', 'cbiastudio-blogflow-ai' ),
    'uncertain' => __( 'Result uncertain', 'cbiastudio-blogflow-ai' ),
);
$cbia_operations = CBIA_Connectivity::operations();
$cbia_exposed = array_map( array( CBIA_Connectivity::class, 'exposed' ), array_combine( array_keys( $cbia_connectors ), array_keys( $cbia_connectors ) ) );
$cbia_grants = array_intersect_key( $cbia_config['grants'] ?? array(), $cbia_operations );
foreach ( $cbia_operations as $cbia_name => $cbia_operation ) {
    $cbia_grouped[ CBIA_Connectivity_Catalog::group( $cbia_name ) ][ $cbia_name ] = $cbia_operation;
}
$cbia_recent = ! empty( $cbia_config['journal_ready'] ) ? CBIA_Connectivity_Journal::recent() : array();
$cbia_activity = array();
foreach ( $cbia_recent as $cbia_row ) {
    if ( 'completed' === $cbia_row['status'] ) {
        $cbia_activity[ $cbia_row['channel'] ] ??= $cbia_row['recorded_at'];
    }
}

$cbia_audit_channel = isset( $_GET['cbia_channel'] ) && is_string( $_GET['cbia_channel'] ) ? sanitize_key( wp_unslash( $_GET['cbia_channel'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only audit filter.
$cbia_audit_status = isset( $_GET['cbia_outcome'] ) && is_string( $_GET['cbia_outcome'] ) ? sanitize_key( wp_unslash( $_GET['cbia_outcome'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only audit filter.
$cbia_audit_channel = isset( $cbia_connectors[ $cbia_audit_channel ] ) ? $cbia_audit_channel : '';
$cbia_audit_status = isset( $cbia_statuses[ $cbia_audit_status ] ) ? $cbia_audit_status : '';
$cbia_audit_rows = ( $cbia_audit_channel || $cbia_audit_status ) && ! empty( $cbia_config['journal_ready'] )
    ? CBIA_Connectivity_Journal::recent( $cbia_audit_channel, $cbia_audit_status ) : $cbia_recent;
$cbia_usertime = static fn( $utc ) => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $utc . ' UTC' ) );
?>
<div class="cbia-connectivity" id="cbia-connectivity">
    <header class="cbia-connectivity-header">
        <h1><?php esc_html_e( 'AI Connectivity', 'cbiastudio-blogflow-ai' ); ?></h1>
        <p><?php esc_html_e( 'Connect your tools to BlogFlow and choose who can read, edit, publish or use paid AI.', 'cbiastudio-blogflow-ai' ); ?></p>
        <nav aria-label="<?php esc_attr_e( 'Connectivity sections', 'cbiastudio-blogflow-ai' ); ?>">
            <a href="#cbia-connect-connections"><?php esc_html_e( 'Connections', 'cbiastudio-blogflow-ai' ); ?></a>
            <a href="#cbia-connect-permissions"><?php esc_html_e( 'Permissions', 'cbiastudio-blogflow-ai' ); ?></a>
            <a href="#cbia-connect-tools"><?php esc_html_e( 'Tools', 'cbiastudio-blogflow-ai' ); ?></a>
            <a href="#cbia-connect-activity"><?php esc_html_e( 'Activity', 'cbiastudio-blogflow-ai' ); ?></a>
        </nav>
    </header>
    <?php settings_errors( CBIA_Connectivity::OPTION ); ?>
    <form method="post" action="options.php" id="cbia-connect-form">
        <?php settings_fields( CBIA_Connectivity::OPTION ); ?>
        <input type="hidden" name="cbia_connectivity[grants_json]" value="<?php echo esc_attr( wp_json_encode( (object) $cbia_grants ) ); ?>" data-grants>
        <section class="cbia-connect-block" id="cbia-connect-connections" aria-labelledby="cbia-connect-connections-title">
            <div class="cbia-section-header"><h2 id="cbia-connect-connections-title"><?php esc_html_e( 'Connections', 'cbiastudio-blogflow-ai' ); ?></h2></div>
            <p><?php esc_html_e( 'Turn on the connector your client uses. A local check verifies setup without using provider APIs.', 'cbiastudio-blogflow-ai' ); ?></p>
            <div class="cbia-connect-connectors">
                <?php foreach ( $cbia_connectors as $cbia_channel => $cbia_connector ) : ?>
                    <?php $cbia_on = ! empty( $cbia_config['channels'][ $cbia_channel ] ); ?>
                    <article class="cbia-connect-panel" data-channel="<?php echo esc_attr( $cbia_channel ); ?>">
                        <div class="cbia-connect-row">
                            <span aria-hidden="true" class="cbia-connect-icon dashicons <?php echo esc_attr( $cbia_connector['icon'] ); ?>"></span>
                            <div class="cbia-connect-grow">
                                <h3><?php echo esc_html( $cbia_connector['name'] ); ?></h3>
                                <p><?php echo esc_html( $cbia_connector['summary'] ); ?></p>
                            </div>
                            <span data-channel-status class="cbia-connect-badge <?php echo $cbia_on ? 'is-on' : ''; ?>">
                                <?php echo $cbia_on ? esc_html__( 'Enabled', 'cbiastudio-blogflow-ai' ) : esc_html__( 'Disabled', 'cbiastudio-blogflow-ai' ); ?>
                            </span>
                            <label class="cbia-connect-switch">
                                <input data-mode="read" type="checkbox" role="switch" name="cbia_connectivity[channels][<?php echo esc_attr( $cbia_channel ); ?>]" value="1" <?php checked( $cbia_on ); ?>>
                                <span><?php esc_html_e( 'Enable', 'cbiastudio-blogflow-ai' ); ?></span>
                                <span class="screen-reader-text"><?php echo esc_html( $cbia_connector['name'] ); ?></span>
                            </label>
                        </div>
                        <div class="cbia-connect-meta">
                            <?php
                            $cbia_count = count( $cbia_exposed[ $cbia_channel ] );
                            /* translators: %s: number of tools. */
                            printf( esc_html( _n( '%s tool with grants', '%s tools with grants', $cbia_count, 'cbiastudio-blogflow-ai' ) ), esc_html( number_format_i18n( $cbia_count ) ) );
                            ?>
                            <span>·</span>
                            <?php
                            if ( isset( $cbia_activity[ $cbia_channel ] ) ) {
                                /* translators: %s: last successful external operation time. */
                                printf( esc_html__( 'Recent activity on %s', 'cbiastudio-blogflow-ai' ), esc_html( $cbia_usertime( $cbia_activity[ $cbia_channel ] ) ) );
                            } else {
                                esc_html_e( 'No recent external activity', 'cbiastudio-blogflow-ai' );
                            }
                            ?>
                        </div>
                        <details>
                            <summary><?php esc_html_e( 'Permissions and connection instructions', 'cbiastudio-blogflow-ai' ); ?></summary>
                            <div class="cbia-connect-details">
                                <div class="cbia-connect-modes">
                                    <?php foreach ( array( 'write' => 'writes', 'publish' => 'publish', 'paid' => 'paid' ) as $cbia_mode => $cbia_field ) : ?>
                                        <?php $cbia_mode_on = 'write' === $cbia_mode ? false === ( $cbia_config['readonly'][ $cbia_channel ] ?? true ) : ! empty( $cbia_config[ $cbia_field ][ $cbia_channel ] ); ?>
                                        <label class="cbia-connect-switch">
                                            <input data-mode="<?php echo esc_attr( $cbia_mode ); ?>" type="checkbox" role="switch" name="cbia_connectivity[<?php echo esc_attr( $cbia_field ); ?>][<?php echo esc_attr( $cbia_channel ); ?>]" value="1" <?php checked( $cbia_mode_on ); ?>>
                                            <span><?php echo esc_html( $cbia_modes[ $cbia_mode ] ); ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                                <p><?php echo esc_html( $cbia_connector['help'] ); ?></p>
                                <code class="cbia-connect-endpoint" dir="ltr"><?php echo esc_html( $cbia_connector['url'] ); ?></code>
                                <button class="button" type="button" data-check="<?php echo esc_attr( $cbia_channel ); ?>"><?php esc_html_e( 'Check saved connection', 'cbiastudio-blogflow-ai' ); ?></button>
                                <p class="cbia-connect-result" data-check-result aria-live="polite"></p>
                            </div>
                        </details>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="cbia-connect-block" id="cbia-connect-permissions" aria-labelledby="cbia-connect-permissions-title">
            <div class="cbia-section-header"><h2 id="cbia-connect-permissions-title"><?php esc_html_e( 'Permissions', 'cbiastudio-blogflow-ai' ); ?></h2></div>
            <p><?php esc_html_e( 'Select users, then choose the tools they can use. WordPress roles, post permissions and connector limits still apply.', 'cbiastudio-blogflow-ai' ); ?></p>
            <div class="cbia-connect-permission-layout">
                <div class="cbia-connect-panel">
                    <h3><?php esc_html_e( 'WordPress users', 'cbiastudio-blogflow-ai' ); ?></h3>
                    <label for="cbia-connect-user-search"><?php esc_html_e( 'Search by name or username', 'cbiastudio-blogflow-ai' ); ?></label>
                    <input id="cbia-connect-user-search" data-user-search type="search" maxlength="100" autocomplete="off">
                    <label for="cbia-connect-user-role"><?php esc_html_e( 'Role', 'cbiastudio-blogflow-ai' ); ?></label>
                    <select id="cbia-connect-user-role" data-user-role>
                        <option value=""><?php esc_html_e( 'All roles', 'cbiastudio-blogflow-ai' ); ?></option>
                        <?php foreach ( wp_roles()->get_names() as $cbia_role => $cbia_role_name ) : ?>
                            <option value="<?php echo esc_attr( $cbia_role ); ?>"><?php echo esc_html( translate_user_role( $cbia_role_name ) ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div data-user-results class="cbia-connect-user-results" aria-live="polite"></div>
                    <div data-user-selected class="cbia-connect-user-selected"></div>
                </div>
                <div class="cbia-connect-panel">
                    <h3><?php esc_html_e( 'Quick permissions', 'cbiastudio-blogflow-ai' ); ?></h3>
                    <p><?php esc_html_e( 'A profile replaces the grants for the selected users only. You can refine it below before saving.', 'cbiastudio-blogflow-ai' ); ?></p>
                    <div class="cbia-connect-profiles">
                        <button type="button" class="button" data-profile="read"><?php esc_html_e( 'Read only', 'cbiastudio-blogflow-ai' ); ?></button>
                        <button type="button" class="button" data-profile="editorial"><?php esc_html_e( 'Editorial work without charges', 'cbiastudio-blogflow-ai' ); ?></button>
                        <button type="button" class="button" data-profile="publish"><?php esc_html_e( 'Content management and publishing', 'cbiastudio-blogflow-ai' ); ?></button>
                        <button type="button" class="button" data-profile="paid"><?php esc_html_e( 'AI generation', 'cbiastudio-blogflow-ai' ); ?></button>
                        <button type="button" class="button" data-profile="custom"><?php esc_html_e( 'Custom', 'cbiastudio-blogflow-ai' ); ?></button>
                    </div>
                    <p class="cbia-connect-preview" data-permission-preview aria-live="polite"></p>
                </div>
            </div>
            <div id="cbia-connect-advanced">
                <?php foreach ( $cbia_grouped as $cbia_group => $cbia_items ) : ?>
                    <?php if ( ! $cbia_items ) { continue; } ?>
                    <details class="cbia-connect-panel cbia-connect-permission-group" data-group>
                        <summary><?php echo esc_html( $cbia_groups[ $cbia_group ] ); ?> <span class="cbia-connect-badge"><?php echo esc_html( number_format_i18n( count( $cbia_items ) ) ); ?></span></summary>
                        <div class="cbia-connect-details">
                            <div class="cbia-connect-group-actions">
                                <button type="button" class="button" data-group-toggle="1"><?php esc_html_e( 'Select all', 'cbiastudio-blogflow-ai' ); ?></button>
                                <button type="button" class="button" data-group-toggle="0"><?php esc_html_e( 'Clear group', 'cbiastudio-blogflow-ai' ); ?></button>
                            </div>
                            <?php foreach ( $cbia_items as $cbia_name => $cbia_operation ) : ?>
                                <?php $cbia_extra = CBIA_Connectivity_Catalog::extra_modes( $cbia_name ); ?>
                                <label class="cbia-connect-permission">
                                    <input type="checkbox" data-tool="<?php echo esc_attr( $cbia_name ); ?>" data-cap="<?php echo esc_attr( $cbia_operation['cap'] ); ?>"
                                        data-modes="<?php echo esc_attr( implode( ' ', array_merge( array( $cbia_operation['read'] ? 'read' : 'write' ), $cbia_extra ) ) ); ?>"
                                        data-available="<?php echo empty( $cbia_operation['available'] ) || ( $cbia_operation['available'] )() ? '1' : '0'; ?>">
                                    <span><?php echo esc_html( $cbia_operation['label'] ); ?></span>
                                    <span class="cbia-connect-meta" data-grant-count></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </details>
                <?php endforeach; ?>
            </div>
            <noscript><p><?php esc_html_e( 'Enable JavaScript to select users and save connector settings.', 'cbiastudio-blogflow-ai' ); ?></p></noscript>
            <p class="cbia-connect-save"><button type="submit" class="button button-primary" data-save disabled><?php esc_html_e( 'Save connection settings', 'cbiastudio-blogflow-ai' ); ?></button></p>
        </section>
    </form>

    <section class="cbia-connect-block" id="cbia-connect-tools" aria-labelledby="cbia-connect-tools-title">
        <div class="cbia-section-header"><h2 id="cbia-connect-tools-title"><?php esc_html_e( 'Tool catalog', 'cbiastudio-blogflow-ai' ); ?></h2></div>
        <p><?php esc_html_e( 'Each tool shows its access level, requirements and where it has active grants.', 'cbiastudio-blogflow-ai' ); ?></p>
        <?php foreach ( $cbia_grouped as $cbia_group => $cbia_items ) : ?>
            <?php if ( ! $cbia_items ) { continue; } ?>
            <details class="cbia-connect-panel">
                <summary><?php echo esc_html( $cbia_groups[ $cbia_group ] ); ?></summary>
                <div class="cbia-connect-details">
                    <?php foreach ( $cbia_items as $cbia_name => $cbia_operation ) : ?>
                        <div class="cbia-connect-tool">
                            <h3><?php echo esc_html( $cbia_operation['label'] ); ?></h3>
                            <p><?php echo esc_html( $cbia_operation['description'] ); ?></p>
                            <div class="cbia-connect-badges">
                                <?php foreach ( array_merge( array( $cbia_operation['read'] ? 'read' : 'write' ), CBIA_Connectivity_Catalog::extra_modes( $cbia_name ) ) as $cbia_mode ) : ?>
                                    <span class="cbia-connect-badge <?php echo 'paid' === $cbia_mode ? 'is-warning' : ''; ?>"><?php echo esc_html( $cbia_modes[ $cbia_mode ] ); ?></span>
                                <?php endforeach; ?>
                                <?php if ( str_starts_with( $cbia_name, 'editorial-settings' ) ) : ?>
                                    <span class="cbia-connect-badge"><?php esc_html_e( 'Pro license required', 'cbiastudio-blogflow-ai' ); ?></span>
                                <?php elseif ( str_starts_with( $cbia_name, 'editorial-' ) ) : ?>
                                    <span class="cbia-connect-badge"><?php esc_html_e( 'Active Editorial and Pro license required', 'cbiastudio-blogflow-ai' ); ?></span>
                                <?php elseif ( in_array( $cbia_name, array( 'image-fill-pending', 'oldposts-refresh-seo', 'oldposts-status', 'oldposts-optimize-title' ), true ) ) : ?>
                                    <span class="cbia-connect-badge"><?php esc_html_e( 'Pro edition required', 'cbiastudio-blogflow-ai' ); ?></span>
                                <?php endif; ?>
                                <?php foreach ( $cbia_connectors as $cbia_channel => $cbia_connector ) : ?>
                                    <?php if ( isset( $cbia_exposed[ $cbia_channel ][ $cbia_name ] ) ) : ?>
                                        <span class="cbia-connect-badge is-on"><?php echo esc_html( $cbia_connector['name'] ); ?></span>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                            <code dir="ltr"><?php echo esc_html( $cbia_name ); ?></code>
                        </div>
                    <?php endforeach; ?>
                </div>
            </details>
        <?php endforeach; ?>
    </section>

    <section class="cbia-connect-block" id="cbia-connect-activity" aria-labelledby="cbia-connect-activity-title">
        <div class="cbia-section-header"><h2 id="cbia-connect-activity-title"><?php esc_html_e( 'Activity and audit', 'cbiastudio-blogflow-ai' ); ?></h2></div>
        <form method="get" class="cbia-connect-filters" action="<?php echo esc_url( admin_url( 'admin.php' ) . '#cbia-connect-activity' ); ?>">
            <input type="hidden" name="page" value="cbia"><input type="hidden" name="tab" value="connectivity">
            <label><?php esc_html_e( 'Connector', 'cbiastudio-blogflow-ai' ); ?>
                <select name="cbia_channel">
                    <option value=""><?php esc_html_e( 'All connectors', 'cbiastudio-blogflow-ai' ); ?></option>
                    <?php foreach ( $cbia_connectors as $cbia_channel => $cbia_connector ) : ?>
                        <option value="<?php echo esc_attr( $cbia_channel ); ?>" <?php selected( $cbia_audit_channel, $cbia_channel ); ?>><?php echo esc_html( $cbia_connector['name'] ); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label><?php esc_html_e( 'Result', 'cbiastudio-blogflow-ai' ); ?>
                <select name="cbia_outcome">
                    <option value=""><?php esc_html_e( 'All results', 'cbiastudio-blogflow-ai' ); ?></option>
                    <?php foreach ( $cbia_statuses as $cbia_status => $cbia_label ) : ?>
                        <option value="<?php echo esc_attr( $cbia_status ); ?>" <?php selected( $cbia_audit_status, $cbia_status ); ?>><?php echo esc_html( $cbia_label ); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="button" type="submit"><?php esc_html_e( 'Filter', 'cbiastudio-blogflow-ai' ); ?></button>
        </form>
        <?php if ( ! $cbia_audit_rows ) : ?>
            <div class="cbia-connect-panel"><p><?php esc_html_e( 'No matching activity. Operations appear here after clients use BlogFlow tools.', 'cbiastudio-blogflow-ai' ); ?></p></div>
        <?php else : ?>
            <div class="cbia-usage-table-wrap cbia-connect-audit" tabindex="0" role="region" aria-label="<?php esc_attr_e( 'Recent operations', 'cbiastudio-blogflow-ai' ); ?>">
                <table class="cbia-usage-events-table">
                    <thead><tr>
                        <th scope="col"><?php esc_html_e( 'Date', 'cbiastudio-blogflow-ai' ); ?></th>
                        <th scope="col"><?php esc_html_e( 'User', 'cbiastudio-blogflow-ai' ); ?></th>
                        <th scope="col"><?php esc_html_e( 'Tool', 'cbiastudio-blogflow-ai' ); ?></th>
                        <th scope="col"><?php esc_html_e( 'Connector', 'cbiastudio-blogflow-ai' ); ?></th>
                        <th scope="col"><?php esc_html_e( 'Result', 'cbiastudio-blogflow-ai' ); ?></th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ( $cbia_audit_rows as $cbia_row ) : ?>
                            <?php $cbia_user = get_userdata( (int) $cbia_row['user_id'] ); ?>
                            <tr>
                                <td><?php echo esc_html( $cbia_usertime( $cbia_row['recorded_at'] ) ); ?></td>
                                <td><?php echo esc_html( $cbia_user ? $cbia_user->display_name : __( 'Removed user', 'cbiastudio-blogflow-ai' ) ); ?></td>
                                <td><?php echo esc_html( $cbia_operations[ $cbia_row['operation'] ]['label'] ?? $cbia_row['operation'] ); ?></td>
                                <td><?php echo esc_html( $cbia_connectors[ $cbia_row['channel'] ]['name'] ?? $cbia_row['channel'] ); ?></td>
                                <td><span class="cbia-connect-badge <?php echo 'completed' === $cbia_row['status'] ? 'is-on' : 'is-warning'; ?>"><?php echo esc_html( $cbia_statuses[ $cbia_row['status'] ] ?? $cbia_row['status'] ); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
