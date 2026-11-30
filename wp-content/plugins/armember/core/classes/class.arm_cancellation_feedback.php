<?php
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! class_exists( 'ARM_Cancellation_Feedback' ) ) {

    class ARM_Cancellation_Feedback {

        const arm_cf_feature_option    = 'arm_is_cancellation_feedback_feature';
        const arm_cf_settings_option   = 'arm_cancellation_feedback_settings';
        const arm_cf_defaults_flag     = 'arm_cancellation_feedback_defaults_installed';
        const arm_cf_other_reason_id   = 'other';
        const arm_cf_email_tag         = '{ARM_MESSAGE_CANCELLATION_REASON}';
        const arm_cf_max_reasons       = 50;
        const arm_cf_max_reason_length = 250;
        const arm_cf_max_other_length  = 250;
        const arm_cf_lock_ttl          = 120;

        var $arm_is_cancellation_feedback_feature = false;
        var $arm_cf_current_feedback = null;
        var $arm_cf_current_lock = '';
        var $arm_cf_validated_reasons = null;

        function __construct() {
            $is_feature = get_option( self::arm_cf_feature_option, 0 );
            $this->arm_is_cancellation_feedback_feature = ( $is_feature == '1' ) ? true : false;

            add_action( 'arm_update_feature_settings', array( $this, 'arm_cf_on_feature_activate' ), 10, 1 );
            add_filter( 'arm_change_advanced_email_communication_email_notification', array( $this, 'arm_cf_replace_email_tag' ), 10, 3 );

            if ( ! $this->arm_is_cancellation_feedback_feature ) {
                return;
            }

            add_action( 'admin_init', array( $this, 'arm_cf_maybe_install' ) );

            /* Admin: General Settings section + save */
            add_filter( 'arm_general_settings_section_filters', array( $this, 'arm_cf_settings_menu_link' ), 20, 1 );
            add_action( 'arm_after_global_settings_html', array( $this, 'arm_cf_settings_section_html' ), 20, 1 );
            add_action( 'wp_ajax_arm_update_global_settings', array( $this, 'arm_cf_validate_settings_request' ), 1 );
            add_filter( 'arm_before_update_global_settings', array( $this, 'arm_cf_save_settings' ), 20, 2 );
            add_action( 'admin_enqueue_scripts', array( $this, 'arm_cf_admin_assets' ), 20 );

            /* Admin: Common Messages */
            add_filter( 'arm_default_common_messages', array( $this, 'arm_cf_default_common_messages' ), 10, 1 );
            add_filter( 'add_common_settings_fields_for_translation', array( $this, 'arm_cf_common_messages_section' ), 10, 1 );
            add_filter( 'arm_add_new_section_titles_for_common_settings', array( $this, 'arm_cf_common_messages_section_title' ), 10, 1 );
            add_filter( 'arm_before_update_common_message_settings', array( $this, 'arm_cf_keep_common_messages' ), 10, 2 );

            /* Admin: Advanced Email Notification tag list */
            add_filter( 'arm_email_notification_shortcodes_outside', array( $this, 'arm_cf_email_tag_list' ), 10, 1 );
            add_filter( 'arm_admin_email_notification_shortcodes_outside', array( $this, 'arm_cf_email_tag_list' ), 10, 1 );

            /* Frontend */
            add_action( 'wp_enqueue_scripts', array( $this, 'arm_cf_front_assets' ), 20 );
            add_filter( 'do_shortcode_tag', array( $this, 'arm_cf_enqueue_on_shortcode' ), 10, 2 );
            add_action( 'wp_footer', array( $this, 'arm_cf_enqueue_with_core_script' ), 5 );

            /* Cancellation request: guard before the core handler (priority 10), observe its result. */
            add_action( 'wp_ajax_arm_cancel_membership', array( $this, 'arm_cf_before_cancel_membership' ), 1 );
            add_filter( 'arm_cancel_membership_modify_response_external', array( $this, 'arm_cf_cancel_response' ), 10, 4 );

            /* Admin: Manage Subscriptions -> Subscriptions grid row action */
            add_filter( 'arm_manage_subscription_grid_actions_outside', array( $this, 'arm_cf_subscription_grid_action' ), 10, 4 );
        }

        function arm_cf_default_reason_labels() {
            $labels = array(
                __( 'Too expensive', 'ARMember' ),
                __( 'I am no longer using the membership', 'ARMember' ),
                __( 'Missing features I need', 'ARMember' ),
                __( 'I found a better alternative', 'ARMember' ),
                __( 'Technical issues or other problems', 'ARMember' ),
            );
            return apply_filters( 'arm_cancellation_feedback_default_reasons', $labels );
        }
        
        function arm_cf_maybe_install_default_reasons() {
            if ( get_option( self::arm_cf_defaults_flag ) ) {
                return false;
            }
            $settings = get_option( self::arm_cf_settings_option, false );
            if ( false === $settings || ! is_array( $settings ) || ! isset( $settings['reasons'] ) ) {
                $reasons = array();
                foreach ( $this->arm_cf_default_reason_labels() as $label ) {
                    $label = $this->arm_cf_clean_label( $label );
                    if ( '' === $label ) {
                        continue;
                    }
                    $reasons[] = array(
                        'id'    => $this->arm_cf_generate_reason_id( $reasons ),
                        'label' => $label,
                    );
                }
                update_option( self::arm_cf_settings_option, array( 'reasons' => $reasons ), false );
            }
            update_option( self::arm_cf_defaults_flag, 1, true );
            return true;
        }

        /* Initial configuration: default reasons. */
        function arm_cf_install() {
            $this->arm_cf_maybe_install_default_reasons();
        }

        function arm_cf_maybe_install() {
            if ( ! get_option( self::arm_cf_defaults_flag ) ) {
                $this->arm_cf_install();
            }
        }

        function arm_cf_on_feature_activate( $posted = array() ) {
            $feature = isset( $posted['arm_features_options'] ) ? sanitize_text_field( $posted['arm_features_options'] ) : '';
            $status  = isset( $posted['arm_features_status'] ) ? intval( $posted['arm_features_status'] ) : 0;
            if ( self::arm_cf_feature_option === $feature && 1 === $status ) {
                $this->arm_cf_install();
            }
        }

        function arm_cf_clean_label( $label ) {
            $label = sanitize_text_field( wp_unslash( (string) $label ) );
            $label = trim( preg_replace( '/\s+/u', ' ', $label ) );
            if ( function_exists( 'mb_substr' ) ) {
                $label = mb_substr( $label, 0, self::arm_cf_max_reason_length );
            } else {
                $label = substr( $label, 0, self::arm_cf_max_reason_length );
            }
            return $label;
        }

        function arm_cf_compare_key( $label ) {
            $label = trim( preg_replace( '/\s+/u', ' ', (string) $label ) );
            return function_exists( 'mb_strtolower' ) ? mb_strtolower( $label, 'UTF-8' ) : strtolower( $label );
        }

        function arm_cf_generate_reason_id( $existing = array() ) {
            $used = array();
            foreach ( (array) $existing as $reason ) {
                if ( ! empty( $reason['id'] ) ) {
                    $used[ $reason['id'] ] = true;
                }
            }
            do {
                $id = 'cfr_' . strtolower( wp_generate_password( 10, false, false ) );
            } while ( isset( $used[ $id ] ) || self::arm_cf_other_reason_id === $id );
            return $id;
        }

        function arm_cf_is_valid_reason_id( $id ) {
            return is_string( $id ) && 1 === preg_match( '/^cfr_[a-z0-9]{4,32}$/', $id );
        }

        function arm_cf_get_reasons() {
            if ( ! get_option( self::arm_cf_defaults_flag ) ) {
                $this->arm_cf_maybe_install_default_reasons();
            }
            $settings = get_option( self::arm_cf_settings_option, array() );
            $reasons  = ( is_array( $settings ) && ! empty( $settings['reasons'] ) && is_array( $settings['reasons'] ) ) ? $settings['reasons'] : array();
            $clean    = array();
            foreach ( $reasons as $reason ) {
                if ( empty( $reason['id'] ) || ! isset( $reason['label'] ) || '' === trim( (string) $reason['label'] ) ) {
                    continue;
                }
                $clean[] = array(
                    'id'    => (string) $reason['id'],
                    'label' => wp_specialchars_decode( wp_unslash( (string) $reason['label'] ), ENT_QUOTES ),
                );
            }
            return apply_filters( 'arm_cancellation_feedback_reasons', $clean );
        }

        function arm_cf_get_reason_by_id( $id ) {
            foreach ( $this->arm_cf_get_reasons() as $reason ) {
                if ( $reason['id'] === $id ) {
                    return $reason;
                }
            }
            return false;
        }

        function arm_cf_prepare_posted_reasons( $ids, $labels ) {
            $ids    = is_array( $ids ) ? array_values( $ids ) : array();
            $labels = is_array( $labels ) ? array_values( $labels ) : array();

            if ( count( $labels ) > self::arm_cf_max_reasons ) {
                /* translators: %d: maximum number of reasons */
                return new WP_Error( 'arm_cf_limit', sprintf( esc_html__( 'You can add up to %d cancellation reasons.', 'ARMember' ), self::arm_cf_max_reasons ) );
            }

            $reasons  = array();
            $seen     = array();
            $seen_ids = array();
            foreach ( $labels as $index => $raw_label ) {
                $label = $this->arm_cf_clean_label( $raw_label );
                if ( '' === $label ) {
                    return new WP_Error( 'arm_cf_empty', esc_html__( 'Cancellation reason cannot be empty.', 'ARMember' ) );
                }
                $key = $this->arm_cf_compare_key( $label );
                if ( isset( $seen[ $key ] ) ) {
                    /* translators: %s: duplicated reason */
                    return new WP_Error( 'arm_cf_duplicate', sprintf( esc_html__( 'Duplicate cancellation reason: %s', 'ARMember' ), $label ) );
                }
                $seen[ $key ] = true;

                $id = isset( $ids[ $index ] ) ? sanitize_key( wp_unslash( $ids[ $index ] ) ) : '';
                if ( ! $this->arm_cf_is_valid_reason_id( $id ) || isset( $seen_ids[ $id ] ) ) {
                    $id = $this->arm_cf_generate_reason_id( $reasons );
                }
                $seen_ids[ $id ] = true;

                $reasons[] = array(
                    'id'    => $id,
                    'label' => $label,
                );
            }
            return $reasons;
        }

        function arm_cf_settings_menu_link( $arm_settings_menus = '' ) {
            return $arm_settings_menus . '<a class="arm_general_settings_tab arm_setting_tabs arm_padding_top_15 arm_padding_left_0 arm_padding_bottom_0 arm_padding_right_0 arm_cf_settings_menu_link" href="javascript:void(0)" data-target="#arm_cancellation_feedback_sec">' . esc_html__( 'Cancellation Feedback', 'ARMember' ) . '</a>';
        }

        function arm_cf_reason_row_html( $id = '', $label = '' ) {
            $remove_title = esc_attr__( 'Remove Reason', 'ARMember' );
            $add_title    = esc_attr__( 'Add Reason Below', 'ARMember' );
            $drag_title   = esc_attr__( 'Drag to reorder', 'ARMember' );
            $input_label  = esc_attr__( 'Cancellation reason', 'ARMember' );
            $html  = '<div class="arm_cf_reason_row">';
            $html .= '<span class="arm_cf_reason_drag arm_manage_member_tab_sortable_icon" title="' . $drag_title . '" aria-hidden="true">';
            $html .= '<svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="5" y="3" width="3" height="3" rx="1.5" fill="#617191"/><rect x="5" y="9" width="3" height="3" rx="1.5" fill="#617191"/><rect x="5" y="15" width="3" height="3" rx="1.5" fill="#617191"/><rect x="11" y="3" width="3" height="3" rx="1.5" fill="#617191"/><rect x="11" y="9" width="3" height="3" rx="1.5" fill="#617191"/><rect x="11" y="15" width="3" height="3" rx="1.5" fill="#617191"/></svg>';
            $html .= '</span>';
            $html .= '<input type="hidden" class="arm_cf_reason_id" name="arm_cf_reason_id[]" value="' . esc_attr( $id ) . '" />';
            $html .= '<div class="arm_cf_reason_field">';
            $html .= '<input type="text" class="arm_cf_reason_label arm_width_100_pct arm_max_width_100_pct" name="arm_cf_reason_label[]" value="' . esc_attr( $label ) . '" maxlength="' . esc_attr( self::arm_cf_max_reason_length ) . '" aria-label="' . $input_label . '" />';
            $html .= '<span class="arm_error_msg arm_cf_reason_field_error" role="alert" style="display:none;"></span>';
            $html .= '</div>';
            $html .= '<span class="arm_cf_reason_actions">';
            $html .= '<button type="button" class="arm_cf_reason_add" title="' . $add_title . '" aria-label="' . $add_title . '"></button>';
            $html .= '<button type="button" class="arm_cf_reason_remove" title="' . $remove_title . '" aria-label="' . $remove_title . '"></button>';
            $html .= '</span>';
            $html .= '</div>';
            return $html;
        }

        function arm_cf_settings_section_html( $general_settings = array() ) {
            $reasons     = $this->arm_cf_get_reasons();
            $other_label = $this->arm_cf_get_message( 'arm_cf_other_label' );
            $common_url  = admin_url( 'admin.php?page=arm_general_settings&action=common_messages' );
            ?>
            <div id="arm_cancellation_feedback_sec" class="arm_settings_section arm_cf_settings_section">
                <div class="page_sub_title arm_margin_bottom_0">
                    <?php esc_html_e( 'Cancellation Feedback Settings', 'ARMember' ); ?>
                    <i class="arm_helptip_icon armfa armfa-question-circle" title="<?php esc_attr_e( 'Members must choose one of these reasons (or Other) before a cancellation from the frontend is processed.', 'ARMember' ); ?>"></i>
                </div>
                <div class="arm_setting_main_content arm_margin_top_32 arm_margin_bottom_32">
                    <div class="arm_row_wrapper">
                        <div class="left_content">
                            <div class="arm_form_header_label arm-setting-hadding-label"><?php esc_html_e( 'Cancellation Reasons', 'ARMember' ); ?></div>
                            <div class="arm_global_setting_label"><?php esc_html_e( 'Drag to change the order shown to members. Reasons must be unique and cannot be empty. The Other option is always shown last and asks the member to type their reason.', 'ARMember' ); ?></div>
                        </div>
                    </div>
                    <div class="arm_content_border arm_margin_top_16"></div>
                    <input type="hidden" name="arm_cf_settings_present" value="1" />
                    <div class="arm_cf_reason_list arm_margin_top_16" data-max="<?php echo esc_attr( self::arm_cf_max_reasons ); ?>">
                        <?php
                        foreach ( $reasons as $reason ) {
                            echo $this->arm_cf_reason_row_html( $reason['id'], $reason['label'] ); //phpcs:ignore --Reason: values escaped inside arm_cf_reason_row_html
                        }
                        ?>
                    </div>
                    <div class="arm_cf_reason_empty <?php echo empty( $reasons ) ? '' : 'hidden_section'; ?>">
                        <span><?php esc_html_e( 'No reasons added. Members will only see the Other option.', 'ARMember' ); ?></span>
                        <a href="javascript:void(0)" role="button" class="arm_cf_reason_add_first arm_ref_info_links"><?php esc_html_e( 'Add Reason', 'ARMember' ); ?></a>
                    </div>
                    <div class="arm_cf_reason_row arm_cf_reason_row_other" aria-disabled="true">
                        <span class="arm_cf_reason_drag_placeholder" aria-hidden="true"></span>
                        <div class="arm_cf_reason_field"><input type="text" class="arm_width_100_pct arm_max_width_100_pct" value="<?php echo esc_attr( $other_label ); ?>" disabled="disabled" aria-label="<?php esc_attr_e( 'Other option', 'ARMember' ); ?>" /></div>
                        <span class="arm_cf_reason_actions arm_cf_reason_other_spacer" aria-hidden="true"></span>
                    </div>
                    <span class="arm_cf_reason_error arm_invalid" role="alert" style="display:none;"></span>
                    <div class="arm_cf_settings_note arm-note-message --warning arm_margin_top_24"><span>
                        <?php
                        echo sprintf(
                            /* translators: 1: Common Messages link start, 2: link end, 3: email tag */
                            esc_html__( 'Edit the form heading, Other label and validation messages in %1$sCommon Messages%2$s. Use %3$s in cancellation email notifications.', 'ARMember' ),
                            '<a href="' . esc_url( $common_url ) . '">',
                            '</a>',
                            '<strong>' . esc_html( self::arm_cf_email_tag ) . '</strong>'
                        );
                        ?>
                    </span></div>
                </div>
                <script type="text/html" id="arm_cf_reason_row_template"><?php echo $this->arm_cf_reason_row_html( '', '' ); //phpcs:ignore --Reason: static escaped markup ?></script>
            </div>
            <?php
        }

        function arm_cf_validate_settings_request() {
            global $ARMember, $arm_capabilities_global;
            if ( empty( $_POST['arm_cf_settings_present'] ) ) { //phpcs:ignore --Reason: nonce verified below
                return;
            }
            $cap = ( ! empty( $arm_capabilities_global['arm_manage_general_settings'] ) ) ? $arm_capabilities_global['arm_manage_general_settings'] : 'arm_manage_general_settings';
            $ARMember->arm_check_user_cap( $cap, '1', 1 ); //phpcs:ignore --Reason: verifying capability + nonce (same gate as the core handler)
            $ids     = isset( $_POST['arm_cf_reason_id'] ) ? (array) $_POST['arm_cf_reason_id'] : array(); //phpcs:ignore --Reason: sanitized in arm_cf_prepare_posted_reasons
            $labels  = isset( $_POST['arm_cf_reason_label'] ) ? (array) $_POST['arm_cf_reason_label'] : array(); //phpcs:ignore --Reason: sanitized in arm_cf_prepare_posted_reasons
            $reasons = $this->arm_cf_prepare_posted_reasons( $ids, $labels );
            if ( is_wp_error( $reasons ) ) {
                echo wp_json_encode( array( 'type' => 'error', 'msg' => $reasons->get_error_message() ) );
                die();
            }
            $this->arm_cf_validated_reasons = $reasons;
        }

        function arm_cf_save_settings( $new_global_settings, $posted_data = array() ) {
            global $arm_capabilities_global;
            if ( empty( $posted_data['arm_cf_settings_present'] ) ) {
                return $new_global_settings;
            }
            /* Capability + nonce were already verified by arm_update_all_settings(); re-check capability defensively. */
            $cap = ( ! empty( $arm_capabilities_global['arm_manage_general_settings'] ) ) ? $arm_capabilities_global['arm_manage_general_settings'] : 'arm_manage_general_settings';
            if ( ! current_user_can( $cap ) ) {
                return $new_global_settings;
            }
            if ( is_array( $this->arm_cf_validated_reasons ) ) {
                $reasons = $this->arm_cf_validated_reasons;
            } else {
                $ids     = isset( $posted_data['arm_cf_reason_id'] ) ? (array) $posted_data['arm_cf_reason_id'] : array();
                $labels  = isset( $posted_data['arm_cf_reason_label'] ) ? (array) $posted_data['arm_cf_reason_label'] : array();
                $reasons = $this->arm_cf_prepare_posted_reasons( $ids, $labels );
                if ( is_wp_error( $reasons ) ) {
                    return $new_global_settings; /* never reached via the admin form (validated at priority 1) */
                }
            }
            $settings = get_option( self::arm_cf_settings_option, array() );
            $settings = is_array( $settings ) ? $settings : array();
            $settings['reasons'] = $reasons;
            update_option( self::arm_cf_settings_option, $settings, false );
            update_option( self::arm_cf_defaults_flag, 1, true );
            return $new_global_settings;
        }

        function arm_cf_admin_assets() {
            global $arm_slugs;
            $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; //phpcs:ignore
            $general  = ! empty( $arm_slugs->general_settings ) ? $arm_slugs->general_settings : 'arm_general_settings';
            $email    = ! empty( $arm_slugs->email_notifications ) ? $arm_slugs->email_notifications : 'arm_email_notifications';
            $subscriptions = ! empty( $arm_slugs->manage_subscriptions ) ? $arm_slugs->manage_subscriptions : 'arm_manage_subscriptions';
            if ( ! in_array( $page, array( $general, $email, $subscriptions ), true ) ) {
                return;
            }
            wp_register_style( 'arm_cancellation_feedback_admin_css', MEMBERSHIP_URL . '/css/arm_cancellation_feedback_admin.css', array(), MEMBERSHIP_VERSION );
            wp_enqueue_style( 'arm_cancellation_feedback_admin_css' );
            if ( $page === $subscriptions ) {
                return;
            }
            wp_register_script( 'arm_cancellation_feedback_admin_js', MEMBERSHIP_URL . '/js/arm_cancellation_feedback_admin.js', array( 'jquery', 'jquery-ui-sortable' ), MEMBERSHIP_VERSION, true );
            wp_localize_script(
                'arm_cancellation_feedback_admin_js',
                'ARM_CF_ADMIN',
                array(
                    'msg_empty'     => esc_html__( 'Cancellation reason cannot be empty.', 'ARMember' ),
                    'msg_duplicate' => esc_html__( 'Duplicate cancellation reasons are not allowed.', 'ARMember' ),
                    /* translators: %d: maximum number of reasons */
                    'msg_limit'     => sprintf( esc_html__( 'You can add up to %d cancellation reasons.', 'ARMember' ), self::arm_cf_max_reasons ),
                    'email_tag'     => self::arm_cf_email_tag,
                    'cancel_types'  => array( 'on_cancel_subscription', 'on_cancel_subscription_post' ),
                )
            );
            wp_enqueue_script( 'arm_cancellation_feedback_admin_js' );
        }

        function arm_cf_message_defaults() {
            return array(
                'arm_cf_form_heading'        => esc_html__( 'Before you go, tell us why', 'ARMember' ),
                'arm_cf_form_description'    => esc_html__( 'Your feedback helps us improve. Please select the reason that best describes why you are cancelling your membership.', 'ARMember' ),
                'arm_cf_reason_label'        => esc_html__( 'Reason for cancelling', 'ARMember' ),
                'arm_cf_other_label'         => esc_html__( 'Other', 'ARMember' ),
                'arm_cf_other_placeholder'   => esc_html__( 'Please tell us your reason', 'ARMember' ),
                'arm_cf_submit_button'       => esc_html__( 'Submit and Cancel Membership', 'ARMember' ),
                'arm_cf_reason_required'     => esc_html__( 'Please select a reason for cancelling.', 'ARMember' ),
                'arm_cf_other_required'      => esc_html__( 'Please tell us your reason for cancelling.', 'ARMember' ),
            );
        }

        function arm_cf_default_common_messages( $common_messages = array() ) {
            return array_merge( (array) $common_messages, $this->arm_cf_message_defaults() );
        }

        function arm_cf_common_messages_section( $common_settings = array() ) {
            $common_settings['Cancellation Feedback Messages'] = array(
                'arm_cf_form_heading'        => esc_html__( 'Feedback Form Heading', 'ARMember' ),
                'arm_cf_form_description'    => esc_html__( 'Feedback Form Description', 'ARMember' ),
                'arm_cf_reason_label'        => esc_html__( 'Cancellation Reason Field Label', 'ARMember' ),
                'arm_cf_other_label'         => esc_html__( 'Other Option Label', 'ARMember' ),
                'arm_cf_other_placeholder'   => esc_html__( 'Other Reason Placeholder', 'ARMember' ),
                'arm_cf_submit_button'       => esc_html__( 'Submit Button Label', 'ARMember' ),
                'arm_cf_reason_required'     => esc_html__( 'Reason Required Message', 'ARMember' ),
                'arm_cf_other_required'      => esc_html__( 'Other Reason Required Message', 'ARMember' ),
            );
            return $common_settings;
        }

        function arm_cf_common_messages_section_title( $titles = array() ) {
            $titles['Cancellation Feedback Messages'] = esc_html__( 'Cancellation Feedback Messages', 'ARMember' );
            return $titles;
        }

        function arm_cf_keep_common_messages( $common_messages, $posted = array() ) {
            global $arm_global_settings;
            $saved = $arm_global_settings->arm_get_all_common_message_settings();
            foreach ( array_keys( $this->arm_cf_message_defaults() ) as $key ) {
                if ( ! isset( $common_messages[ $key ] ) && isset( $saved[ $key ] ) ) {
                    $common_messages[ $key ] = $saved[ $key ];
                }
            }
            return $common_messages;
        }

        function arm_cf_get_message( $key ) {
            global $arm_global_settings;
            $defaults = $this->arm_cf_message_defaults();
            $messages = ( is_object( $arm_global_settings ) && method_exists( $arm_global_settings, 'arm_get_all_common_message_settings' ) ) ? $arm_global_settings->arm_get_all_common_message_settings() : array();
            $value    = ( isset( $messages[ $key ] ) && '' !== trim( (string) $messages[ $key ] ) ) ? $messages[ $key ] : ( isset( $defaults[ $key ] ) ? $defaults[ $key ] : '' );
            $value    = wp_strip_all_tags( wp_specialchars_decode( wp_unslash( (string) $value ), ENT_QUOTES ) );
            return apply_filters( 'arm_cancellation_feedback_message', $value, $key );
        }

        function arm_cf_email_tag_list( $tags = array() ) {
            $tags['arm_cancellation_reason'] = array(
                'title_on_hover'  => esc_html__( 'Display the cancellation reason submitted by the member (Cancel Membership notifications).', 'ARMember' ),
                'shortcode'       => self::arm_cf_email_tag,
                'shortcode_label' => esc_html__( 'Cancellation Reason', 'ARMember' ),
                'shortcode_class' => 'arm_cancellation_reason_tag',
            );
            return $tags;
        }

        function arm_cf_replace_email_tag( $content, $user_id = 0, $user_plan = 0 ) {
            if ( ! is_string( $content ) || false === strpos( $content, self::arm_cf_email_tag ) ) {
                return $content;
            }
            $value = '';
            if ( $this->arm_is_cancellation_feedback_feature && ! empty( $user_id ) && is_numeric( $user_plan ) && intval( $user_plan ) > 0 ) {
                $value = $this->arm_cf_get_reason_text( intval( $user_id ), intval( $user_plan ) );
            }
            $value = apply_filters( 'arm_cancellation_feedback_email_tag_value', $value, $user_id, $user_plan );
            if ( false !== strpos( $content, '<' ) ) {
                $value = nl2br( esc_html( $value ) );
            } else {
                $value = esc_html( preg_replace( '/\s*[\r\n]+\s*/', ' ', $value ) );
            }
            return str_replace( self::arm_cf_email_tag, $value, $content );
        }

        function arm_cf_format_reason( $reason_id, $reason ) {
            $reason = (string) $reason;
            if ( self::arm_cf_other_reason_id === (string) $reason_id ) {
                $label = $this->arm_cf_get_message( 'arm_cf_other_label' );
                return ( '' !== $reason ) ? $label . ': ' . $reason : $label;
            }
            return $reason;
        }

        function arm_cf_subscriptions_ready() {
            global $arm_member_subscriptions;
            return ( is_object( $arm_member_subscriptions ) && method_exists( $arm_member_subscriptions, 'arm_is_tables_ready' ) && $arm_member_subscriptions->arm_is_tables_ready() );
        }

        function arm_cf_get_subscription( $subscription_id ) {
            global $wpdb, $ARMember;
            $subscription_id = intval( $subscription_id );
            if ( empty( $subscription_id ) || ! $this->arm_cf_subscriptions_ready() ) {
                return null;
            }
            return $wpdb->get_row( $wpdb->prepare( "SELECT `arm_subscription_id`, `arm_user_id`, `arm_plan_id`, `arm_plan_status`, `arm_subscription_cancel_plan_next_cycle`, `arm_cancelled_date`, `arm_cancel_reason_id`, `arm_cancel_reason` FROM `{$ARMember->tbl_arm_subscriptions}` WHERE `arm_subscription_id` = %d", $subscription_id ) ); //phpcs:ignore --Reason: table name
        }

        function arm_cf_get_latest_subscription( $user_id, $plan_id ) {
            global $wpdb, $ARMember;
            if ( empty( $user_id ) || empty( $plan_id ) || ! $this->arm_cf_subscriptions_ready() ) {
                return null;
            }
            return $wpdb->get_row( $wpdb->prepare( "SELECT `arm_subscription_id`, `arm_plan_status`, `arm_cancelled_date`, `arm_cancel_reason_id`, `arm_cancel_reason` FROM `{$ARMember->tbl_arm_subscriptions}` WHERE `arm_user_id` = %d AND `arm_plan_id` = %d ORDER BY `arm_subscription_id` DESC LIMIT 1", intval( $user_id ), intval( $plan_id ) ) ); //phpcs:ignore --Reason: table name
        }

        function arm_cf_save_reason( $record ) {
            global $wpdb, $ARMember;
            if ( ! $this->arm_cf_subscriptions_ready() ) {
                return 0;
            }
            $subscription_id = ! empty( $record['arm_subscription_id'] ) ? intval( $record['arm_subscription_id'] ) : 0;
            $row             = $this->arm_cf_get_subscription( $subscription_id );
            if ( empty( $row ) || intval( $row->arm_user_id ) !== intval( $record['arm_user_id'] ) || intval( $row->arm_plan_id ) !== intval( $record['arm_plan_id'] ) ) {
                $row             = $this->arm_cf_get_latest_subscription( $record['arm_user_id'], $record['arm_plan_id'] );
                $subscription_id = ! empty( $row ) ? intval( $row->arm_subscription_id ) : 0;
            }
            if ( empty( $subscription_id ) ) {
                return 0;
            }
            $updated = $wpdb->update( //phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $ARMember->tbl_arm_subscriptions,
                array(
                    'arm_cancel_reason_id' => (string) $record['arm_cancel_reason_id'],
                    'arm_cancel_reason'    => (string) $record['arm_cancel_reason'],
                    'arm_updated_date'     => current_time( 'mysql' ),
                ),
                array( 'arm_subscription_id' => $subscription_id ),
                array( '%s', '%s', '%s' ),
                array( '%d' )
            );
            return ( false === $updated ) ? 0 : $subscription_id;
        }

        function arm_cf_subscription_grid_action( $grid_action, $activity_id = 0, $status = '', $activity = null ) {
            if ( empty( $activity ) || ! is_object( $activity ) || empty( $activity->arm_subscription_id ) ) {
                return $grid_action;
            }
            $record = $this->arm_cf_get_subscription( $activity->arm_subscription_id );
            if ( empty( $record ) || '' === (string) $record->arm_cancel_reason_id ) {
                return $grid_action;
            }

            global $arm_global_settings;
            $box_id      = 'arm_cf_' . intval( $activity_id );
            $title       = esc_html__( 'Cancellation Feedback', 'ARMember' );
            $date_format = $arm_global_settings->arm_get_wp_date_format();
            $date        = ! empty( $record->arm_cancelled_date ) ? mysql2date( $date_format, $record->arm_cancelled_date ) : '';
            $open_status = array( ARM_member_subscriptions::ARM_STATUS_ACTIVE, ARM_member_subscriptions::ARM_STATUS_SUSPENDED, ARM_member_subscriptions::ARM_STATUS_FUTURE );
            if ( 'canceled' !== $status && in_array( intval( $record->arm_plan_status ), $open_status, true ) ) {
                $date_text = sprintf( esc_html__( 'Requested on %s, ends at the end of the current period', 'ARMember' ), esc_html( $date ) );
            } else {
                $date_text = sprintf( esc_html__( 'Cancelled on %s', 'ARMember' ), esc_html( $date ) );
            }

            $grid_action .= "<span class='arm_cf_grid_action_wrap'><a href='javascript:void(0)' onclick='showConfirmBoxCallback(\"" . esc_attr( $box_id ) . "\");' class='armhelptip arm_cf_grid_action' title='" . esc_attr( $title ) . "' aria-label='" . esc_attr( $title ) . "'><svg width='24' height='24' viewBox='0 0 24 24' fill='none' xmlns='http://www.w3.org/2000/svg'><path d='M12 21C16.9706 21 21 16.9706 21 12C21 7.02944 16.9706 3 12 3C7.02944 3 3 7.02944 3 12C3 13.6 3.42 15.1 4.15 16.4L3 21L7.6 19.85C8.9 20.58 10.4 21 12 21Z' stroke='#617191' stroke-width='1.5' stroke-linejoin='round'/><path d='M8 10.5H16' stroke='#617191' stroke-width='1.5' stroke-linecap='round'/><path d='M8 14H13' stroke='#617191' stroke-width='1.5' stroke-linecap='round'/></svg></a>";

            $confirm_text = '<div style="overflow-wrap:anywhere;">' . nl2br( esc_html( $this->arm_cf_format_reason( $record->arm_cancel_reason_id, $record->arm_cancel_reason ) ) ) . '</div><div class="arm_margin_top_8">' . $date_text . '</div>';
            $grid_action .= $arm_global_settings->arm_get_confirm_box( $box_id, $confirm_text, 'arm_plan_delete_btn_not arm_hide', '', '', esc_html__( 'Close', 'ARMember' ), $title );
            $grid_action .= '</span>';

            return $grid_action;
        }

        function arm_cf_get_reason_text( $user_id, $plan_id ) {
            $current = $this->arm_cf_current_feedback;
            if ( ! empty( $current ) && intval( $current['arm_user_id'] ) === $user_id && intval( $current['arm_plan_id'] ) === $plan_id ) {
                return $this->arm_cf_format_reason( $current['arm_cancel_reason_id'], $current['arm_cancel_reason'] );
            }

            $row = $this->arm_cf_get_latest_subscription( $user_id, $plan_id );
            if ( empty( $row ) || '' === (string) $row->arm_cancel_reason_id ) {
                return '';
            }
            return $this->arm_cf_format_reason( $row->arm_cancel_reason_id, $row->arm_cancel_reason );
        }

        function arm_cf_front_config() {
            $reasons = array();
            foreach ( $this->arm_cf_get_reasons() as $reason ) {
                $reasons[] = array(
                    'id'    => $reason['id'],
                    'label' => $reason['label'],
                );
            }
            $keys = array_keys( $this->arm_cf_message_defaults() );
            $msgs = array();
            foreach ( $keys as $key ) {
                $msgs[ str_replace( 'arm_cf_', '', $key ) ] = $this->arm_cf_get_message( $key );
            }
            return array(
                'reasons'   => $reasons,
                'other_id'  => self::arm_cf_other_reason_id,
                'other_max' => self::arm_cf_max_other_length,
                'msg'       => $msgs,
            );
        }

        function arm_cf_register_front_assets() {
            if ( wp_script_is( 'arm_cancellation_feedback_front_js', 'registered' ) ) {
                return;
            }
            wp_register_style( 'arm_cancellation_feedback_front_css', MEMBERSHIP_URL . '/css/arm_cancellation_feedback_front.css', array(), MEMBERSHIP_VERSION );
            wp_register_script( 'arm_cancellation_feedback_front_js', MEMBERSHIP_URL . '/js/arm_cancellation_feedback_front.js', array( 'jquery' ), MEMBERSHIP_VERSION, true );
            wp_localize_script( 'arm_cancellation_feedback_front_js', 'ARM_CF_DATA', $this->arm_cf_front_config() );
        }

        function arm_cf_enqueue_front_assets() {
            if ( ! is_user_logged_in() ) {
                return;
            }
            $this->arm_cf_register_front_assets();
            wp_enqueue_style( 'arm_cancellation_feedback_front_css' );
            wp_enqueue_script( 'arm_cancellation_feedback_front_js' );
        }

        function arm_cf_front_assets() {
            global $ARMember, $arm_global_settings;
            if ( ! is_user_logged_in() ) {
                return;
            }
            $enqueue_all = is_object( $arm_global_settings ) ? $arm_global_settings->arm_get_single_global_settings( 'enqueue_all_js_css', 0 ) : 0;
            if ( ( is_object( $ARMember ) && $ARMember->is_arm_front_page() ) || '1' == $enqueue_all ) {
                $this->arm_cf_enqueue_front_assets();
            }
        }

        function arm_cf_enqueue_with_core_script() {
            if ( wp_script_is( 'arm_lite_common_js', 'enqueued' ) || wp_script_is( 'arm_common_js', 'enqueued' ) || wp_script_is( 'arm-membership-retention-front-js', 'enqueued' ) ) {
                $this->arm_cf_enqueue_front_assets();
            }
        }

         function arm_cf_enqueue_on_shortcode( $output, $tag ) {
            $tags = apply_filters( 'arm_cancellation_feedback_shortcode_tags', array( 'arm_membership', 'arm_purchased_paid_post_list', 'arm_membership_retention', 'arm_member_panel' ) );
            if ( in_array( $tag, $tags, true ) ) {
                $this->arm_cf_enqueue_front_assets();
            }
            return $output;
        }

        function arm_cf_json_error( $message, $code = '' ) {
            $response = array( 'type' => 'error', 'msg' => $message );
            if ( '' !== $code ) {
                $response['code'] = $code;
            }
            echo wp_json_encode( $response );
            exit;
        }

        function arm_cf_user_owns_plan( $user_id, $plan_id ) {
            $plan_ids = arm_get_user_meta( $user_id, 'arm_user_plan_ids', true );
            $plan_ids = is_array( $plan_ids ) ? array_map( 'intval', $plan_ids ) : ( ! empty( $plan_ids ) ? array( intval( $plan_ids ) ) : array() );
            if ( in_array( $plan_id, $plan_ids, true ) ) {
                return true;
            }
            $post_plans = arm_get_user_meta( $user_id, 'arm_user_post_ids', true );
            if ( is_array( $post_plans ) && array_key_exists( $plan_id, $post_plans ) ) {
                return true;
            }
            return false;
        }

        function arm_cf_recently_cancelled( $user_id, $plan_id ) {
            $row = $this->arm_cf_get_latest_subscription( $user_id, $plan_id );
            if ( empty( $row ) || ARM_member_subscriptions::ARM_STATUS_CANCELLED !== intval( $row->arm_plan_status ) || empty( $row->arm_cancelled_date ) ) {
                return false;
            }
            return ( current_time( 'timestamp' ) - strtotime( $row->arm_cancelled_date ) ) <= 10 * MINUTE_IN_SECONDS;
        }

        function arm_cf_acquire_lock( $user_id, $plan_id ) {
            global $wpdb;
            $name  = 'arm_cf_lock_' . intval( $user_id ) . '_' . intval( $plan_id );
            $token = time() . '|' . wp_generate_password( 12, false, false );
            $done  = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `{$wpdb->options}` (`option_name`, `option_value`, `autoload`) VALUES (%s, %s, 'no')", $name, $token ) ); //phpcs:ignore --Reason: options table
            if ( 1 !== intval( $done ) ) {
                $current = $wpdb->get_var( $wpdb->prepare( "SELECT `option_value` FROM `{$wpdb->options}` WHERE `option_name` = %s", $name ) ); //phpcs:ignore --Reason: options table
                $parts   = explode( '|', (string) $current );
                if ( null === $current || ( time() - intval( $parts[0] ) ) <= self::arm_cf_lock_ttl ) {
                    return false;
                }
                /* Stale lock: replace it only if nobody else did in the meantime. */
                $done = $wpdb->query( $wpdb->prepare( "UPDATE `{$wpdb->options}` SET `option_value` = %s WHERE `option_name` = %s AND `option_value` = %s", $token, $name, $current ) ); //phpcs:ignore --Reason: options table
                if ( 1 !== intval( $done ) ) {
                    return false;
                }
            }
            wp_cache_delete( $name, 'options' );
            $this->arm_cf_current_lock = array( 'name' => $name, 'token' => $token );
            return true;
        }

        function arm_cf_release_lock() {
            global $wpdb;
            if ( ! empty( $this->arm_cf_current_lock ) && is_array( $this->arm_cf_current_lock ) ) {
                $wpdb->query( $wpdb->prepare( "DELETE FROM `{$wpdb->options}` WHERE `option_name` = %s AND `option_value` = %s", $this->arm_cf_current_lock['name'], $this->arm_cf_current_lock['token'] ) ); //phpcs:ignore --Reason: options table
                wp_cache_delete( $this->arm_cf_current_lock['name'], 'options' );
                $this->arm_cf_current_lock = '';
            }
        }

        function arm_cf_before_cancel_membership() {
            global $ARMember;
            if ( ! isset( $_POST['action'], $_POST['type'] ) || 'arm_cancel_membership' !== $_POST['action'] || 'front' !== $_POST['type'] ) { //phpcs:ignore
                return;
            }
            $user_id = get_current_user_id();
            $plan_id = ! empty( $_REQUEST['plan_id'] ) ? intval( $_REQUEST['plan_id'] ) : 0; //phpcs:ignore

            if ( ! apply_filters( 'arm_cancellation_feedback_is_required', true, $user_id, $plan_id ) ) {
                return;
            }

            $ARMember->arm_check_user_cap( '', 0, 1 ); //phpcs:ignore --Reason: verifying nonce

            $general_error = esc_html__( 'Sorry, something went wrong. Please try again.', 'ARMember' );
            if ( empty( $user_id ) || empty( $plan_id ) ) {
                $this->arm_cf_json_error( $general_error );
            }
            if ( ! $this->arm_cf_user_owns_plan( $user_id, $plan_id ) ) {
                if ( $this->arm_cf_recently_cancelled( $user_id, $plan_id ) ) {
                    $this->arm_cf_json_error( esc_html__( 'This membership has already been cancelled.', 'ARMember' ), 'arm_cf_already_cancelled' );
                }
                $this->arm_cf_json_error( $general_error );
            }
            $plan_data = arm_get_user_meta( $user_id, 'arm_user_plan_' . $plan_id, true );
            $plan_data = is_array( $plan_data ) ? $plan_data : array();
            if ( isset( $plan_data['arm_cencelled_plan'] ) && 'yes' === $plan_data['arm_cencelled_plan'] ) {
                $this->arm_cf_json_error( esc_html__( 'This membership has already been cancelled.', 'ARMember' ), 'arm_cf_already_cancelled' );
            }

            $reason_id = isset( $_POST['arm_cf_reason'] ) ? sanitize_key( wp_unslash( $_POST['arm_cf_reason'] ) ) : ''; //phpcs:ignore --Reason: nonce verified above
            $other     = '';
            if ( '' === $reason_id ) {
                $this->arm_cf_json_error( esc_html( $this->arm_cf_get_message( 'arm_cf_reason_required' ) ) );
            }
            if ( self::arm_cf_other_reason_id === $reason_id ) {
                $other = isset( $_POST['arm_cf_other'] ) ? sanitize_textarea_field( wp_unslash( $_POST['arm_cf_other'] ) ) : ''; //phpcs:ignore --Reason: nonce verified above
                $other = trim( $other );
                if ( '' === $other ) {
                    $this->arm_cf_json_error( esc_html( $this->arm_cf_get_message( 'arm_cf_other_required' ) ) );
                }
                $other_length = function_exists( 'mb_strlen' ) ? mb_strlen( $other ) : strlen( $other );
                if ( $other_length > self::arm_cf_max_other_length ) {
                    $this->arm_cf_json_error( sprintf( esc_html__( 'Please enter your reason in %d characters or fewer.', 'ARMember' ), self::arm_cf_max_other_length ), 'arm_cf_reason_too_long' );
                }
                $reason_text = $other;
            } else {
                $reason = $this->arm_cf_get_reason_by_id( $reason_id );
                if ( empty( $reason ) ) {
                    $this->arm_cf_json_error( esc_html__( 'The selected reason is no longer available. Please reload the page and try again.', 'ARMember' ), 'arm_cf_invalid_reason' );
                }
                $reason_text = $reason['label'];
            }

            if ( !$this->arm_cf_acquire_lock( $user_id, $plan_id ) ) {
                $this->arm_cf_json_error( esc_html__( 'Your cancellation request is already being processed. Please wait a moment.', 'ARMember' ), 'arm_cf_request_in_progress' );
            }
            register_shutdown_function( array( $this, 'arm_cf_release_lock' ) );

            global $arm_member_subscriptions;
            $subscription_id = 0;
            if ( $this->arm_cf_subscriptions_ready() && method_exists( $arm_member_subscriptions, 'arm_get_open_subscription' ) ) {
                $open_row        = $arm_member_subscriptions->arm_get_open_subscription( $user_id, $plan_id );
                $subscription_id = ! empty( $open_row['arm_subscription_id'] ) ? intval( $open_row['arm_subscription_id'] ) : 0;
            }

            $record = array(
                'arm_user_id'          => $user_id,
                'arm_plan_id'          => $plan_id,
                'arm_subscription_id'  => $subscription_id,
                'arm_cancel_reason_id' => $reason_id,
                'arm_cancel_reason'    => $reason_text,
            );
            $filtered = apply_filters( 'arm_cancellation_feedback_before_save', $record, $plan_data );
            $this->arm_cf_current_feedback = is_array( $filtered ) ? array_merge( $record, $filtered ) : $record;
        }

        function arm_cf_cancel_response( $return, $user_id = 0, $plan_id = 0, $plan_data = array() ) {
            $record = $this->arm_cf_current_feedback;
            if ( ! empty( $record ) && intval( $record['arm_user_id'] ) === intval( $user_id ) && intval( $record['arm_plan_id'] ) === intval( $plan_id ) ) {
                $success = ( is_array( $return ) && isset( $return['type'] ) && 'success' === $return['type'] );
                if ( $success ) {
                    $subscription_id = $this->arm_cf_save_reason( $record );
                    if ( ! empty( $subscription_id ) ) {
                        do_action( 'arm_cancellation_feedback_saved', $subscription_id, $record );
                    } else {
                        do_action( 'arm_cancellation_feedback_store_failed', $record );
                    }
                }
            }
            $this->arm_cf_release_lock();
            return $return;
        }
    }
}

global $arm_cancellation_feedback;
$arm_cancellation_feedback = new ARM_Cancellation_Feedback();
